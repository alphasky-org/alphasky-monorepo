<!DOCTYPE html>
<html {!! Theme::htmlAttributes() !!}>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
{!! Theme::header() !!}
<style>body{margin:0}.website-design-canvas{width:100%;max-width:none;margin:0}.website-design-canvas>.ck-content{width:100%;max-width:none}a:focus-visible,button:focus-visible{outline:2px solid currentColor;outline-offset:4px}</style>
<style>
.website-design-languages{display:flex;justify-content:flex-end;flex-wrap:wrap;gap:.5rem;padding:.25rem clamp(.75rem,3vw,2rem);background:var(--bs-body-bg,Canvas);color:var(--bs-body-color,CanvasText)}
.website-design-languages a{display:inline-flex;align-items:center;min-height:44px;padding-inline:.875rem;color:inherit;text-decoration:underline;text-underline-offset:.2em}
</style>
</head>
<body {!! Theme::bodyAttributes() !!}>
{!! apply_filters(THEME_FRONT_BODY, null) !!}
@if (is_plugin_active('language'))
    @php($canvasLocales = \Alphasky\Language\Facades\Language::getSupportedLocales())
    @if (count($canvasLocales) > 1)
        <nav class="website-design-languages" aria-label="{{ trans('plugins/language::language.name') }}">
            @foreach ($canvasLocales as $locale => $language)
                @continue($locale === \Alphasky\Language\Facades\Language::getCurrentLocale())
                @php($languageUrl = \Alphasky\Language\Facades\Language::getSwitcherUrl($locale, $language['lang_code']))
                @continue(! $languageUrl)
                <a href="{{ $languageUrl }}"
                   lang="{{ str_replace('_', '-', $locale) }}" hreflang="{{ str_replace('_', '-', $locale) }}"
                   dir="auto">{{ $language['lang_name'] }}</a>
            @endforeach
        </nav>
    @endif
@endif
<main class="website-design-canvas">{!! Theme::content() !!}</main>
{!! Theme::footer() !!}
</body>
</html>
