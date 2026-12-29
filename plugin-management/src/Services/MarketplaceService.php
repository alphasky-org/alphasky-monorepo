<?php

namespace Alphasky\PluginManagement\Services;

use Alphasky\Base\Exceptions\RequiresLicenseActivatedException;
use Alphasky\Base\Supports\Core;
use Alphasky\Base\Supports\Zipper;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

class MarketplaceService
{
    protected string $url;

    protected ?string $token;

    protected string $publishedPath;

    protected string $productId;

    protected string $licenseUrl;

    protected string $licenseApiKey;

    public function __construct(?string $url = null, ?string $token = null)
    {
        
        $core = Core::make()->getCoreFileData();

        $managed = (string) config('core.base.general.website_design.activation_token', '');
        $server = rtrim((string) config('alphasky.server_url', ''), '/');
        $this->url = $url ?? ($managed !== '' && $server !== '' ? $server . '/marketplace' : $core['marketplaceUrl']);

        $this->token = $token ?? $core['marketplaceToken'];

        $this->publishedPath = storage_path('app/marketplace');

        $this->productId = $core['productId'];

        $this->licenseUrl = $core['apiUrl'];

        $this->licenseApiKey = $core['apiKey'];
    }

    public function callApi(string $method, string $path, array $request = []): JsonResponse|Response
    {
        abort_unless(config('packages.plugin-management.general.enable_marketplace_feature'), 404);

        // Server-held site credentials take precedence over browser input.
        $siteToken = (string) config('core.base.general.website_design.activation_token', '');
        if ($siteToken !== '') {
            $request['alphasky_key'] = $siteToken;
            $request['domain'] = parse_url(config('app.url'), PHP_URL_HOST);
        }
        $request = array_merge($request, [
            'product_id' => $this->productId,
            'site_url' => $siteToken !== '' ? rtrim(config('app.url'), '/') : rtrim(url('')),
            'core_version' => get_core_version(),
        ]);

        $response = $this->request()->{$method}($this->url . $path, $request);

        if ($response->failed()) {
            throw new Exception(
                $response->json('message') ?: trans('packages/plugin-management::marketplace.could_not_connect'),
                $response->status()
            );
        }

        return $response;
    }

    protected function request(): PendingRequest
    {
        return Http::asJson()
            ->withHeaders([
                'Authorization' => 'Token ' . $this->token,
            ])
            ->acceptJson()
            ->connectTimeout(100)
            ->timeout(300);
    }

    public function beginInstall(string $id, string $name, ?PluginService $pluginService = null): bool|JsonResponse
    {
        $core = Core::make();
      

        $requestData = [
            'license_url' => $this->licenseUrl,
            'license_api_key' => $this->licenseApiKey,
            'license_file' => '',
        ];

        // Add plugin purchase code if available
        if ($pluginService) {
            $pluginPurchaseCode = $pluginService->getPluginPurchaseCode($name);
            if ($pluginPurchaseCode) {
                $requestData['plugin_purchase_code'] = $pluginPurchaseCode;
            }
        }

        $data = $this->callApi(
            'post',
            '/products/' . $id . '/download',
            $requestData
        );

        if ($data->getStatusCode() != 200) {
            $content = json_decode($data->getContent(), true);

            throw new Exception(Arr::get($content, 'message') ?: $data);
        }

        if (!preg_match('/^[a-z][a-z0-9_-]*$/D', $name) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $id)) {
            throw new Exception(trans('packages/plugin-management::plugin.invalid_plugin'));
        }

        $storageTempPath = $this->publishedPath . '/' . $id . '-' . bin2hex(random_bytes(8));

        File::ensureDirectoryExists($storageTempPath, 0775);

        $destination = $storageTempPath . '/' . $name . '.zip';

        try {
            $bytes = $data instanceof Response ? $data->body() : $data->getContent();
            $digest = $data instanceof Response ? $data->header('X-AlphaSky-SHA256') : null;
            if (!is_string($bytes) || $bytes === '' || ($digest && !hash_equals($digest, hash('sha256', $bytes)))
                || File::put($destination, $bytes) !== strlen($bytes)) {
                throw new Exception(trans('packages/plugin-management::marketplace.unzip_failed'));
            }
            $this->extractFile($storageTempPath, $name);
            $file = $storageTempPath . '/plugin.json';
            $manifest = is_file($file) ? json_decode(File::get($file), true) : null;
            if (!is_array($manifest) || !is_string($manifest['id'] ?? null)
                || basename($manifest['id']) !== $name || empty($manifest['provider'])) {
                throw new Exception(trans('packages/plugin-management::plugin.invalid_plugin'));
            }
            $this->copyToPath($storageTempPath, plugin_path($name));
        } finally {
            File::deleteDirectory($storageTempPath);
        }

        return true;
    }

    protected function extractFile(string $pathTo, string $name): string
    {
        $destination = $pathTo . '/' . $name . '.zip';

        $zipper = new Zipper();

        if (! $zipper->extract($destination, $pathTo)) {
            throw new Exception(trans('packages/plugin-management::marketplace.unzip_failed'));
        }

        File::delete($destination);

        return $pathTo;
    }

    protected function copyToPath(string $fromPath, string $destinationPath): string
    {
        File::ensureDirectoryExists($destinationPath, 0775);

        if (File::isDirectory($fromPath)) {
            if (! File::copyDirectory($fromPath, $destinationPath)) {
                throw new Exception(trans('packages/plugin-management::marketplace.unzip_failed'));
            }
        }

        return $destinationPath;
    }
}
