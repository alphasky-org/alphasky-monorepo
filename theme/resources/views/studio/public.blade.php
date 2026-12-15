<script type="application/json" data-studio-revision="{{ $entry['revision'] }}">{!! json_encode($entry['document'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_THROW_ON_ERROR) !!}</script>
<script>
;(()=>{
{!! file_get_contents(dirname(view()->getFinder()->find('packages/theme::studio.public')).'/runtime.js') !!}
const missing = studioMap(document).apply(JSON.parse(document.currentScript.previousElementSibling.textContent))
document.documentElement.dataset.studioStatus=missing.length?'stale':'applied'
})()
</script>
