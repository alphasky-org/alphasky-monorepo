<?php

use Alphasky\ACL\Models\User;
use Alphasky\Base\Supports\WebsiteDesign\AdminScreenCatalog;
use Alphasky\Base\Supports\WebsiteDesign\DesignSettings;
use Alphasky\Base\Supports\WebsiteDesign\DesignSiteClient;
use Alphasky\Base\Supports\WebsiteDesign\SiteInspection;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

$host = $argv[1];
require $host.'/vendor/autoload.php';
$app = require $host.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function expect(bool $condition, string $description): void
{
    if (!$condition) {
        throw new LogicException($description);
    }
}

function denied(callable $test, string $type = RuntimeException::class): void
{
    try {
        $test();
    } catch (Throwable $error) {
        expect($error instanceof $type, $error->getMessage());
        return;
    }

    throw new LogicException('Expected a rejection');
}

$folder = sys_get_temp_dir().'/alphasky-storage-test-'.Str::uuid();
mkdir($folder, 0700);
mkdir("$folder/uploads", 0700);
file_put_contents("$folder/site", '12345');
file_put_contents("$folder/uploads/item", '678');
symlink("$folder/site", "$folder/file-link");
symlink($folder, "$folder/uploads/loop");
try {
    expect((new SiteInspection())->fileUsage($folder) === ['file_bytes'=>8, 'file_count'=>2], 'Skipped file and directory links');
    denied(fn() => (new SiteInspection())->fileUsage($folder, 1));
    denied(fn() => (new SiteInspection())->fileUsage($folder, 100, 0));
} finally {
    unlink("$folder/uploads/loop");
    unlink("$folder/file-link");
    unlink("$folder/uploads/item");
    rmdir("$folder/uploads");
    unlink("$folder/site");
    rmdir($folder);
}

$service = new DesignSettings();
$actor = new class extends User {
    public array $granted = [];
    public function isSuperUser(): bool { return false; }
    public function hasAnyPermission(string|array $permissions): bool { return (bool) array_intersect((array) $permissions, $this->granted); }
    public function hasPermission(string|array $permissions): bool { return in_array($permissions, $this->granted, true); }
};
$superuser = new User(['super_user'=>true]);
$superuser->super_user = true;
$id = (string) Str::uuid();
$inspect = ['version'=>1, 'action'=>'site.inspect', 'subject'=>'plugins'];
$settings = ['version'=>1, 'action'=>'settings.read', 'group'=>'datatables', 'fields'=>['datatables_default_enable_responsive']];
denied(fn() => $service->applyForAdmin($actor, $id, $inspect), AuthorizationException::class);
denied(fn() => $service->applyForAdmin($actor, $id, $settings), AuthorizationException::class);
$actor->granted = ['plugins.index'];
$report = $service->applyForAdmin($actor, $id, $inspect);
expect($report['observation']['metrics']['installed'] === count(get_installed_plugins()), 'Native plugin list count');
expect($report['observation']['metrics']['active'] === count(get_active_plugins()), 'Native active plugin count');
denied(fn() => $service->applyForAdmin($actor, $id, array_replace($inspect, ['subject'=>'storage'])), AuthorizationException::class);
denied(fn() => $service->applyForAdmin($actor, $id, ['version'=>1,'action'=>'backup.create','name'=>'test','include_media'=>false]), AuthorizationException::class);
denied(fn() => $service->applyForAdmin($superuser, $id, $inspect + ['path'=>'/']));
denied(fn() => $service->applyForAdmin($superuser, $id, array_replace($inspect, ['subject'=>'arbitrary-query'])));
denied(fn() => $service->applyForAdmin($superuser, $id, array_replace($settings, ['fields'=>['email_password']])));
denied(fn() => $service->applyForAdmin($superuser, $id, array_replace($settings, ['fields'=>['datatables_default_enable_responsive','datatables_default_enable_responsive']])));
denied(fn() => $service->applyForAdmin($superuser, $id, $settings + ['values'=>['datatables_default_enable_responsive'=>'1']]));
$field = $settings['fields'][0];
$values = $service->applyForAdmin($superuser, $id, $settings)['observation']['values'];
expect(array_keys($values) === [$field], 'Only explicitly queried fields');
$definition = $service->inventory()['groups']['datatables']['fields'][$field];
expect($values[$field] === ($definition['display_value'] ?? $definition['value']), 'Native effective value');
expect(!file_exists(storage_path("app/private/design-settings/$id.json")), 'Read does not create a write receipt');

