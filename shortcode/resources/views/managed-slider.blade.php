@php
    $frontend = substr($module, 0, -6).'frontend';
    $color = static fn ($value, $default) => preg_match('/^#[a-f0-9]{6}$/i', (string)$value) ? $value : $default;
    $primary = $color($shortcode->hero_primary, $color(theme_option('primary_color'), '#2354c9'));
    $accent = $color($shortcode->hero_accent, $color(theme_option('secondary_color'), '#8051d8'));
@endphp
<link rel="stylesheet" href="{{ asset('vendor/core/plugins/'.$frontend.'/css/homepage.css') }}">
<div class="design-home" data-design-home data-design-section="slider" data-managed-slider="{{ $module }}" data-layout="{{ $shortcode->layout }}" style="--design-hero-primary:{{$primary}};--design-hero-accent:{{$accent}}">
    <section class="design-hero" data-height="{{ $shortcode->hero_height ?: 'auto' }}">
        <div class="design-wrap">
            <h1>{{ $shortcode->headline }}</h1>
            <div class="design-slides" aria-label="{{ $shortcode->headline }}" tabindex="0">
                @foreach ($slides as $slide)
                    <article class="design-slide" id="design-slide-{{ $slide->id }}">
                        @if ($slide->image)
                            <img src="{{ \Alphasky\Media\Facades\RvMedia::getImageUrl($slide->image) }}" alt="" loading="{{ $loop->first ? 'eager' : 'lazy' }}">
                        @endif
                        <h2>{{ $slide->localized_title ?: $slide->title }}</h2>
                        <p>{{ $slide->localized_description ?: $slide->description }}</p>
                        @if ($slide->button_text && preg_match('~^(?:https?://|/(?!/)|#)~i', (string)$slide->button_url))
                            <a href="{{ $slide->button_url }}">{{ $slide->localized_button_text ?: $slide->button_text }}</a>
                        @endif
                    </article>
                @endforeach
            </div>
            @foreach ($slides as $slide)
                <a class="design-slide-link" href="#design-slide-{{ $slide->id }}" aria-label="{{ $slide->localized_title ?: $slide->title }}">{{ $loop->iteration }}</a>
            @endforeach
        </div>
    </section>
</div>
