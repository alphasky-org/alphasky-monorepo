@php
    $id = 'hero-'.\Illuminate\Support\Str::uuid();
    $media = \Alphasky\Media\Facades\RvMedia::class;
@endphp
@once
    @include('packages/shortcode::sliders.wowy-hero-style')
@endonce
<section class="as-photo-hero" data-managed-slider="{{ $module }}" data-slider-template="wowy-hero" data-design-section="slider" aria-labelledby="{{ $id }}-heading">
    <header class="as-photo-hero__intro">
        <span aria-hidden="true"></span><h1 id="{{ $id }}-heading">{{ $shortcode->headline }}</h1>
    </header>
    <div class="as-photo-hero__track" id="{{ $id }}-track" tabindex="0">
        @foreach ($slides as $slide)
            @php
                $photo = $slide->image ?: ($fallbacks[$loop->index]['image'] ?? null);
                $title = $slide->localized_title ?: $slide->title;
            @endphp
            <article class="as-photo-hero__slide" id="{{ $id }}-{{ $loop->iteration }}">
                @if ($photo)
                    <div class="as-photo-hero__photo"><img src="{{ $media::getImageUrl($photo) }}" alt="" loading="{{ $loop->first ? 'eager' : 'lazy' }}" decoding="async" @if($loop->first) fetchpriority="high" @endif></div>
                @endif
                <div class="as-photo-hero__copy">
                    <span class="as-photo-hero__count" dir="ltr" aria-hidden="true">{{ sprintf('%02d / %02d', $loop->iteration, $loop->count) }}</span>
                    <h2>{{ $title }}</h2>
                    <p>{{ $slide->localized_description ?: $slide->description }}</p>
                    @if ($slide->button_text && preg_match('~^(?:https?://|/(?!/)|#)~i', (string)$slide->button_url))
                        <a class="as-photo-hero__cta" href="{{ $slide->button_url }}">{{ $slide->localized_button_text ?: $slide->button_text }}</a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
    @if ($slides->count() > 1)
        <div class="as-photo-hero__nav">
            <div class="as-photo-hero__dots">
                @foreach ($slides as $slide)
                    <a href="#{{ $id }}-{{ $loop->iteration }}" aria-label="{{ $slide->localized_title ?: $slide->title }}" @if($loop->first) aria-current="true" @endif><span></span></a>
                @endforeach
            </div>
            <div class="as-photo-hero__arrows" hidden>
                @foreach (['previous','next'] as $action)
                    <button type="button" data-step="{{ $action === 'next' ? 1 : -1 }}" aria-label="{{ trans('packages/shortcode::shortcode.slider_'.$action) }}" aria-controls="{{ $id }}-track"><span aria-hidden="true">{{ $action === 'next' ? '→' : '←' }}</span></button>
                @endforeach
            </div>
        </div>
    @endif
</section>
@once
    @include('packages/shortcode::sliders.wowy-hero-controls')
@endonce
