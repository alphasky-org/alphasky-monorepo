<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Process;
use function Illuminate\Support\php_binary;

/** Install only the authenticated native language dependencies, then reboot before applying their model hooks. */
final class PublishedTranslationInstaller extends DesignCatalogInstaller
{
    public function execute(array $artifact, callable $download): array
    {
        $plan = $artifact['translation_plan'] ?? null;
        if (($artifact['role'] ?? '') !== 'site_translation' || !is_array($plan) || ($plan['action'] ?? '') !== 'site.translate_published') {
            throw new RuntimeException('invalid_translation_artifact');
        }
        foreach (['package','brand','settings_plan','page_blocks','homepage_shortcode','catalog_only'] as $key) {
            if (!empty($artifact[$key])) throw new RuntimeException('invalid_translation_artifact');
        }
        $packages = [];
        foreach ($artifact['dependency_packages'] ?? [] as $package) {
            $name = $package['name'] ?? null;
            if (!in_array($name, PublishedPageTranslation::PACKAGES, true) || isset($packages[$name])) throw new RuntimeException('invalid_translation_dependency');
            $packages[$name] = $package;
        }
        $directory = storage_path('app/private/website-design');
        if (!is_dir($directory) && !mkdir($directory,0700,true) && !is_dir($directory)) throw new RuntimeException('translation_lock_unavailable');
        $lock = fopen($directory.'/translation.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('translation_lock_unavailable');
        try {
            $snapshot = (new PublishedPageTranslation())->inventory((string)($plan['target_locale'] ?? ''), ($plan['homepage_slider'] ?? false) === true);
            if (!is_string($plan['revision'] ?? null) || !hash_equals($snapshot['revision'],$plan['revision'])
                || $snapshot['source_locale'] !== ($plan['source_locale'] ?? null)) throw new RuntimeException('translation_source_changed');
            foreach (PublishedPageTranslation::PACKAGES as $name) {
                if (isset($packages[$name])) {
                    $this->install([$packages[$name]],$download);
                } else {
                    $manifest = json_decode((string)@file_get_contents(base_path('platform/plugins/'.$name.'/plugin.json')), true);
                    if (($manifest['id'] ?? '') !== 'alphasky/'.$name) throw new RuntimeException('translation_dependency_missing');
                    if (!in_array($name, $this->active(), true)) {
                        $this->command(['cms:plugin:activate',$name]);
                        if (is_dir(base_path('platform/plugins/'.$name.'/database/migrations'))) {
                            $this->command(['migrate','--force','--path=platform/plugins/'.$name.'/database/migrations']);
                        }
                        $this->command(['cms:publish:assets']);
                        $this->command(['cache:clear']);
                    }
                }
            }
            $bootstrap = <<<'CODE'
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$plan = json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
try {
    echo json_encode((new Alphasky\Base\Supports\WebsiteDesign\PublishedPageTranslation())->apply($plan),JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    report($error);
    if (preg_match('/^[a-z][a-z_]{2,60}$/D', $error->getMessage())) fwrite(STDERR, $error->getMessage());
    exit(1);
}
CODE;
            $process = new Process([php_binary(), '-r', $bootstrap], base_path(), null, json_encode($plan,JSON_THROW_ON_ERROR), 600);
            $process->run();
            if (!$process->isSuccessful()) {
                // Never include page text, raw SQL or database bindings in a client-visible response.
                $reason = trim($process->getErrorOutput());
                throw new RuntimeException(preg_match('/^[a-z][a-z_]{2,60}$/D',$reason) ? 'translation_apply_failed: '.$reason : 'translation_apply_failed');
            }
            $result = json_decode(trim($process->getOutput()), true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($result['verify'] ?? null) || count($result['verify']) !== ($result['pages_count'] ?? null)
                || ($result['target_locale'] ?? null) !== $plan['target_locale']) throw new RuntimeException('translation_verification_failed');
            $this->command(['cache:clear']);
            $this->command(['view:clear']);
            foreach ($result['verify'] as $page) $this->verifyPage($page, $result['url_locale']);
            return ['target_locale'=>$result['target_locale'], 'pages_count'=>$result['pages_count'], 'translated_segments'=>$result['translated_segments']];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function verifyPage(array $page, string $locale): void
    {
        $base = rtrim((string)config('app.url'),'/');
        $path = $page['path'] ?? '';
        if (!str_starts_with($path,'/') || str_starts_with($path,'//') || preg_match('/[\x00-\x20\\\\]/',$path)) {
            throw new RuntimeException('translation_page_route_invalid');
        }
        $url = $base.$path;
        for ($i=0; $i<4; ++$i) {
            $response = Http::withoutRedirecting()->connectTimeout(7)->timeout(20)->withHeaders(['Cache-Control'=>'no-cache'])->get($url);
            if (!$response->redirect()) break;
            $location = $response->header('Location');
            if (str_starts_with($location,'/') && !str_starts_with($location,'//')) $location = $base.$location;
            if (!str_starts_with($location,$base.'/') || str_contains($location,'\\')) throw new RuntimeException('translation_redirect_invalid');
            $url = $location;
        }
        if (!$response->successful()) throw new RuntimeException('translation_page_unavailable');
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument();
            if (!$dom->loadHTML('<?xml encoding="utf-8"?>'.$response->body(), LIBXML_NONET)) throw new RuntimeException('translation_page_unreadable');
            $xpath = new \DOMXPath($dom);
            $language = strtolower(str_replace('_','-', $xpath->evaluate('string(/html/@lang)')));
            $expected = strtolower(str_replace('_','-', $locale));
            if ($language !== $expected && !str_starts_with($language,$expected.'-')) throw new RuntimeException('translation_page_locale_mismatch');
            if (!empty($page['managed_slider']) && $xpath->query('//*[@data-design-section="slider" and @data-managed-slider]')->length !== 1) {
                throw new RuntimeException('managed_slider_not_published');
            }
            $groups = PublishedTranslationSections::rendered($xpath);
            $verifiedText = false;
            $indexes = [];
            foreach ($page['sections'] ?? [] as $section) {
                $name = $section['name'];
                $index = $indexes[$name] ?? 0;
                $indexes[$name] = $index + 1;
                $group = $groups[$name][$index] ?? null;
                if ($group === null) throw new RuntimeException('translation_section_missing');
                foreach ($section['samples'] as $phrase) {
                    if (!PublishedTranslationSections::contains($group,$phrase)) throw new RuntimeException('translation_section_text_mismatch');
                    $verifiedText = true;
                }
            }
            if (!$verifiedText && !empty($page['samples'])) {
                $rendered = PublishedTranslationSections::text($xpath,$dom);
                if (!array_filter($page['samples'], fn ($sample) => PublishedTranslationSections::contains($rendered,$sample))) {
                    throw new RuntimeException('translation_page_text_mismatch');
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
