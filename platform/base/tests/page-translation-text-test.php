<?php

use Alphasky\Base\Supports\WebsiteDesign\PageTranslationText;
use Alphasky\Base\Supports\WebsiteDesign\SiteControlPanel;
use Illuminate\Contracts\Console\Kernel;

require $argv[1] . '/vendor/autoload.php';
$app = require $argv[1] . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
require_once dirname(__DIR__) . '/src/Supports/WebsiteDesign/PageTranslationText.php';
require_once dirname(__DIR__) . '/src/Supports/WebsiteDesign/SiteControlPanel.php';

$checks = 0;
function check(bool $passes, string $message): void
{
    global $checks;
    if (! $passes) {
        throw new RuntimeException($message);
    }
    $checks++;
}

$slides = [
    ['title' => 'الطاقة', 'text' => 'اتصل بنا', 'image' => 'uploads/solar.jpg', 'link' => '/about', 'color' => '#ab1243', 'unknown' => ['state' => 'retained']],
    ['title' => 'A custom title', 'text' => 'البطاريات', 'image' => 'uploads/storage.jpg', 'link' => 'https://external.example/'],
];
$fields = [
    ['name' => 'headline', 'type' => 'text', 'default' => 'حلول الطاقة'],
    ['name' => 'map_query', 'type' => 'text', 'default' => 'سحاب'],
    ['name' => 'phone', 'type' => 'text', 'default' => '+962777777777'],
    ['name' => 'email', 'type' => 'text', 'default' => 'info@site.example'],
    ['name' => 'height', 'type' => 'text', 'default' => 'auto'],
    ['name' => 'layout', 'type' => 'text', 'default' => 'masonry'],
    ['name' => 'design_spacing', 'type' => 'text', 'default' => 'compact'],
    ['name' => 'design_surface', 'type' => 'text', 'default' => 'elevated'],
    ['name' => 'design_corners', 'type' => 'text', 'default' => 'rounded'],
    ['name' => 'special', 'type' => 'text', 'default' => 'protected', 'translatable' => false],
    ['name' => 'slides', 'type' => 'repeater', 'default' => $slides, 'fields' => [
        ['name' => 'title', 'type' => 'text'], ['name' => 'text', 'type' => 'textarea'],
        ['name' => 'image', 'type' => 'text'], ['name' => 'link', 'type' => 'url'], ['name' => 'color', 'type' => 'color'],
    ]],
];
shortcode()->register('translation-canvas-test', 'Test canvas', null, fn () => '');
shortcode()->setDesignSchema('translation-canvas-test', ['kind' => 'content', 'fields' => $fields]);
$service = new PageTranslationText();
$source = '[translation-canvas-test data_custom="ar" phone="+962777777777"][/translation-canvas-test]';
$dictionary = ['حلول الطاقة' => 'Energy solutions', 'الطاقة' => 'Energy', 'اتصل بنا' => 'Contact us', 'البطاريات' => 'Batteries', 'سحاب' => 'Sahab', 'النص' => 'Text', 'الوصف' => 'Description', 'عرض & ثمن' => 'Offer & price', 'المساعدة' => 'Help', 'الموقع' => 'Site'];
$mapper = fn (string $text): string => $dictionary[$text] ?? $text;
$link = fn (string $url): string => $url === '/about' ? '/en/about' : $url;
$observed = [];
$identity = $service->content($source, function (string $text) use (&$observed) {
    $observed[] = $text;
    return $text;
});
check($source === $identity, 'Inventory changed stored content');
check(in_array('البطاريات', $observed, true), 'Default nested rows missing');
check(in_array('سحاب', $observed, true), 'Default place name missing');
check(! array_intersect($observed, ['uploads/solar.jpg', '/about', 'https://external.example/', 'info@site.example', '#ab1243', '+962777777777', 'protected', 'auto', 'masonry', 'elevated', 'rounded', 'compact']), 'Fixed fields entered the language callback');

