<?php

use Alphasky\ACL\Models\User;
use Alphasky\Backup\Supports\Backup;
use Alphasky\Base\Events\SendMailEvent;
use Alphasky\Base\Supports\WebsiteDesign\CheckedBackupRestore;
use Alphasky\Base\Supports\WebsiteDesign\DesignSettings;
use Alphasky\Base\Supports\WebsiteDesign\ManualSiteSettings;
use Alphasky\Base\Supports\WebsiteDesign\SiteThumbnailJob;
use Alphasky\Base\Supports\Zipper;
use Alphasky\Language\Models\Language;
use Alphasky\Media\Models\MediaFile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

$host = realpath($argv[1] ?? '');
if (! $host || ! is_file($host.'/artisan')) {
    throw new InvalidArgumentException('Pass an isolated CMS host path.');
}
require $host.'/vendor/autoload.php';
$app = require $host.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$originalStorage = storage_path();
$originalPublic = public_path();
$originalLang = lang_path();
$scratch = sys_get_temp_dir().'/site-op-'.Str::uuid();
$app->useStoragePath($scratch);
$app->usePublicPath($scratch.'/public');
$app->useLangPath($scratch.'/lang');
File::ensureDirectoryExists(public_path());
File::ensureDirectoryExists(lang_path('fr'));
Env::getRepository()->set('APP_ROUTES_CACHE', $scratch.'/routes.php');
config(['cache.default' => 'array']);
Event::fake([SendMailEvent::class]);
$owner = User::query()->where('super_user', true)->whereHas('activations', fn ($query) => $query->where('completed', true))->orderBy('id')->firstOrFail();
$test = new ManualSiteSettings;
$perform = static fn (string $name, array $params = [], bool $confirmed = true, ?string $id = null) => $test->operation(['request_id' => $id ?? (string) Str::uuid(), 'operation' => $name, 'parameters' => $params, 'confirmed' => $confirmed]);
$count = 0;
$assert = static function ($ok, string $message) use (&$count) {
    if (! $ok) {
        throw new RuntimeException($message);
    } $count++;
};
$reject = static function (callable $call, string $expected) use ($assert) {
    try {
        $call();
    } catch (Throwable $e) {
        $assert($expected === $e->getMessage() || is_a($e, $expected), 'Expected '.$expected.'; got '.get_class($e).' '.$e->getMessage());

        return;
    }
    throw new RuntimeException('Expected refusal: '.$expected);
};
DB::beginTransaction();
try {
    $catalog = $test->catalog()['groups'];
    $assert($catalog['email']['native_actions']['settings.email.test.send']['mode'] === 'execute', 'Email action unavailable');
    $assert(! isset($catalog['api']['native_actions']['api.upload-service-account']), 'Firebase creds must stay in CMS');
    $reject(fn () => $perform('api.upload-service-account'), 'unsupported_settings_operation');
    $reject(fn () => $perform('settings.email.test.send', ['email' => 'test@example.invalid'], false), 'settings_confirmation_required');

    $stats = $perform('api.device-tokens-stats', [], false)['observation'];
    $assert(array_key_exists('total', $stats) && is_int($stats['total']), 'Missing device count');
    if (isset($catalog['language']['native_actions']['languages.store'])
        && ! Language::query()->where('lang_code', 'fr')->exists()) {
        $lang = $perform('languages.store', ['lang_locale' => 'fr'])['observation'];
        $assert($lang['locale'] === 'fr' && $lang['code'] === 'fr', 'Locale defaults not applied');
        $perform('languages.edit', ['lang_id' => $lang['id'], 'lang_name' => 'Français QA']);
        $assert(Language::query()->find($lang['id'])->lang_name === 'Français QA', 'Language was not updated');
        $assert($perform('languages.destroy', ['id' => $lang['id']])['observation']['deleted'], 'Language delete failed');
    }
    if (isset($catalog['sitemap']['native_actions']['sitemap.settings.generate-key'])) {
        $index = $perform('sitemap.settings.generate-key')['observation'];
        $assert($index['key_file_valid'] === true && ! isset($index['api_key']), 'IndexNow did not verify its key');
        $assert($perform('sitemap.settings.create-key-file')['observation']['key_file_valid'], 'IndexNow verification-file publish failed');
    }
    // Only the temporary text records participate; no hosted image gets modified.
    $scope = 'thumbnail-smoke-'.Str::uuid();
    MediaFile::addGlobalScope('operation-smoke', fn ($q) => $q->where('name', $scope));
    for ($i = 0; $i < 15; $i++) {
        MediaFile::query()->create(['name' => $scope, 'url' => "smoke/$i.txt", 'mime_type' => 'text/plain', 'size' => 1, 'folder_id' => 0, 'user_id' => $owner->getKey()]);
    }
    $job = $perform('settings.media.generate-thumbnails')['observation'];
    $assert($job['status'] === 'in_progress' && $job['processed'] <= 12, 'Thumbnail processing should yield after one batch');
    SiteThumbnailJob::resume();
    $job = $perform('settings.media.thumbnail-status', [], false)['observation'];
    $assert($job['status'] === 'completed' && $job['skipped'] === 15 && $job['generated'] === 0, 'Background thumbnail completion was not verified');
    // A failed import must recover the DB and leave the live media directory unchanged.
    $backup = new class(new Filesystem, app(Zipper::class)) extends Backup
    {
        public array $imports = [];

        public function restoreDatabase(string $file, string $path): bool
        {
            $this->imports[] = basename($file);

            return count($this->imports) > 1;
        }
    };
    $folder = '2025-02-01-03-04-05';
    $recovery = '2025-02-01-03-04-06';
    File::ensureDirectoryExists($backup->getBackupPath($folder));
    $mediaRoot = storage_path('app/public');
    File::ensureDirectoryExists($mediaRoot);
    config(['filesystems.disks.public.root' => $mediaRoot]);
    file_put_contents($mediaRoot.'/keep.txt', 'existing media');
    $archive = static function (string $path, string $name, string $value): void {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new LogicException('fixture zip');
        }
        $zip->addFromString($name, $value);
        $zip->close();
    };
    $dbArchive = $backup->getBackupDatabasePath($folder);
    $archive($dbArchive, 'wrong.sql', str_repeat('ignored', 310));
    $restore = fn () => CheckedBackupRestore::run($backup, $folder, fn () => $recovery);
    $reject($restore, 'backup_archive_invalid');
    $assert(! $backup->imports, 'Invalid archive reached import');
    $archive($dbArchive, 'database-'.$folder.'.sql', str_repeat('ignored', 310));
    $archive($backup->getBackupStoragePath($folder), 'replacement.txt', 'new media');
    $reject($restore, 'backup_restore_failed');
    $assert($backup->imports === ['database-'.$folder.'.zip', 'database-'.$recovery.'.zip'] && file_get_contents($mediaRoot.'/keep.txt') === 'existing media' && ! file_exists($mediaRoot.'/replacement.txt'), 'Failed restore modified live uploads or skipped database recovery');
    $target = ['template' => 'core.acl.password-reminder'];
    $preview = $perform('settings.email.template.preview', $target)['observation'];
    $assert(count($preview['segments']) >= 2, 'Cannot edit shipped translated template');
    $id = (string) Str::uuid();
    $update = $target + ['segment' => 1, 'text' => 'Example subject < & {{ sample }}', 'revision' => $preview['revision']];
    $first = $perform('settings.email.template.update', $update, true, $id);
    $assert($first['verified'] && $first === $perform('settings.email.template.update', $update, true, $id), 'Template retries must return receipt');
    $content = get_setting_email_template_content('core', 'acl', 'password-reminder');
    $assert(str_contains($content, '{{ reset_link }}') && str_contains($content, '&#123;&#123; sample') && ! str_contains($content, '{{ sample }}'), 'Preserve native variables; escape inserted text');
    $reject(fn () => $perform('settings.email.template.update', $update), 'settings_changed');
    $assert(! str_contains(file_get_contents(storage_path('app/private/design-settings/'.$id.'.json')), 'Example subject'), 'Template content persisted to receipt');
    $perform('settings.email.template.restore', $target);
    $assert($perform('settings.email.template.preview', $target)['observation']['revision'] === $preview['revision'], 'Template not restored');

    $testTemplate = ['template' => 'core.setting.test'];
    $rev = $perform('settings.email.template.preview', $testTemplate)['observation']['revision'];
    $perform('settings.email.template.update', $testTemplate + ['segment' => 0, 'text' => 'Delivery smoke 182', 'revision' => $rev]);
    setting()->set(get_setting_email_subject_key('core', 'setting', 'test'), 'QA delivery subject')->save();
    $mail = ['email' => 'test@example.invalid', 'template' => 'core.setting.test'];
    $emailId = (string) Str::uuid();
    $assert($perform('settings.email.test.send', $mail, true, $emailId)['observation']['submitted'], 'Test message was not submitted');
    $perform('settings.email.test.send', $mail, true, $emailId);
    Event::assertDispatchedTimes(SendMailEvent::class, 1);
    Event::assertDispatched(SendMailEvent::class, fn ($event) => $event->title === 'QA delivery subject' && str_contains($event->content, 'Delivery smoke 182'));

    $issued = $perform('api.sanctum-token.store', ['name' => 'Native operation smoke test'])['observation'];
    $assert(isset($issued['claim_id'],$issued['claim_url']) && ! isset($issued['token']), 'Never return token in AI results');
    $tokenPlan=['action'=>'settings.operation','parameters'=>['name'=>'Native operation smoke test'],'operation'=>'api.sanctum-token.store','version'=>1,'confirmed'=>true];
    $assert((new DesignSettings)->applyForAdmin($owner,$issued['claim_id'],$tokenPlan)['observation']===$issued,'Same effective owner must replay the existing receipt through either channel');
    $differentOwner=clone $owner;
    $differentOwner->setAttribute($owner->getKeyName(),98989999);
    $reject(fn()=>(new DesignSettings)->applyForAdmin($differentOwner,$issued['claim_id'],$tokenPlan),'settings_operation_conflict');
    $handoff = $test->revealToken(['claim_id' => $issued['claim_id']]);
    $assert(is_string($handoff['token']) && ! str_contains(file_get_contents(storage_path('app/private/design-settings/'.$issued['claim_id'].'.json')), $handoff['token']), 'Token secrecy');
    $reject(fn () => $test->revealToken(['claim_id' => $issued['claim_id']]), 'settings_token_unavailable');
    $assert($perform('api.sanctum-token.destroy', ['sanctum_token' => $issued['token_id']])['observation']['revoked'], 'Token revocation failed');
    $reject(fn () => $perform('settings.operation.unknown'), 'unsupported_settings_operation');
    $limited = new User;
    $limited->super_user = false;
    $reject(fn () => (new DesignSettings)->authorizeForAdmin($limited, ['version' => 1, 'action' => 'settings.operation', 'operation' => 'api.sanctum-token.store', 'parameters' => ['name' => 'x'], 'confirmed' => true]), AuthorizationException::class);
    echo "OK $count native operation assertions\n";
} finally {
    DB::rollBack();
    $app->useStoragePath($originalStorage);
    $app->usePublicPath($originalPublic);
    $app->useLangPath($originalLang);
    File::deleteDirectory($scratch);
}
