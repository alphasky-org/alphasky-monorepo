<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use DOMDocument;
use DOMNode;
use DOMXPath;
use RuntimeException;

/** Compare the rendered, editable text of each native homepage section with that same section on its public page. */
final class PublishedTranslationSections
{
    public static function expected(string $source, string $localized, array $translations): array
    {
        $sourceBlocks = [];
        foreach (SiteControlPanel::chunks($source) as $chunk) {
            if (isset($chunk['name'])) $sourceBlocks[$chunk['name']][] = $chunk['raw'];
        }
        $indexes = [];
        $checks = [];
        $registry = shortcode();
        foreach (SiteControlPanel::chunks($localized) as $chunk) {
            $name = $chunk['name'] ?? '';
            // HomepageBlueprint registers these editable presentation shortcodes and their public section markers.
            if (!preg_match('/^design-[0-9a-f]{12}-frontend-[a-z][a-z0-9_-]*$/D', $name)
                || ($registry->getAll()[$name]['design_schema']['kind'] ?? '') !== 'content') continue;
            $index = $indexes[$name] ?? 0;
            $indexes[$name] = $index + 1;
            $raw = $chunk['raw'];
            $original = $sourceBlocks[$name][$index] ?? $raw;
            $targetPhrases = self::phrases($raw);
            $sourcePhrases = $original === $raw ? $targetPhrases : self::phrases($original);
            $targetSections = self::groups((string)$registry->compile($raw, true));
            $sourceSections = $original === $raw ? $targetSections : self::groups((string)$registry->compile($original, true));
            foreach (array_unique([...array_keys($targetSections), ...array_keys($sourceSections)]) as $section) {
                $count = max(count($targetSections[$section] ?? []), count($sourceSections[$section] ?? []));
                for ($i=0; $i<$count; ++$i) {
                    $rendered = $targetSections[$section][$i] ?? '';
                    $baseline = $sourceSections[$section][$i] ?? '';
                    $samples = [];
                    foreach ($targetPhrases as $phrase => $_) {
                        if (self::contains($rendered, $phrase)) $samples[$phrase] = true;
                    }
                    // If the view accidentally reads its source defaults, its translated field must still be verified.
                    foreach ($sourcePhrases as $phrase => $_) {
                        $expected = $translations[hash('sha256',$phrase)] ?? null;
                        if (isset($targetPhrases[$expected]) && self::contains($baseline,$phrase)) $samples[$expected] = true;
                    }
                    $checks[] = ['name'=>$section, 'samples'=>array_keys($samples)];
                }
            }
        }
        return $checks;
    }

    private static function phrases(string $shortcode): array
    {
        $phrases = [];
        (new PageTranslationText())->content($shortcode, static function (string $phrase) use (&$phrases): string {
            $phrases[$phrase] = true;
            return $phrase;
        });
        return $phrases;
    }

    private static function groups(string $fragment): array
    {
        if (!str_contains($fragment,'data-design-section')) return [];
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument();
            if (!$dom->loadHTML('<?xml encoding="utf-8"?>'.$fragment, LIBXML_NONET)) {
                throw new RuntimeException('translation_section_unreadable');
            }
            return self::rendered(new DOMXPath($dom));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public static function rendered(DOMXPath $xpath): array
    {
        $groups = [];
        foreach ($xpath->query('//*[@data-design-section]') as $node) {
            $name = $node->getAttribute('data-design-section');
            if ($name !== '') $groups[$name][] = self::text($xpath,$node);
        }
        return $groups;
    }

    public static function text(DOMXPath $xpath, DOMNode $root): string
    {
        $pieces = [];
        foreach ($xpath->query('descendant-or-self::*/text() | descendant-or-self::*/@aria-label | descendant-or-self::*/@alt | descendant-or-self::*/@placeholder | descendant-or-self::*/@title', $root) as $node) {
            $hidden = false;
            for ($ancestor = $node->parentNode; $ancestor instanceof \DOMElement; $ancestor = $ancestor->parentNode) {
                if (in_array(strtolower($ancestor->tagName), ['script','style','template','noscript'],true)
                    || $ancestor->hasAttribute('hidden') || strtolower($ancestor->getAttribute('aria-hidden')) === 'true'
                    || preg_match('/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*hidden)\s*(?:!important\s*)?(?:;|$)/i',$ancestor->getAttribute('style'))) {
                    $hidden = true;
                    break;
                }
            }
            if (!$hidden) $pieces[] = $node->nodeValue;
        }
        return self::normalize(implode(' ', $pieces));
    }

    private static function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    public static function contains(string $rendered, string $phrase): bool
    {
        $phrase = self::normalize($phrase);
        return $phrase !== '' && str_contains($rendered,$phrase);
    }
}
