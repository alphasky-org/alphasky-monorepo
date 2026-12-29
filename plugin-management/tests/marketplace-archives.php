<?php
// Run against an isolated, bootable CMS with the current plugin-management package.
use Alphasky\PluginManagement\Services\MarketplaceService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

$host = rtrim($argv[1] ?? '', '/');
require $host.'/vendor/autoload.php';
$app = require $host.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e) { fwrite(STDERR, $e->getMessage().PHP_EOL); exit(1); });
if (!$app->environment('testing')) {
    throw new RuntimeException('Use an isolated testing site');
}
config(['packages.plugin-management.general.enable_marketplace_feature'=>true]);
$name = 'archive-check-'.bin2hex(random_bytes(6));
$path = plugin_path($name);
$file = tempnam(sys_get_temp_dir(), 'market');
if (file_exists($path)) {
    throw new RuntimeException('Expected unused path');
}
try {
    $zip = new ZipArchive();
    $zip->open($file, ZipArchive::OVERWRITE);
    $zip->addFromString('plugin.json', json_encode(['id'=>"alphasky/$name", 'provider'=>'TestProvider']));
    $zip->close();
    $bytes = File::get($file);
    $header = ['X-AlphaSky-SHA256'=>hash('sha256', $bytes)];
    Http::preventStrayRequests();
    Http::fake(['https://central.example/*'=>Http::sequence()
        ->push($bytes, 200, ['X-AlphaSky-SHA256'=>str_repeat('0', 64)])
        ->push($bytes, 200, $header)
        ->push($bytes, 200, $header)]);
    $client = new MarketplaceService('https://central.example/marketplace');
    foreach ([$name, $name.'-other'] as $id) {
        try {
            $client->beginInstall('123', $id);
            throw new LogicException('Invalid archive accepted');
        } catch (Exception $e) {
            if ($e instanceof LogicException || file_exists(plugin_path($id))) {
                throw $e;
            }
        }
    }
    if (!$client->beginInstall('123', $name) || !is_file($path.'/plugin.json')) {
        throw new RuntimeException('Expected valid plugin');
    }
    echo "PASS marketplace integrity, identity and installation\n";
} finally {
    File::deleteDirectory($path);
    File::delete($file);
}
