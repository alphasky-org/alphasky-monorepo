<?php

use Alphasky\Base\Supports\WebsiteDesign\DesignSettings;
use Alphasky\Theme\Facades\ThemeOption;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

$host = $argv[1];
require $host.'/vendor/autoload.php';
$app = require $host.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$service = new DesignSettings();
$groups = $service->inventory()['groups'];
$count = 0;
$check = static function (bool $condition, string $name) use (&$count): void {
    if (!$condition) {
        throw new RuntimeException($name);
    }
    $count++;
};
$check($groups['faq']['url'] === route('faqs.settings', [], false), 'FAQ page');
$check($groups['general']['permission'] === 'settings.options', 'Native general permission');
$check($groups['theme-appearance']['route'] === 'theme.options', 'Public theme editor');
$check($groups['email']['private_fields']['email_password']['readable'] === false && !array_key_exists('value', $groups['email']['private_fields']['email_password']), 'No password values');
$check($groups['general']['fields']['admin_email']['encoding'] === 'list', 'Native email list');
$check($groups['email-rules']['fields']['email_rules_exception_emails']['encoding'] === 'tag_input_json', 'Tag input representation');
$check(count($groups['general']['fields']['time_zone']['choices']) > 50, 'Timezone choices');
$check($groups['theme-appearance']['fields']['site_ink']['type'] === 'color', 'Public text color');
$check($groups['theme-appearance']['fields']['site_description']['type'] === 'textarea', 'Public description is editable');
$check($groups['theme-appearance']['fields']['social_links']['items']['url']['type'] === 'url', 'Native repeater links');
$check($groups['email-branding']['fields']['email_template_social_links']['items']['image']['type'] === 'image', 'Native email repeater image');
$check($groups['theme-appearance']['fields']['tp_h1_size']['required'], 'Hook-supplied validation');
$check($groups['theme-appearance']['fields']['date_format']['choices'][0]['value'] === 'M d, Y', 'Preserve commas in options');
$check($groups['admin-appearance']['fields']['show_admin_bar']['type'] === 'toggle', 'Hook-supplied admin settings');
$check($groups['general']['fields']['locale_direction']['choices'][0]['value'] === 'ltr', 'Hook-supplied frontend direction');
$check(isset($groups['email-templates']['fields'][get_setting_email_subject_key('core','acl','password-reminder')]), 'Registration of password reminder subject');

$check($groups['language']['read_permission'] === 'languages.index' && $groups['language']['permission'] === 'languages.edit', 'Native language read/write authorization');
$check($groups['language']['native_actions']['languages.set.default']['url'] === route('languages.index', [], false), 'Default language action links to the editor');
$check($groups['api']['native_actions']['api.send-notification']['parameters']['message']['type'] === 'textarea', 'Notification fields belong to the supervised native action');
$check($groups['sitemap']['fields']['sitemap_blog_posts_enabled']['display_value'] !== null, 'Plugin extensions provide Sitemap control defaults');
$check($groups['email-templates']['manual_fields'] === [] && isset($groups['email-templates']['native_actions']['settings.email.template.update']), 'Template content uses an executable site action');
foreach (['private_key','client_secret','aws_access_key_id','credential_path','SMTP_password','apiKey','service_account_file'] as $key) {
    $check(\Alphasky\Base\Supports\WebsiteDesign\SettingsFieldCatalog::sensitive($key), 'Protected field name '.$key);
}

$operations = [];
$apply = static function (string $group, string $key, mixed $value) use ($service, &$operations): array {
    $id = (string) Str::uuid();
    $operations[] = $id;
    $current = $service->inventory()['groups'][$group]['fields'][$key]['value'] ?? null;
    return $service->apply($id, [
        'version' => 1, 'action' => 'settings.update', 'group' => $group,
        'values' => [$key => $value], 'expected' => [$key => $current], 'confirmed' => true,
    ]);
};
DB::beginTransaction();
try {
    $oldUnscoped = setting('site_ink');
    $color = $groups['theme-appearance']['fields']['site_ink']['value'] === '#314159' ? '#271828' : '#314159';
    $result = $apply('theme-appearance','site_ink',$color);
    $check($result['verified'] && theme_option('site_ink') === $color, 'Native public theme consumed the saved color');
    $check(setting('site_ink') === $oldUnscoped && setting(ThemeOption::getCurrentOptionKey('site_ink')) === $color, 'Theme and site setting storage isolation');
    $row = [[['key' => 'name','value' => 'AlphaSky'],['key' => 'url','value' => 'https://example.com/about']]];
    $apply('theme-appearance','social_links',$row);
    $check(json_decode(theme_option('social_links'),true) === $row, 'Native public repeater storage');
    $apply('sitemap','sitemap_blog_posts_enabled','0');
    $check((string) setting('sitemap_blog_posts_enabled') === '0', 'Plugin sitemap option persists via native registration');
    $apply('faq','enable_faq_schema','1');
    $check((string)setting('enable_faq_schema') === '1', 'FAQ plugin consumes native setting key');
    foreach ([
        ['theme-appearance','site_ink','wrong'],
        ['theme-appearance','tp_h1_size',0],
        ['theme-appearance','social_links',[[['key'=>'url','value'=>'javascript:alert(1)']]]],
        ['theme-appearance','social_links',[[['key'=>'unregistered','value'=>'x']]]],
        ['phone-number','phone_number_available_countries',['not-a-country-code']],
    ] as $invalid) {
        try {
            $apply(...$invalid);
        } catch (ValidationException $e) {
            $check(true, 'Native settings rejection');
            continue;
        }
        throw new RuntimeException('Invalid field accepted: '.$invalid[1]);
    }
} finally {
    DB::rollBack();
    foreach ($operations as $id) {
        @unlink(storage_path('app/private/design-settings/'.$id.'.json'));
    }
}
echo "Passed $count native catalog, validation, storage and field rendering checks.\n";
