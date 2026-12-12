<?php
namespace Alphasky\Base\Supports\WebsiteDesign {
    function get_active_plugins() { return ['design_001122334455_slider']; }
}
namespace {
use Alphasky\Base\Supports\WebsiteDesign\ManagedHomepageSlider;
use Alphasky\Theme\Facades\ThemeOption;
use Illuminate\Contracts\Console\Kernel;

$host = realpath($argv[1]);
require $host.'/vendor/autoload.php';
$root = dirname(__DIR__,3);
require_once $root.'/platform/base/src/Supports/WebsiteDesign/ManagedHomepageSlider.php';
$app = require $host.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
view()->prependNamespace('packages/shortcode',$root.'/shortcode/resources/views');
ManagedHomepageSlider::registerPresentationOptions();
$fields = ThemeOption::getFields()['theme'];
if (array_keys($fields['managed_slider_template']['attributes']['list']) !== ['classic','wowy-hero'] || !$fields['managed_slider_images']['shared']) throw new LogicException('Missing shared presentation options');
$shortcode=(object)['headline'=>'Solar energy'];
$module='design_001122334455_slider';
$row=['title'=>'Source','description'=>'Text','localized_title'=>'Translated','localized_description'=>'Body','button_text'=>'','image'=>'','localized_button_text'=>'','button_url'=>''];
foreach ([1,3] as $count) {
    $slides=collect(array_map(fn () => (object)$row,range(1,$count)));
    $slides[0]->image='media/own.jpg';
    $fallbacks=array_fill(0,$count,['image'=>'media/spare.jpg']);
    $out=view('packages/shortcode::sliders.wowy-hero',compact('shortcode','module','slides','fallbacks'))->render();
    $doc=new DOMDocument();@$doc->loadHTML($out,LIBXML_NONET);$xpath=new DOMXPath($doc);
    if ($xpath->query('//section[@data-slider-template="wowy-hero"]//article')->length!==$count
        || $xpath->query('//article[1]//img[contains(@src,"own.jpg")]')->length!==1
        || $xpath->query('//article//h2[text()="Translated"]')->length!==$count
        || $xpath->query('//button[@data-step]')->length!==($count>1?2:0)) throw new LogicException('Invalid slide presentation');
}
echo "Shared template choices, photo priority, captions and navigation passed.\n";
}
