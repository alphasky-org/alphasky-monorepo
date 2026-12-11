<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\User;
use Alphasky\Base\Facades\EmailHandler;
use Alphasky\Setting\Facades\Setting;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class EmailTemplateOperation
{
    public static function choices(bool $messagesOnly = false): array
    {
        $choices = [];
        foreach (EmailHandler::getTemplates() as $type => $modules) {
            foreach ($modules as $module => $group) {
                foreach ($group['templates'] ?? [] as $name => $template) {
                    if ($messagesOnly && empty($template['subject'])) {
                        continue;
                    }
                    $choices[] = ['value' => "$type.$module.$name", 'label' => trans($template['title'] ?? $name).' ('.$module.')'];
                }
            }
        }

        return $choices;
    }

    public static function run(string $name, array $args, User $actor): array
    {
        $id = $args['template'] ?? 'core.setting.test';
        if (! is_string($id) || ! in_array($id, array_column(self::choices(), 'value'), true)
            || ! preg_match('/^[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+$/D', $id)) {
            throw ValidationException::withMessages(['template' => [trans('validation.in', ['attribute' => 'template'])]]);
        }
        [$type,$module,$template] = explode('.', $id);
        if ($name === 'settings.email.test.send') {
            $definition = EmailHandler::getTemplateData($type, $module, $template);
            if (empty($definition['subject'])) {
                throw new RuntimeException('email_template_subject_required');
            }
            $sent = EmailHandler::setModule($module)->sendUsingTemplate($template, $args['email'], [], true, $type);
            if (! $sent) {
                throw new RuntimeException('email_template_disabled');
            }

            return ['template' => $id, 'submitted' => true];
        }
        $path = get_setting_email_template_path($module, $template);
        $content = get_setting_email_template_content($type, $module, $template);
        if ($name === 'settings.email.template.restore') {
            if (File::exists($path) && ! File::delete($path)) {
                throw new RuntimeException('settings_operation_failed');
            }
            Setting::delete([get_setting_email_subject_key($type, $module, $template)]);

            return ['template' => $id, 'restored' => true];
        }
        $revision = hash('sha256', $content);
        $segments = self::segments($content);
        if ($name === 'settings.email.template.preview') {
            $texts = array_map(static fn ($s) => $s['text'], $segments);

            return ['template' => $id, 'revision' => $revision, 'segments' => $texts,
                'preview' => implode("\n", array_filter($texts)),
                'preview_url' => route('settings.email.template.preview', [$type, $module, $template], false)];
        }
        if (! hash_equals($revision, (string) $args['revision'])) {
            throw new RuntimeException('settings_changed');
        }
        $index = (int) $args['segment'];
        $text = (string) $args['text'];
        if (! isset($segments[$index]) || mb_strlen($text) > 6000) {
            throw new RuntimeException('invalid_email_template_segment');
        }
        // Escape literal braces as well as HTML: client text can never introduce template instructions.
        $text = strtr(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), ['{' => '&#123;', '}' => '&#125;']);
        $segment = $segments[$index];
        if ($index === 0) {
            $text = '<!--alphasky:note--><p>'.nl2br($text, false).'</p><!--/alphasky:note-->';
        } else {
            $text = nl2br($text, false);
        }
        $new = substr_replace($content, $text, $segment['offset'], $segment['length']);
        File::ensureDirectoryExists(dirname($path));
        File::replace($path, $new);
        if (get_setting_email_template_content($type, $module, $template) !== $new) {
            throw new RuntimeException('settings_operation_failed');
        }

        return ['template' => $id, 'segment' => $index, 'revision' => hash('sha256', $new)];
    }

    /** Keep the original HTML, link destinations and all runtime variables outside editable spans. */
    private static function segments(string $content): array
    {
        $note = '~<!--alphasky:note--><p>(.*?)</p><!--/alphasky:note-->~s';
        if (preg_match($note, $content, $m, PREG_OFFSET_CAPTURE)) {
            $intro = ['text' => html_entity_decode(strip_tags($m[1][0])), 'offset' => $m[0][1], 'length' => strlen($m[0][0])];
        } else {
            // A header fragment ends mid-layout; a footer fragment begins mid-layout.
            $offset = strpos($content, '{{ footer }}');
            if ($offset === false) {
                $offset = stripos($content, '</html>') !== false ? 0 : strlen($content);
            }
            $intro = ['text' => '', 'offset' => $offset, 'length' => 0];
        }
        $out = [$intro];
        $pattern = <<<'RX'
~<!--.*?-->|<(script|style|head|textarea|title)\b[^>]*>.*?</\1\s*>|<(?:"[^"]*"|'[^']*'|[^'">])*>|\{\{.*?\}\}|\{%.*?%\}|\{\#.*?\#\}|[^<{]+|. ~isx
RX;
        preg_match_all($pattern, $content, $parts, PREG_OFFSET_CAPTURE);
        foreach ($parts[0] as [$raw,$offset]) {
            if ($intro['length'] && $offset >= $intro['offset'] && $offset < $intro['offset'] + $intro['length']) {
                continue;
            }
            $trim = trim($raw);
            if ($trim === '' || str_starts_with($trim, '<')) {
                continue;
            }
            if (str_starts_with($trim, '{')) {
                // Only literal translations with no arguments are editable. Dynamic expressions remain intact.
                if (! preg_match("~^\\{\\{\\s*'([A-Za-z0-9_:./-]+)'\\s*\\|\\s*trans\\s*\\}\\}$~D", $trim, $m)) {
                    continue;
                }
                $text = trans($m[1]);
            } else {
                $text = html_entity_decode($trim, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            if (! is_string($text) || trim($text) === '') {
                continue;
            }
            $out[] = ['text' => $text, 'offset' => $offset + strpos($raw,$trim), 'length' => strlen($trim)];
        }

        return $out;
    }
}