$target = $service->content($source, $mapper, $link);
$attributes = shortcode()->getCompiler()->getAttributes($target);
check($attributes['headline'] === 'Energy solutions' && $attributes['map_query'] === 'Sahab', 'Translated defaults not materialized');
check($attributes['phone'] === '+962777777777' && $attributes['data_custom'] === 'ar' && ! isset($attributes['email'], $attributes['layout']), 'Unrelated attributes changed');
$rows = SiteControlPanel::decodeRows($attributes['slides']);
check($rows[0]['title'] === 'Energy' && $rows[1]['text'] === 'Batteries' && $rows[1]['title'] === 'A custom title', 'Existing translations or new rows incorrect');
check($rows[0]['image'] === $slides[0]['image'] && $rows[0]['unknown'] === $slides[0]['unknown'] && $rows[0]['color'] === $slides[0]['color'], 'Media or unknown properties lost');
check($rows[0]['link'] === '/en/about' && $rows[1]['link'] === $slides[1]['link'], 'Link rewriting ignored scope');
check($service->content($target, $mapper, $link) === $target, 'Translation should be idempotent');

$html = <<<'HTML'
<!-- النص --><p id="النص" data-copy='title="النص"' title="الوصف"> عرض &amp; ثمن </p><a href='/about'>اتصل بنا</a><img alt='النص' src='/storage/image.svg' data-bound="a > b"><script>let x = 'النص';</script><pre>النص [translation-canvas-test]</pre><style>.a{font:سمك}</style><span>المساعدة info@site.example</span><a href="tel:+962777777777">+962777777777</a><div>https://external.example/الموقع</div>[opaque token="النص"][/opaque]<p>{{ token }} ${private} {key}</p>
HTML;
$samples = [];
$localized = $service->content($html, function ($text) use ($mapper, &$samples) {
    $samples[] = $text;
    return $mapper($text);
}, $link);
check(str_contains($localized, 'title="Description"> Offer &amp; price </p>') && str_contains($localized, '<a href="/en/about">Contact us'), 'HTML text, whitespace, link or accessibility translation failed');
check(str_contains($localized, "data-copy='title=\"النص\"'") && str_contains($localized, "src='/storage/image.svg' data-bound=\"a > b\"") && str_contains($localized, '<!-- النص -->'), 'HTML structure or image asset changed');
check(str_contains($localized, "<script>let x = 'النص';</script><pre>النص [translation-canvas-test]</pre><style>.a{font:سمك}</style>"), 'Executable/example content changed');
check(str_contains($localized, 'Help info@site.example') && str_contains($localized, '[opaque token="النص"][/opaque]'), 'Private address or opaque shortcode changed');
check(! array_intersect($samples, ['token', 'private', 'key', 'info@site.example', 'https://external.example/الموقع', '+962777777777']), 'Private values sent to translator');
check($service->content($html, fn ($text) => $text) === $html, 'Entity or quoting churn on inventory');
check($service->content('<p>النص</p>', fn () => '<img> [shortcode]') === '<p>&lt;img&gt; &#91;shortcode&#93;</p>', 'HTML/shortcode injection into markup');
check($service->content('[google-map]سحاب[/google-map][youtube-video]https://www.youtube.com/watch?v=abcdefgh[/youtube-video]', $mapper) === '[google-map]Sahab[/google-map][youtube-video]https://www.youtube.com/watch?v=abcdefgh[/youtube-video]', 'Map label or video reference mishandled');
$custom = str_replace('data_custom="ar"', 'headline="عنوان محرر" data_custom="ar"', $target);
$custom = str_replace(' headline="Energy solutions"', '', $custom);
check(shortcode()->getCompiler()->getAttributes($service->content($custom, $mapper))['headline'] === 'عنوان محرر', 'A previously edited target was overwritten');
check(shortcode()->getAll()['translation-canvas-test']['design_schema']['fields'] === $fields, 'Shared source defaults mutated');
$punctuation = 'Energy [2026] "new"';
$literal = $service->content($source, fn ($text) => $text === 'حلول الطاقة' ? $punctuation : $text);
check(shortcode()->getCompiler()->getAttributes($literal)['headline'] === $punctuation, 'Native round-trip changed brackets or quotes');
$legacy = [['key' => 'title', 'value' => 'الطاقة'], ['key' => 'image', 'value' => 'uploads/solar.jpg']];
shortcode()->setDesignSchema('translation-canvas-test', ['kind' => 'content', 'fields' => [
    ['name' => 'items', 'type' => 'repeater', 'default' => [$legacy], 'fields' => [['name' => 'title', 'type' => 'text'], ['name' => 'image', 'type' => 'text']]],
]]);
$values = shortcode()->getCompiler()->getAttributes($service->content($source, $mapper));
check(SiteControlPanel::decodeRows($values['items'])[0] === ['title' => 'Energy', 'image' => 'uploads/solar.jpg'], 'Native keyed repeater form was not translated');
echo "Passed $checks page body/section translation checks.\n";