foreach (['media', 'navigation', 'users'] as $subject) {
    $plan = array_replace($inspect, ['subject' => $subject]);
    denied(fn() => $service->applyForAdmin($actor, $id, $plan), AuthorizationException::class);
    $metrics = $service->applyForAdmin($superuser, $id, $plan)['observation']['metrics'];
    foreach ($metrics as $value) {
        expect(is_int($value) && $value >= 0, 'Measured count is numeric');
    }
}
expect(AdminScreenCatalog::links() === [], 'Guest does not receive navigation');
request()->setUserResolver(fn() => $superuser);
auth()->setUser($superuser);
$links = AdminScreenCatalog::links();
foreach (['pages.index', 'pages.create', 'menus.index', 'theme.options', 'system.info'] as $name) {
    expect(($links['screen.'.$name]['url'] ?? '') === route($name, [], false), 'Registered native screen '.$name);
}
foreach (['access.logout','languages.set.default','backups.restore','dashboard.hide_widget','core.global-search'] as $name) {
    expect(!isset($links['screen.'.$name]), 'Excluded operational route '.$name);
}
request()->setUserResolver(fn() => $actor);
auth()->setUser($actor);
$limitedLinks = AdminScreenCatalog::links();
expect(!isset($limitedLinks['screen.system.info']) && !isset($limitedLinks['screen.users.index']), 'Restricted screens hidden');
request()->setUserResolver(fn() => null);
auth()->forgetGuards();

$owner = User::where('super_user', true)->firstOrFail();
$draft = ['version'=>1, 'action'=>'page.create_draft', 'title'=>'النص & الصور', 'content'=>"Plain & simple\nSecond line"];
denied(fn() => $service->applyForAdmin($actor, $id, $draft), AuthorizationException::class);
denied(fn() => $service->applyForAdmin($owner, $id, $draft));
denied(fn() => $service->applyForAdmin($owner, $id, $draft + ['status'=>'published']));
denied(fn() => $service->applyForAdmin($owner, $id, array_replace($draft, ['content'=>'[shortcode]'])));
Illuminate\Support\Facades\DB::beginTransaction();
try {
    $created = $service->applyForAdmin($owner, $id, $draft + ['confirmed'=>true]);
    $pageId = $created['observation']['page_id'];
    $page = Alphasky\Page\Models\Page::findOrFail($pageId);
    expect($page->getRawOriginal('status') === 'draft' && $page->name === $draft['title'], 'Verified native draft');
    expect($page->getRawOriginal('content') === nl2br(e($draft['content']), false), 'Draft body verified');
    expect($created['observation']['edit_url'] === route('pages.edit', $pageId, false), 'Edit the draft');
    expect($service->applyForAdmin($owner, $id, $draft + ['confirmed'=>true]) === $created, 'Replayed draft once');
} finally {
    Illuminate\Support\Facades\DB::rollBack();
    if (is_file($receipt = storage_path("app/private/design-settings/$id.json"))) unlink($receipt);
}
$modules = (new Alphasky\Base\Supports\WebsiteDesign\ModuleInspection())->catalog($owner);
foreach ($modules as $module => $resources) {
    foreach ($resources as $resource => $label) {
        $plan = ['version'=>1, 'action'=>'module.describe', 'module'=>$module, 'resource'=>$resource];
        denied(fn() => $service->applyForAdmin($actor, $id, $plan), AuthorizationException::class);
        $description = $service->applyForAdmin($owner, $id, $plan)['observation'];
        expect($description['record_count'] >= 0, 'Count came from the native table');
        foreach ($description['fields'] as $field) {
            expect(array_keys($field) === ['key','label','type'], 'Only field metadata leaves the tenant');
        }
    }
}
denied(fn() => $service->apply($id, ['version'=>1,'action'=>'module.describe','module'=>'unknown','resource'=>'unknown']));

$client = new DesignSiteClient(['server'=>'https://settings-test.invalid','gateway'=>'test','domain'=>'tenant.example','token'=>'test']);
$requests = [];
Http::fake(function (Request $request) use (&$requests, $id, $inspect) {
    $requests[] = $request['action'];
    if ($request['action'] === 'build') {
        return Http::response(['data'=>['id'=>$id,'status'=>'artifact_ready','result'=>['settings_plan'=>$inspect]]]);
    }

    expect($request['action'] === 'report' && $request['success'] === true, 'Read only reports verified facts');
    expect($request['settings_result']['metrics']['active'] === count(get_active_plugins()), 'Verified measurement reaches report');

    return Http::response(['data'=>['status'=>'installed']]);
});
$client->run(['action'=>'build','operation_id'=>$id]);
expect($requests === ['build','report'], 'No package download or public-site request for read-only actions');
echo "Site inspections, scoped reads, permissions, and broker reporting passed.\n";
