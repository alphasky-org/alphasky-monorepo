<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Alphasky\Language\Facades\Language;
use Alphasky\Theme\Facades\ThemeOption;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** The preview renderer cannot write. Only a reviewed choice reaches the native settings writer. */
final class SliderStudio
{
    private const FIELD = 'managed_slider_template';
    public const TEMPLATES = ['classic', 'wowy-hero'];

    private function plan(string $target, ?string $expected): array
    {
        if (!in_array($target, self::TEMPLATES, true)) throw new RuntimeException('invalid_template');
        return ['version'=>1, 'action'=>'settings.update', 'group'=>'theme-appearance',
            'values'=>[self::FIELD=>$target], 'expected'=>[self::FIELD=>$expected], 'confirmed'=>true];
    }

    public function snapshot(): array
    {
        setting()->load(true);
        if (!is_plugin_active('language')) throw new RuntimeException('managed_slider_unavailable');
        ManagedHomepageSlider::registerPresentationOptions();
        $pageId = (int)theme_option('homepage_id');
        $content = DB::table('pages')->where('id', $pageId)->where('status', 'published')->value('content');
        if (!$content) throw new RuntimeException('homepage_missing');
        $raw = setting(ThemeOption::getCurrentOptionKey(self::FIELD));
        $current = $raw ?: 'classic';
        if (!in_array($current, self::TEMPLATES, true)) throw new RuntimeException('unknown_template');
        $pages = [];
        $origin = rtrim((string) config('app.url'), '/');
        $hidden = json_decode((string)setting('language_hide_languages', '[]'), true) ?: [];
        $hiddenCodes = DB::table('languages')->whereIn('lang_id', $hidden)->pluck('lang_code')->all();
        foreach (Language::getSupportedLocales() as $locale=>$language) {
            $code = $language['lang_code'];
            if (in_array($code, $hiddenCodes, true)) continue;
            $translated = $code === Language::getDefaultLocaleCode() ? $content
                : DB::table('pages_translations')->where('pages_id', $pageId)->where('lang_code', $code)->value('content');
            if (!$translated) throw new RuntimeException('missing_home_translation');
            $data = ManagedHomepageSlider::previewSource($translated, $code);
            $module ??= $data['module'];
            if ($data['module'] !== $module) throw new RuntimeException('slider_binding_mismatch');
            $url = Language::getLocalizedURL($locale, $origin.'/', [], false);
            if ($url === $origin) $url .= '/';
            if (!str_starts_with($url, $origin.'/')) throw new RuntimeException('invalid_homepage_url');
            $pages[$code] = $data + ['url'=>$url, 'rtl'=>(bool)$language['lang_is_rtl'], 'name'=>$language['lang_name']];
        }
        if (!$pages) throw new RuntimeException('no_public_languages');
        $assets = [];
        foreach (['managed-slider','sliders.wowy-hero','sliders.wowy-hero-style','sliders.wowy-hero-controls'] as $view) {
            $assets[] = hash_file('sha256', view()->getFinder()->find('packages/shortcode::'.$view));
        }
        $source = hash('sha256', json_encode([$origin, $pageId, setting('theme'), $pages, $assets,
            theme_option('managed_slider_images'), theme_option('primary_color'), theme_option('secondary_color')], JSON_THROW_ON_ERROR));
        $revision = hash('sha256', json_encode([$source, $raw], JSON_THROW_ON_ERROR));
        return compact('raw','current','pages','source','revision');
    }

    private function root(): string
    {
        return storage_path('app/private/slider-studio');
    }

    private function latest(): ?array
    {
        $path = $this->root().'/latest.json';
        return is_file($path) ? json_decode(file_get_contents($path), true, 16, JSON_THROW_ON_ERROR) : null;
    }

    private function record(array $entry): void
    {
        // Single atomic head. Retain previous receipts without copying site content.
        $root = $this->root();
        foreach ([$entry['id'].'.json', 'latest.json'] as $name) {
            $file = tempnam($root, 'receipt-');
            if (!$file || !file_put_contents($file, json_encode($entry, JSON_THROW_ON_ERROR))
                || !rename($file, $root.'/'.$name)) throw new RuntimeException('studio_storage_failed');
        }
    }

    public function preview(User $actor, string $target): array
    {
        $settings = new DesignSettings();
        $settings->authorizeForAdmin($actor, $this->plan($target, null));
        $source = $this->snapshot();
        $last = $this->latest();
        $undo = $last && $last['actor'] === $actor->getKey() && $last['status'] === 'published'
            && $last['after'] === $source['revision'] && $last['from'] === $target;
        $review = ['id'=>(string)Str::uuid(), 'actor'=>$actor->getKey(), 'expires'=>time()+900,
            'revision'=>$source['revision'], 'head'=>$last['id'] ?? null, 'target'=>$target, 'undo'=>$undo];
        $frames = [];
        foreach ($source['pages'] as $code=>$page) {
            foreach (array_unique([$source['current'], $target]) as $template) {
                $html = ManagedHomepageSlider::presentation($page['shortcode'], $page['module'], $page['slides'], $template);
                $this->assertSlider($page, $template, $html);
                $frames[$code][$template] = $html;
            }
        }
        return ['current'=>$source['current'], 'target'=>$target, 'pages'=>$source['pages'], 'frames'=>$frames,
            'undo'=>$undo, 'ticket'=>Crypt::encryptString(json_encode($review, JSON_THROW_ON_ERROR))];
    }

