<?php

namespace Alphasky\Sitemap\Services;

use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class IndexNowService
{
    protected array $endpoints;

    protected bool $enabled;

    protected ?string $apiKey;

    public function __construct()
    {
        $this->enabled = setting('indexnow_enabled', config('packages.sitemap.config.indexnow_enabled', true));
        $this->endpoints = config('packages.sitemap.config.indexnow_endpoints', []);
        $this->apiKey = setting('indexnow_api_key');
    }

    public function submitUrls(array $urls): array
    {
        if (! $this->enabled) {
            return ['status' => 'disabled', 'message' => 'IndexNow is disabled'];
        }

        if (! $this->apiKey) {
            return ['status' => 'error', 'message' => 'IndexNow API key is not configured'];
        }

        $results = [];

        foreach ($this->endpoints as $engine => $endpoint) {
            $results[$engine] = $this->submitToIndexNow($engine, $endpoint, $urls);
        }

        return $results;
    }

    public function submitSitemap(?string $sitemapUrl = null): array
    {
        $sitemapUrl = $sitemapUrl ?: url('sitemap.xml');

        return $this->submitUrls([$sitemapUrl]);
    }

    protected function submitToIndexNow(string $engine, string $endpoint, array $urls): array
    {
        try {
            $host = parse_url($urls[0], PHP_URL_HOST);

            $payload = [
                'host' => $host,
                'key' => $this->apiKey,
                'urlList' => $urls,
            ];

            $response = Http::timeout(30)
                ->retry(2, 1000)
                ->withHeaders([
                    'Content-Type' => 'application/json; charset=utf-8',
                ])
                ->post($endpoint, $payload);

            if ($response->successful()) {
                return [
                    'status' => 'success',
                    'message' => "Successfully submitted to {$engine}",
                    'status_code' => $response->status(),
                    'urls_count' => count($urls),
                ];
            } else {
                return [
                    'status' => 'error',
                    'message' => "Failed to submit to {$engine}: HTTP {$response->status()}",
                    'status_code' => $response->status(),
                ];
            }
        } catch (ConnectionException $e) {
            return [
                'status' => 'error',
                'message' => "Connection error while submitting to {$engine}",
            ];
        } catch (RequestException $e) {
            return [
                'status' => 'error',
                'message' => "Request error while submitting to {$engine}",
                'status_code' => $e->response->status(),
            ];
        } catch (Exception $e) {
            return [
                'status' => 'error',
                'message' => "Unexpected error while submitting to {$engine}",
            ];
        }
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getEndpoints(): array
    {
        return $this->endpoints;
    }

    public function getApiKey(): ?string
    {
        return $this->apiKey;
    }

    public function generateApiKey(): string
    {
        $key = Str::uuid()->toString();
        if (!$this->createKeyFile($key)) {
            throw new \RuntimeException('indexnow_key_file_failed');
        }
        try {
            setting()->set('indexnow_api_key', $key)->save();
        } catch (\Throwable) {
            File::delete(public_path($key.'.txt'));
            throw new \RuntimeException('indexnow_key_save_failed');
        }
        $this->removeOldKeyFile();
        $this->apiKey = $key;

        return $key;
    }

    public function getApiKeyFileContent(): string
    {
        return $this->apiKey ?: '';
    }

    public function getApiKeyFileName(): string
    {
        return ($this->safeKey($this->apiKey) ? $this->apiKey : 'missing') . '.txt';
    }

    public function getKeyFilePath(): string
    {
        return public_path($this->getApiKeyFileName());
    }

    private function safeKey(?string $key): bool
    {
        // Also accept existing, non-UUID IndexNow keys that are safe as a single filename.
        return $key !== null && preg_match('/^[a-zA-Z0-9-]{8,128}$/D', $key) === 1;
    }

    public function createKeyFile(string $apiKey): bool
    {
        if (!$this->safeKey($apiKey)) {
            return false;
        }
        $path = public_path($apiKey.'.txt');
        try {
            if (is_link($path) || (File::exists($path) && (!File::isFile($path) || trim(File::get($path)) !== $apiKey))) {
                return false;
            }
            File::replace($path, $apiKey, 0644);
            return File::isFile($path) && File::get($path) === $apiKey;
        } catch (Exception $error) {
            // The filesystem message and filename contain the key itself.
            Log::error('Could not create the IndexNow verification file', ['exception_type' => $error::class]);
            return false;
        }
    }

    public function removeOldKeyFile(): bool
    {
        if (!$this->apiKey) {
            return true;
        }
        try {
            if (!$this->safeKey($this->apiKey) || is_link($this->getKeyFilePath())) {
                return false;
            }
            return !File::exists($this->getKeyFilePath())
                || ($this->validateKeyFile() && File::delete($this->getKeyFilePath()));
        } catch (Exception $error) {
            Log::error('Could not remove the IndexNow verification file', ['exception_type' => $error::class]);
            return false;
        }
    }

    public function keyFileExists(): bool
    {
        return $this->safeKey($this->apiKey) && !is_link($this->getKeyFilePath()) && File::isFile($this->getKeyFilePath());
    }

    public function validateKeyFile(): bool
    {
        if (!$this->keyFileExists()) {
            return false;
        }
        try {
            return trim(File::get($this->getKeyFilePath())) === $this->apiKey;
        } catch (Exception $error) {
            Log::error('Could not read the IndexNow verification file', ['exception_type' => $error::class]);
            return false;
        }
    }
}
