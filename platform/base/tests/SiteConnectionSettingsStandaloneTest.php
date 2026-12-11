<?php

use Alphasky\Base\Supports\WebsiteDesign\DesignSettings;
use Alphasky\Base\Supports\WebsiteDesign\ManualSiteSettings;
use Alphasky\Base\Supports\WebsiteDesign\SiteConnectionSettings;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

$host = $argv[1];
require $host.'/vendor/autoload.php';
$app = require $host.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// Laravel's web exception renderer can return a successful exit code in a stand-alone CLI test.
set_exception_handler(static function (Throwable $error): never {
    fwrite(STDERR, $error::class.': '.$error->getMessage().PHP_EOL);
    exit(1);
});

function expect(bool $condition, string $description): void
{
    if (!$condition) throw new LogicException($description);
}
function reject(callable $call): void
{
    try {
        $call();
    } catch (RuntimeException|ValidationException $e) {
        return;
    }
    throw new LogicException('Invalid operation was accepted');
}

$manual = new ManualSiteSettings();
$ids = [];
DB::beginTransaction();
try {
    $catalog = $manual->catalog();
    $groups = $catalog['groups'];
    foreach (['media_driver','admin_appearance_locale','admin_appearance_locale_direction','admin_appearance_custom_header_js','email_template_custom_css','fcm_service_account_path'] as $name) {
        foreach ($groups as $g) {
            expect(!isset($g['fields'][$name]) && !isset($g['manual_fields'][$name]) && !isset($g['private_fields'][$name]), 'Excluded control '.$name);
        }
    }
    expect(isset($groups['general']['fields']['locale']), 'Site locale choices');
    expect(isset($groups['media']['fields']['media_upload_path']), 'Public media path');
    expect(isset($groups['email']['fields']['email_host']), 'SMTP configuration');
    expect(!isset($groups['email-templates']['fields']['core_base_header_subject']) && !isset($groups['email-templates']['fields']['core_acl_password-reminder_status']), 'Mandatory email policy');
    setting()->set('core_acl_password-reminder_status', '0', true)->set('core_base_header_subject', 'legacy override', true)->save();
    expect((bool)get_setting_email_status('core','acl','password-reminder'), 'Mandatory template remains enabled');
    expect(get_setting_email_subject('core','base','header') === '', 'Layout has no email subject');
    $field = 'email_password';
    $privateValue = bin2hex(random_bytes(22));
    $revision = $groups['email']['revision'];
    $id = $ids[] = (string) Str::uuid();
    $input = ['group'=>'email','version'=>$revision,'request_id'=>$id,'values'=>[$field=>$privateValue, 'email_username'=>'settings-test@example.test'],'confirmed'=>true];
    expect(!isset($groups['email']['fields'][$field]) && $groups['email']['private_fields'][$field]['readable'] === false, 'Write-only schema');
    reject(fn () => $manual->save($input));
    reject(fn () => (new DesignSettings())->apply((string) Str::uuid(), ['version'=>1,'action'=>'settings.read','group'=>'email','fields'=>[$field]]));
    reject(fn () => $manual->savePrivate([...$input, 'confirmed'=>false]));
    reject(fn () => $manual->savePrivate([...$input, 'values'=>['fcm_service_account_path'=>'x']]));
    $result = $manual->savePrivate($input);
    expect($result['verified'] && setting($field) === $privateValue, 'Native private storage');
    expect($manual->savePrivate($input) === $result, 'Private retry');
    $receipt = file_get_contents(storage_path('app/private/design-settings/'.$id.'.json'));
    expect(!str_contains($receipt, $privateValue) && !str_contains(json_encode($manual->catalog()), $privateValue), 'Private value disclosure');
    reject(fn () => $manual->savePrivate([...$input,'request_id'=>(string)Str::uuid(),'values'=>[$field=>'replacement']]));
    $marker = (string) Str::uuid();
    $markerPath = public_path($marker.'.txt');
    app(\Alphasky\Sitemap\Services\IndexNowService::class);
    $sitemap = $manual->catalog()['groups']['sitemap'];
    $operation = $ids[] = (string) Str::uuid();
    $result = $manual->savePrivate(['group'=>'sitemap', 'version'=>$sitemap['revision'], 'request_id'=>$operation, 'confirmed'=>true, 'values'=>['indexnow_api_key'=>$marker]]);
    expect($result['verified'] && file_get_contents($markerPath) === $marker, 'New IndexNow verification file is active');
    foreach (['s3'=>['media_aws_bucket','media_aws_secret_key','media_r2_endpoint'],
        'r2'=>['media_r2_bucket','media_r2_secret_key','media_aws_endpoint']] as $driver => [$bucket,$credential,$otherProvider]) {
        setting()->set('media_driver', $driver, true)->save();
        $group = $manual->catalog()['groups']['media'];
        expect(isset($group['fields'][$bucket], $group['private_fields'][$credential]) && !isset($group['fields'][$otherProvider]), 'Active storage connection only');
        $operation = $ids[] = (string)Str::uuid();
        $saved = $manual->save(['group'=>'media','version'=>$group['revision'],'request_id'=>$operation,'values'=>[$bucket=>'owner-site-assets']]);
        expect($saved['verified'] && setting($bucket) === 'owner-site-assets', 'Active cloud setting persisted');
    }
    foreach (['../private', 'vendor/override', '/etc', '.hidden', 'foo%2fbar'] as $path) {
        reject(fn () => SiteConnectionSettings::validate('media', ['media_upload_path'=>$path], []));
    }
    SiteConnectionSettings::validate('media', ['media_upload_path'=>'content-images/2026'], []);
    reject(fn () => SiteConnectionSettings::validate('email', ['email_host'=>'127.0.0.1'], []));
    reject(fn () => SiteConnectionSettings::validate('email', ['email_host'=>'server.internal'], []));
    reject(fn () => SiteConnectionSettings::validate('media', ['media_r2_endpoint'=>'https://example.com'], []));
    $email = $manual->catalog()['groups']['email'];
    reject(fn () => $manual->save(['group'=>'email','version'=>$email['revision'],'request_id'=>(string)Str::uuid(),'confirmed'=>true,'values'=>['email_sendmail_path'=>'anything else']]));
} finally {
    DB::rollBack();
    foreach ($ids as $id) @unlink(storage_path('app/private/design-settings/'.$id.'.json'));
    setting()->load(true);
    if (isset($markerPath) && is_file($markerPath)) {
        unlink($markerPath);
        throw new LogicException('Rollback left an IndexNow verification file');
    }
}
echo "Verified private settings save/retry/redaction, stale writes, exclusions, constrained mail transport, template controls, upload paths and IndexNow rollback.\n";
