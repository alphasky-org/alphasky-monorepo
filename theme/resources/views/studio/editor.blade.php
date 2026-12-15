@extends(BaseHelper::getAdminMasterLayoutTemplate())
@section('content')
@php
    $rtl=str_starts_with(app()->getLocale(),'ar');
    $l=static fn($ar,$en)=>$rtl?$ar:$en;
    $dir=dirname(view()->getFinder()->find('packages/theme::studio.editor'));
@endphp
<style>{!! file_get_contents($dir.'/editor.css') !!}</style>
<div id="design-studio" dir="{{ $rtl?'rtl':'ltr' }}" data-url="{{ route('theme.studio.edit') }}" data-token="{{ csrf_token() }}">
    <div class="ds-bar">
        <label class="ds-path">{{ $l('مسار الصفحة واللغة','Page and language path') }}
            <input type="text" data-id="page" value="/" dir="ltr" class="form-control" maxlength="400">
        </label>
        <button type="button" data-id="open" class="btn">{{ $l('فتح','Open') }}</button>
        <label>{{ $l('الشاشة','Device') }}
            <select data-id="device" class="form-select">
                <option value="390">{{ $l('هاتف','Phone') }} · 390</option>
                <option value="768">{{ $l('تابلت','Tablet') }} · 768</option>
                <option value="1366">{{ $l('كمبيوتر','Desktop') }} · 1366</option>
            </select>
        </label>
        <button type="button" data-id="compare" aria-pressed="false" class="btn">{{ $l('مقارنة','Compare') }}</button>
        <button type="button" data-id="share" class="btn">{{ $l('مشاركة لـ ٣٠ دقيقة','Share for 30 min') }}</button>
        <button type="button" data-id="publish" class="btn btn-primary">{{ $l('اعتماد ونشر','Approve and publish') }}</button>
    </div>
    <div class="ds-status" role="status" data-id="message"></div>
    <input aria-label="{{ $l('رابط المعاينة','Preview URL') }}" dir="ltr" data-id="link" hidden readonly class="form-control">
    <div class="ds-grid">
        <div class="ds-panels">
            @foreach(['current'=>$l('المنشور','Live'), 'draft'=>$l('المسودة','Draft')] as $id=>$caption)
                <div class="ds-panel" @if($id==='current') hidden @endif>
                    <div class="ds-caption">{{ $caption }} <span data-id="{{ $id }}Number"></span></div>
                    <div class="ds-stage"><iframe title="{{ $caption }}" data-id="{{ $id }}" sandbox="allow-same-origin" referrerpolicy="no-referrer"></iframe></div>
                </div>
            @endforeach
        </div>
        <aside>
            <strong data-id="selection">{{ $l('اختر عنصرًا من المعاينة','Select an element in the preview') }}</strong>
            <fieldset data-id="controls" disabled>
                <label>{{ $l('النص','Text') }}<textarea data-id="copy" rows="2" class="form-control" maxlength="2000"></textarea></label>
                <div class="ds-fields">
                    <label>{{ $l('الخط','Text') }}<input type="color" data-id="color"></label>
                    <label>{{ $l('الخلفية','Fill') }}<input type="color" data-id="backgroundColor"></label>
                    <label>{{ $l('الحجم','Size') }}<input type="number" class="form-control" data-id="fontSize" min="10" max="96"></label>
                </div>
                <label>{{ $l('تعديل بالكتابة أو الصوت','Type or dictate an edit') }}
                    <textarea data-id="command" class="form-control" rows="2" placeholder="{{ $l('كبّر الخط وخليه أزرق','Make the text bigger and blue') }}"></textarea></label>
                <div class="ds-actions">
                    <button type="button" data-id="voice" class="btn">{{ $l('تحدّث','Speak') }}</button>
                    <button type="button" data-id="apply" class="btn btn-primary">{{ $l('تطبيق','Apply') }}</button>
                </div>
                <button type="button" class="btn btn-link" data-id="reset">{{ $l('إعادة ضبط العنصر','Reset element') }}</button>
            </fieldset>
            <details open><summary>{{ $l('ترتيب الأقسام','Section order') }}</summary><div data-id="order"></div></details>
            <details><summary>{{ $l('اقتراحات التصميم','Design options') }}</summary>
                <label>{{ $l('صورة مرجعية','Reference image') }}<input data-id="image" type="file" accept="image/png,image/jpeg,image/webp" class="form-control"></label>
                <label>{{ $l('رابط مرجعي','Reference URL') }}<input data-id="reference" type="url" class="form-control" placeholder="https://" dir="ltr"></label>
                <button type="button" data-id="inspect" class="btn">{{ $l('تحليل الرابط','Analyze link') }}</button>
                <small>{{ $l('جرّب الألوان والمسافات على محتواك الحالي. تُحلّل الصورة على جهازك.','Try colors and spacing on existing content. Image analysis stays on your device.') }}</small>
                <div data-id="choices"></div>
            </details>
            <details><summary>{{ $l('سجل الإصدارات','Version history') }}</summary><div data-id="history"></div></details>
            <button type="button" data-id="discard" class="btn btn-outline-danger">{{ $l('تجاهل المسودة','Discard draft') }}</button>
        </aside>
    </div>
    <div data-id="checks" class="ds-status" role="status"></div>
</div>
<script>
;(()=>{
{!! file_get_contents($dir.'/runtime.js') !!}
{!! file_get_contents($dir.'/frame.js') !!}
{!! file_get_contents($dir.'/editor.js') !!}
})()
</script>
@stop
