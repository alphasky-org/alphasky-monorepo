<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>AlphaSky Studio</title>
<style>body{margin:0;font:15px system-ui;background:#162641;color:white}header{padding:14px}iframe{display:block;width:100%;height:calc(100dvh - 54px);background:white;border:0}</style></head>
<body><header>AlphaSky Studio · {{ __('Preview') }} <span role="alert"></span></header>
<iframe title="Preview" sandbox="allow-same-origin" referrerpolicy="no-referrer"></iframe>
<script>
;(()=>{
{!! file_get_contents($studioDir = dirname(view()->getFinder()->find('packages/theme::studio.review')).'/runtime.js') !!}
{!! file_get_contents(dirname($studioDir).'/frame.js') !!}
studioSource({{ \Illuminate\Support\Js::from($page) }}).then(s=>studioFrame(document.querySelector('iframe'),s,{{ \Illuminate\Support\Js::from($document) }}))
.then(frame=>{if(frame.missing.length) throw Error()})
.catch(()=>document.querySelector('[role=alert]').textContent=' · Preview unavailable / المعاينة غير متاحة')
})()
</script></body></html>
