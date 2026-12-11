<?php

use Alphasky\Base\Supports\WebsiteDesign\PageTranslationText;
use Alphasky\Base\Supports\WebsiteDesign\PublishedTranslationInstaller;
use Alphasky\Base\Supports\WebsiteDesign\PublishedTranslationSections;
use Alphasky\Base\Supports\WebsiteDesign\SiteControlPanel;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

require $argv[1] . '/vendor/autoload.php';
$app = require $argv[1] . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$src = dirname(__DIR__) . '/src/Supports/WebsiteDesign/';
foreach (['PageTranslationText', 'SiteControlPanel', 'PublishedTranslationSections', 'DesignCatalogInstaller', 'PublishedTranslationInstaller'] as $class) {
    require_once $src . $class . '.php';
}
config(['app.url' => 'https://fixture.example', 'cache.default' => 'array']);

$checks = 0;
function check(bool $valid, string $message): void
{
    global $checks;
    if (! $valid) {
        throw new LogicException($message);
    }
    $checks++;
}

$sections = [
    'navigation' => ['القائمة الرئيسية', 'Main menu'],
    'slider' => ['طاقة مستدامة', 'Sustainable energy'],
    'about' => ['نبذة عن الشركة', 'About the company'],
    'services' => ['حلول الطاقة', 'Energy solutions'],
    'contact' => ['تواصل معنا', 'Contact our team'],
    'footer' => ['جميع الحقوق محفوظة', 'All rights reserved'],
];
$dictionary = [
    'المزيد' => 'Learn more',
    'مسودة في الإعدادات' => 'Private configuration note',
    'الأنظمة الشمسية' => 'Solar systems',
    'البطاريات' => 'Battery storage',
    'المخطط الهندسي' => 'Engineering diagram',
];

$source = '';
foreach ($sections as $id => [$arabic, $english]) {
    $dictionary[$arabic] = $english;
    $name = 'design-aaaaaaaaaaaa-frontend-' . $id;
    $schema = [
        ['name' => 'title', 'type' => 'text', 'default' => $arabic],
        ['name' => 'cta', 'type' => 'text', 'default' => 'المزيد'],
        ['name' => 'unrendered', 'type' => 'text', 'default' => 'مسودة في الإعدادات'],
    ];
    $rows = [['label' => 'الأنظمة الشمسية'], ['label' => 'البطاريات']];
    if ($id === 'slider') {
        $schema[] = ['name' => 'slides', 'type' => 'repeater', 'default' => $rows, 'fields' => [['name' => 'label', 'type' => 'text']]];
    }
    if ($id === 'services') {
        $schema[] = ['name' => 'image_alt', 'type' => 'text', 'default' => 'المخطط الهندسي'];
    }
    shortcode()->register($name, $english, null, static function ($attrs) use ($id, $arabic, $rows) {
        $items = '';
        if ($id === 'slider') {
            $slides = is_string($attrs->slides) ? SiteControlPanel::decodeRows($attrs->slides) : $rows;
            foreach ($slides as $slide) {
                $items .= '<p>' . e($slide['label']) . '</p>';
            }
        }
        if ($id === 'services') {
            $items = '<img src="/illustration.png" alt="' . e($attrs->image_alt ?? 'المخطط الهندسي') . '">';
        }

        return '<section data-design-home data-design-section="' . $id . '"><h2>' . e($attrs->title ?? $arabic)
            . '</h2>' . $items . '<a href="#contact">' . e($attrs->cta ?? 'المزيد') . '</a></section>';
    });
    shortcode()->setDesignSchema($name, ['kind' => 'content', 'fields' => $schema]);
    $source .= shortcode()->generateShortcode($name);
}
$map = static fn (string $text): string => $dictionary[$text] ?? $text;
$target = (new PageTranslationText())->content($source, $map);
$values = [];
foreach ($dictionary as $arabic => $english) {
    $values[hash('sha256', $arabic)] = $english;
}
$expected = (new PublishedTranslationSections())->expected($source, $target, $values);
check(count($expected) === 6, 'Every generated section must be verified');
check(array_column($expected, 'name') === array_keys($sections), 'Section order or identity changed');
foreach ($expected as $section) {
    $id = $section['name'];
    check(in_array($sections[$id][1], $section['samples'], true), 'No native heading sample for ' . $id);
    check(! in_array('Private configuration note', $section['samples'], true), 'Unused field must not block real pages');
}
check(! array_diff(['Solar systems', 'Battery storage'], $expected[1]['samples']), 'All visible repeater rows must be verified');
check(in_array('Engineering diagram', $expected[3]['samples'], true), 'Accessible localized image label missing');

$markup = (string)shortcode()->compile($target, true);
$page = ['path' => '/en', 'samples' => ['One English phrase'], 'sections' => $expected];
$installer = new PublishedTranslationInstaller();
$verify = static function (string $content, bool $valid, string $case) use ($installer, $page) {
    Http::swap(new Factory());
    Http::preventStrayRequests();
    Http::fake(['https://fixture.example/en' => Http::response('<html lang="en"><head><title>One English phrase</title></head><body><p>One English phrase</p>' . $content . '</body></html>')]);
    try {
        $installer->verifyPage($page, 'en');
    } catch (RuntimeException $error) {
        check(! $valid && str_starts_with($error->getMessage(), 'translation_'), $case . ': ' . $error->getMessage());
        return;
    }
    check($valid, $case . ' was incorrectly accepted');
};
$verify($markup, true, 'Full correct public render');
$verify(str_replace('<h2>Contact our team</h2>', '<h2>تواصل معنا</h2>', $markup), false, 'Five of six translated, shared CTA present');
$withoutAbout = preg_replace('~<section data-design-home data-design-section="about">.*?</section>~s', '', $markup);
$verify($withoutAbout . '<aside>About the company Learn more</aside>', false, 'Missing About group with matching external content');
$missingRow = str_replace('<p>Battery storage</p>', '<p>البطاريات</p>', $markup);
$verify($missingRow, false, 'Second row still Arabic');
$verify($missingRow . '<footer>Battery storage</footer>', false, 'Visible translation only in another section');
$hidden = str_replace('<p>Battery storage</p>', '<p>البطاريات</p><script>Battery storage</script><input type="hidden" value="Battery storage"><!-- Battery storage -->', $markup);
$verify($hidden, false, 'Translation only in script, metadata and a comment');
$verify(str_replace('alt="Engineering diagram"', 'alt="المخطط الهندسي" data-description="Engineering diagram"', $markup), false, 'Alt translation only in hidden metadata');
echo "Passed $checks visible native section verification checks.\n";
