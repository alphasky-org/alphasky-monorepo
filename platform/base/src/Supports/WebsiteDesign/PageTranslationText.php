<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use RuntimeException;

final class PageTranslationText
{
    // Match storage tokens, retaining HTML and shortcode syntax in its original form.
    private const TOKENS = <<<'REGEX'
~<!--[\s\S]*?(?:-->|\z)|<(script|style|pre|code|textarea|svg|math|template)\b(?:[^>"']++|"[^"]*"|'[^']*')*>[\s\S]*?(?:</\1\s*>|\z)|</?[a-z][\w:-]*(?:[^>"']++|"[^"]*"|'[^']*')*>|<![^>]*>|\[\[/?[a-z][\w-]*(?:[^\]"']++|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')*\]\]|\[/?[a-z][\w-]*(?=[\s/\]])(?:[^\]"']++|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*')*\]~i
REGEX;

    private const PRIVATE_OR_FIXED_TEXT = <<<'REGEX'
~((?:[\w.+-]+@[\w.-]+\.[\pL]{2,}|(?:[\w+.-]+://|www\.|mailto:|tel:|data:|javascript:)[^\s<>]+|(?<!\w)(?:\+?\d[\d ().-]{6,}\d)(?!\w)|\{\{[^{}]+\}\}|\$\{[^{}]+\}|\{[a-z][\w.:-]*\}))~iu
REGEX;

    public function content(string $body, callable $translate, ?callable $localizeUrl = null): string
    {
        $registry = function_exists('shortcode') ? shortcode() : null;
        return $this->markup($body, $translate, $localizeUrl, $registry);
    }

    private function markup(string $body, callable $translate, ?callable $localizeUrl, ?object $registry): string
    {
        $schemas = $registry?->getAll() ?? [];
        $matched = preg_match_all(self::TOKENS, $body, $matches, PREG_OFFSET_CAPTURE);

        if ($matched === false) {
            throw new RuntimeException('invalid_page_translation_content');
        }

        $result = '';
        $offset = 0;
        foreach ($matches[0] as [$token, $start]) {
            $end = $start + strlen($token);
            $result .= $this->htmlText(substr($body, $offset, $start - $offset), $translate);
            if (preg_match('~^\[([a-z][\w-]*)[\s/\]]~i', $token, $name)) {
                $schema = $schemas[$name[1]]['design_schema'] ?? [];
                if (($schema['kind'] ?? '') === 'content') {
                    $token = $this->shortcodeTag($registry, $name[1], $token, $schema['fields'] ?? [], $translate, $localizeUrl);
                }
            } elseif (preg_match('~^<[a-z]~i', $token) && ! preg_match('~^<(?:script|style|pre|code|textarea|svg|math|template)\b~i', $token)) {
                $token = $this->htmlTag($token, $translate, $localizeUrl);
            }
            $result .= $token;
            $offset = $end;
        }

        return $result . $this->htmlText(substr($body, $offset), $translate);
    }

    private function htmlTag(string $tag, callable $translate, ?callable $localizeUrl): string
    {
        // Consume every attribute so title-like substrings inside other values are never treated as attributes.
        $pattern = <<<'REGEX'
~(\s+)([^\s=/>]+)(\s*=\s*)(?:"([^"]*)"|'([^']*)'|([^\s"'=<>\x60]+))~
REGEX;
        return preg_replace_callback($pattern, function (array $match) use ($translate, $localizeUrl) {
            $name = strtolower($match[2]);
            $raw = $match[4] ?? $match[5] ?? $match[6];
            $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($name === 'href' && $localizeUrl) {
                $value = $localizeUrl($decoded);
            } elseif (in_array($name, ['alt', 'title', 'aria-label', 'placeholder'], true)) {
                $value = $this->plain($decoded, $translate);
            } else {
                return $match[0];
            }
            if (! is_string($value) || $value === $decoded) {
                return $match[0];
            }

            return $match[1] . $match[2] . $match[3] . '"' . $this->htmlEscape($value) . '"';
        }, $tag, -1, $count, PREG_UNMATCHED_AS_NULL);
    }

    private function htmlText(string $raw, callable $translate): string
    {
        $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = $this->plain($decoded, $translate);

        return $value === $decoded ? $raw : $this->htmlEscape($value);
    }

    private function htmlEscape(string $value): string
    {
        return strtr(htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'), ['[' => '&#91;', ']' => '&#93;']);
    }

    public function plain(string $value, callable $translate): string
    {
        if ($value === '' || ! preg_match('/\pL/u', $value) || preg_match('~^\s*(?:[/#]|\.{1,2}/|[\w.-]+\.(?:png|jpe?g|webp|gif|svg|pdf|css|js)\b)~i', $value)) {
            return $value;
        }

        $parts = preg_split(self::PRIVATE_OR_FIXED_TEXT, $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $index => &$part) {
            if ($index % 2 || ! preg_match('/\pL/u', $part)) {
                continue;
            }
            preg_match('/\A(\s*)(.*?)(\s*)\z/su', $part, $whitespace);
            $translated = $translate($whitespace[2]);
            if (! is_string($translated) || trim($translated) === '') {
                throw new RuntimeException('invalid_page_translation_text');
            }
            $part = $whitespace[1] . $translated . $whitespace[3];
        }

        return implode('', $parts);
    }

    private function shortcodeTag(object $registry, string $name, string $tag, array $fields, callable $translate, ?callable $localizeUrl): string
    {
        $attributes = $registry->getCompiler()->getAttributes($tag);
        foreach ($fields as $field) {
            $key = $field['name'] ?? '';
            if (! is_string($key) || ! preg_match('/^\w+$/D', $key)) {
                continue;
            }
            $source = $attributes[$key] ?? $field['default'] ?? null;
            $value = $this->field($source, $field, $translate, $localizeUrl);
            if ($value === $source) {
                continue;
            }
            if (is_array($value)) {
                $value = 'json64:' . rtrim(strtr(base64_encode(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
            }
            $generated = $registry->generateShortcode($name, [$key => $value]);
            $encoded = substr($generated, strlen($name) + 2, -strlen('][/' . $name . ']'));
            // The native scanner stops at a literal closing bracket even in quotes. Its attribute
            // decoder uses stripcslashes(), allowing literal punctuation to round-trip as octal escapes.
            $encoded = strtr($encoded, ['[' => '\133', ']' => '\135']);
            $tag = $this->replaceAttribute($tag, $key, $encoded);
        }

        return $tag;
    }

    private function replaceAttribute(string $tag, string $key, string $encoded): string
    {
        $pattern = <<<'REGEX'
~(\s+)(\w+)\s*=\s*(?:"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|[^\s\]]+)~
REGEX;
        $found = false;
        $tag = preg_replace_callback($pattern, static function (array $match) use ($key, $encoded, &$found) {
            if (strtolower($match[2]) !== $key) {
                return $match[0];
            }
            $found = true;

            return $match[1] . $encoded;
        }, $tag);
        if ($found) {
            return $tag;
        }

        return preg_replace_callback('~(\s*/?\])$~D', static fn ($end) => ' ' . $encoded . $end[1], $tag);
    }

    private function field(mixed $source, array $field, callable $translate, ?callable $localizeUrl): mixed
    {
        $type = strtolower((string) ($field['type'] ?? ''));
        $name = strtolower((string) ($field['name'] ?? ''));
        if (($field['translatable'] ?? true) === false) {
            return $source;
        }
        if ($type === 'repeater') {
            $rows = is_string($source) ? SiteControlPanel::decodeRows($source) : $source;
            if (! is_array($rows)) {
                return $source;
            }
            $initial = $rows;
            foreach ($rows as &$row) {
                if (! is_array($row)) {
                    continue;
                }
                // The native repeater form also accepts lists of {key, value} pairs. Keep row
                // ordering, additional metadata and fields that are outside the translated schema.
                if (array_is_list($row)) {
                    $childFields = array_column($field['fields'] ?? [], null, 'name');
                    foreach ($row as &$pair) {
                        $child = is_array($pair) ? $childFields[$pair['key'] ?? ''] ?? null : null;
                        if ($child && array_key_exists('value', $pair)) {
                            $pair['value'] = $this->field($pair['value'], $child, $translate, $localizeUrl);
                        }
                    }
                    unset($pair);
                    continue;
                }
                foreach ($field['fields'] ?? [] as $child) {
                    $key = $child['name'] ?? null;
                    if (is_string($key) && array_key_exists($key, $row)) {
                        $row[$key] = $this->field($row[$key], $child, $translate, $localizeUrl);
                    }
                }
            }

            return $rows === $initial ? $source : $rows;
        }
        if (! is_string($source)) {
            return $source;
        }
        if ($localizeUrl && ($type === 'url' || preg_match('/(?:^|_)(?:url|href|link)$/D', $name))) {
            return $localizeUrl($source) ?? $source;
        }
        if (! in_array($type, ['text', 'textarea', 'editor', 'richtext', 'html'], true)) {
            return $source;
        }
        $protected = '/(?:^|_)(?:id|ids|email|phone|tel|fax|whatsapp|password|secret|token|key|slug|code|icon|image|photo|media|file|src|path|url|href|link|target|color|background|width|height|size|font|class|style|css|layout|variant|spacing|corners|surface|padding|margin|gap|radius|shadow|border|opacity|breakpoint|animation|theme|provider|currency|price|amount|ratio|columns|count|format|interval|duration|position|alignment|mode|enabled)(?:_|$)/D';
        // A label for an image or link is public copy, while the URL, media identifier and presentation settings are fixed.
        if (preg_match($protected, $name) && ! preg_match('/(?:^|_)(?:label|text|caption|alt|title)$/D', $name)) {
            return $source;
        }
        if (in_array($type, ['editor', 'richtext', 'html'], true) || preg_match('~<[a-z][^>]*>~i', $source)) {
            return $this->markup($source, $translate, $localizeUrl, null);
        }

        return $this->plain($source, $translate);
    }
}