    public function publish(User $actor, string $ticket): string
    {
        $review = json_decode(Crypt::decryptString($ticket), true, 16, JSON_THROW_ON_ERROR);
        if ($review['actor'] !== $actor->getKey() || $review['expires'] < time()) throw new RuntimeException('invalid_review');
        $target = $review['target'];
        $settings = new DesignSettings();
        $settings->authorizeForAdmin($actor, $this->plan($target, null));
        $root = $this->root();
        if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) throw new RuntimeException('studio_storage_failed');
        $lock = fopen($root.'/publish.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('studio_busy');
        try {
            $last = $this->latest();
            if (($last['id'] ?? null) === $review['id']) {
                if (in_array($last['status'], ['published','restored'], true)
                    && $this->snapshot()['revision'] !== $last['after']) throw new RuntimeException('stale_review');
                return $last['status'];
            }
            if (($last['id'] ?? null) !== $review['head'] || in_array($last['status'] ?? '', ['applying','needs_review'], true)) {
                throw new RuntimeException('stale_review');
            }
            $snapshot = $this->snapshot();
            if ($snapshot['revision'] !== $review['revision'] || $snapshot['current'] === $target) throw new RuntimeException('stale_review');
            $entry = ['id'=>$review['id'], 'actor'=>$actor->getKey(), 'from'=>$snapshot['current'], 'to'=>$target,
                'previous'=>$review['head'], 'before'=>$snapshot['revision'], 'status'=>'applying', 'time'=>time()];
            $this->record($entry);
            try {
                $settings->applyForAdmin($actor, $entry['id'], $this->plan($target, $snapshot['raw']));
                $updated = $this->snapshot();
                if ($updated['source'] !== $snapshot['source'] || $updated['current'] !== $target) throw new RuntimeException('settings_verification_failed');
                $entry['after'] = $updated['revision'];
                try {
                    $this->verify($snapshot['pages'], $target);
                    $entry['status'] = $review['undo'] ? 'restored' : 'published';
                } catch (\Throwable $error) {
                    report($error);
                    if ($this->snapshot()['revision'] !== $updated['revision']) throw new RuntimeException('concurrent_update');
                    $settings->applyForAdmin($actor, (string)Str::uuid(), $this->plan($entry['from'], $target));
                    $this->verify($snapshot['pages'], $entry['from']);
                    $entry['status'] = 'reverted';
                }
            } catch (\Throwable $error) {
                report($error);
                $entry['status'] = 'needs_review';
            }
            $this->record($entry);
            return $entry['status'];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function verify(array $pages, string $target): void
    {
        foreach ($pages as $page) {
            $response = Http::connectTimeout(3)->timeout(8)->withoutRedirecting()
                ->withHeaders(['Cache-Control'=>'no-cache'])->get($page['url']);
            if (!$response->successful()) throw new RuntimeException('homepage_unavailable');
            $this->assertSlider($page, $target, $response->body());
        }
    }

    public function assertSlider(array $page, string $target, string $html): void
    {
        $doc = new \DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($doc);
        $nodes = $xpath->query('//*[@data-managed-slider and not(ancestor-or-self::*[@hidden or @aria-hidden="true" or self::template])]');
        $node = $nodes->item(0);
        if ($nodes->length !== 1 || $node->getAttribute('data-managed-slider') !== $page['module']
            || ($node->getAttribute('data-slider-template') ?: 'classic') !== $target) throw new RuntimeException('unexpected_slider');
        $rows = $xpath->query('.//article', $node);
        if ($rows->length !== $page['slides']->count()) throw new RuntimeException('slider_count_changed');
        foreach ($page['slides'] as $i=>$slide) {
            $row = $rows->item($i);
            $title = $xpath->query('.//h2', $row)->item(0);
            $description = $xpath->query('.//p', $row)->item(0);
            $image = $xpath->query('.//img', $row)->item(0);
            $button = $xpath->query('.//a', $row)->item(0);
            if (!$title || trim($title->textContent) !== trim($slide->localized_title ?: $slide->title)
                || trim($description?->textContent ?? '') !== trim((string)($slide->localized_description ?: $slide->description))
                || ($slide->image && $image?->getAttribute('src') !== \Alphasky\Media\Facades\RvMedia::getImageUrl($slide->image))
                || ($slide->button_text && preg_match('~^(?:https?://|/(?!/)|#)~i', (string)$slide->button_url)
                    && ($button?->getAttribute('href') !== $slide->button_url
                        || trim($button->textContent) !== trim($slide->localized_button_text ?: $slide->button_text)))) {
                throw new RuntimeException('unexpected_slide');
            }
        }
    }
}
