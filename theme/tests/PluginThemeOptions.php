<?php
// Run from a disposable CMS with the current monorepo. Write browser fixtures to a private directory.
use Alphasky\Theme\ThemeOption\Fields\MediaImageField;
use Alphasky\Theme\ThemeOption\Fields\TextField;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
(require 'bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e) { fwrite(STDERR, $e->getMessage().PHP_EOL); exit(1); });
if (!app()->environment('testing') || !str_starts_with(DB::getDatabaseName(), 'as_package_lab_')) {
    throw new RuntimeException('Use a disposable site');
}
function checkTheme(bool $ok, string $step): void {
    if (!$ok) throw new RuntimeException($step);
    echo "OK $step\n";
}
$editor = theme_option();
DB::beginTransaction();
try {
    $img = MediaImageField::make()->name('sample_media')->label('Image')->showWhen('sample_toggle','yes')->toArray();
    checkTheme($img['show_when']===['sample_toggle'=>'yes'], 'Media condition');
    $field = ['id'=>'sample_select','type'=>'customSelect','attributes'=>['name'=>'sample_select','value'=>'1','list'=>[1=>'Visible',0=>'Hidden']]];
    checkTheme(str_contains($editor->renderField($field),'Visible'),'Options after a value');
    $field['attributes'] = ['name'=>'sample_select','choices'=>[1=>'Visible',0=>'Hidden'],'value'=>0];
    checkTheme(str_contains($editor->renderField($field),'Hidden'),'Options before a value');
    $phone = ['id'=>'sample_phone','type'=>'text','attributes'=>['name'=>'sample_phone','options'=>['dir'=>'ltr'],'value'=>'123']];
    checkTheme(str_contains($editor->renderField($phone),'value="123"'),'Attributes before a text value');
    $template = file_get_contents(dirname(__DIR__).'/resources/views/options.blade.php');
    $start = strpos($template, '<x-core::form-group', strpos($template, 'constructFields('));
    $close = '</x-core::form-group>';
    $snippet = substr($template, $start, strpos($template, $close, $start)+strlen($close)-$start);
    $snippet = str_replace(['@endif'."\n".'                                    </x-core::form-group>'], ['</x-core::form-group>'], $snippet);
    $toggle = ['id'=>'sample_toggle','type'=>'onOff','toggle_values'=>['yes','no'],'attributes'=>['name'=>'sample_toggle','value'=>'yes']];
    foreach (['ar','en'] as $lang) {
        app()->setLocale($lang);
        $rtl = $lang === 'ar';
        $toggle['label'] = $rtl ? 'عرض شريط الموافقة' : 'Show consent banner';
        $label = $rtl ? 'عنوان الشريط' : 'Banner title';
        $title = TextField::make()->name('sample_title')->label($label)->showWhen('sample_toggle','yes')->toArray();
        $editor->setField($toggle)->setField($title);
        $editor->setOption('sample_toggle','0')->setOption('sample_title',$label)->saveOptions();
        checkTheme($editor->getOption('sample_toggle') === 'no' && $editor->getOption('sample_title') === $label,"$lang saved title and unchecked value");
        $editor->setOption('sample_toggle','yes')->saveOptions();
        checkTheme($editor->getOption('sample_toggle') === 'yes',"$lang saved checked value");
        $html = '<!doctype html><html dir="'.($rtl?'rtl':'ltr').'" lang="'.$lang.'"><meta charset="utf-8"><style>:root { --primary-color: #206bc4 }</style><body><div class="theme-option p-3"><form>';
        foreach ([$toggle,$title] as $field) {
            $html .= Blade::render($snippet, ['field'=>$field, 'isShared'=>false, 'isDisabled'=>false, 'errors'=>new Illuminate\Support\ViewErrorBag()]);
        }
        checkTheme(str_contains($html, 'data-option-when=') && str_contains($html, 'value="yes"'), "$lang rendered controls");
        file_put_contents($argv[1]."/options-$lang.html", $html.'</form></div></body></html>');
    }
} finally {
    DB::rollBack();
}
