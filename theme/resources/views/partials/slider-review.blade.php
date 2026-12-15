@php
    $label = static fn($key) => trans('packages/theme::studio.'.$key);
    $status = session('studio_status');
    $ok = in_array($status, ['published','restored'], true);
@endphp
<section class="slider-review" aria-label="{{ $label('title') }}">
    <style>
        .slider-review{--studio-primary:var(--tblr-primary,#206bc4);font-family:system-ui,sans-serif;min-width:0;display:grid;gap:16px;grid-template-columns:minmax(0,1fr)}
        .slider-review .toolbar{display:flex;align-items:center;flex-wrap:wrap;gap:12px}
        .slider-review .btn,.slider-review select{min-height:44px}
        .slider-review select{width:auto;max-width:100%}
        .slider-review [hidden]{display:none!important}
        .slider-review .btn[data-choice],.slider-review .btn[data-public]{border:1px solid var(--tblr-border-color,#cbd5e1);color:var(--tblr-body-color,#1e293b)}
        .slider-review .btn[data-choice][aria-pressed=true],.slider-review .btn.btn-primary{background:var(--studio-primary);border-color:var(--studio-primary);color:#fff}
        .slider-review .btn:hover{filter:brightness(.92)}
        .slider-review .card-footer form{margin:0}
        @media(max-width:575px){
            .slider-review .card-footer form,.slider-review .card-footer button{width:100%}
            .slider-review [data-choice]{align-self:stretch;flex:1 1 40%;white-space:normal}
            .slider-review select{flex:1 0 60%}
        }
        .slider-review iframe{display:block;border:0;width:100%;height:clamp(380px,62vh,800px);background:white}
        .slider-review .btn:focus-visible,.slider-review select:focus-visible{outline:3px solid var(--tblr-primary,#206bc4);outline-offset:3px}
    </style>
    @if ($status)
        <div class="alert {{ $ok ? 'alert-success' : 'alert-warning' }}" role="{{ $ok ? 'status' : 'alert' }}">
            <x-core::icon :name="$ok ? 'ti ti-circle-check' : 'ti ti-alert-triangle'" />
            {{ $label($status) }}
        </div>
    @endif
    @if (!empty($unavailable))
        <div class="alert alert-warning" role="alert"><x-core::icon name="ti ti-alert-triangle" /> {{ $label('unavailable') }}</div>
    @else
        <div class="card">
            <div class="card-body">
                <h2 class="card-title">{{ $label('title') }}</h2>
                <p>{{ $label('hint') }}</p>
                <div class="toolbar">
                    <label for="studio-lang">{{ $label('language') }}</label>
                    <select class="form-select" id="studio-lang">
                        @foreach ($pages as $code=>$page)
                            <option value="{{ $code }}">{{ $page['name'] }}</option>
                        @endforeach
                    </select>
                    @foreach (array_unique([$current,$target]) as $choice)
                        <button type="button" class="btn btn-outline-primary" data-choice="{{ $choice }}" aria-pressed="{{ $choice === $target ? 'true' : 'false' }}">
                            {{ $label($choice === $current ? 'current' : 'proposal') }} · {{ $label($choice) }}
                        </button>
                    @endforeach
                </div>
            </div>
            @foreach ($frames as $code=>$templates)
                @foreach ($templates as $choice=>$html)
                    @php
                        $dir = $pages[$code]['rtl'] ? 'rtl' : 'ltr';
                        $document = '<!doctype html><html lang="'.e($code).'" dir="'.$dir.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>body{margin:0;font-family:system-ui,sans-serif}*{box-sizing:border-box}</style></head><body>'.$html.'</body></html>';
                    @endphp
                    <div data-lang="{{ $code }}" data-template="{{ $choice }}" @if($choice !== $target || !$loop->parent->first) hidden @endif>
                        <iframe title="{{ $pages[$code]['name'].' · '.$label($choice) }}" sandbox="allow-scripts" referrerpolicy="no-referrer" srcdoc="{{ $document }}"></iframe>
                    </div>
                @endforeach
            @endforeach
            <div class="card-footer toolbar">
                @if ($current !== $target)
                    <form method="post" action="{{ route('theme.studio.publish') }}">
                        @csrf
                        <input type="hidden" name="template" value="{{ $target }}">
                        <input type="hidden" name="ticket" value="{{ $ticket }}">
                        <button class="btn btn-primary" type="submit">{{ $label($undo ? 'undo' : 'publish') }} · {{ $label($target) }}</button>
                        <span class="ms-2" role="status" hidden>{{ $label('checking') }}</span>
                    </form>
                @else
                    <span role="status">{{ $label('same') }}</span>
                    <a class="btn btn-primary" href="{{ route('theme.studio.'.($target === 'classic' ? 'wowy-hero' : 'classic').'.index') }}">{{ $label('other') }}</a>
                @endif
                @foreach ($pages as $code=>$page)
                    <a class="btn btn-outline-secondary" data-public="{{ $code }}" href="{{ $page['url'] }}" rel="noopener" target="_blank" @if(!$loop->first) hidden @endif>{{ $label('visit') }}</a>
                @endforeach
                <a class="btn btn-link" href="{{ route('theme.options') }}">{{ $label('close') }}</a>
            </div>
        </div>
        <script>
        (() => {
            const root = document.currentScript.closest('.slider-review')
            const language = root.querySelector('select')
            const uiLanguage = document.documentElement.lang.split('-')[0]
            const preferred = Array.from(language.options).find(option => option.value.split(/[_-]/)[0] === uiLanguage)
            if (preferred) language.value = preferred.value
            const buttons = root.querySelectorAll('[data-choice]')
            const form = root.querySelector('form')
            const target = root.querySelector('[aria-pressed="true"]').dataset.choice
            let active = target
            function show() {
                for (const button of buttons) {
                    const selected = button.dataset.choice === active
                    button.setAttribute('aria-pressed', String(selected))
                    button.classList.toggle('active', selected)
                }
                for (const box of root.querySelectorAll('[data-template]')) {
                    box.hidden = box.dataset.lang !== language.value || box.dataset.template !== active
                }
                for (const link of root.querySelectorAll('[data-public]')) link.hidden = link.dataset.public !== language.value
                if (form) form.hidden = active !== target
            }
            language.onchange = show
            for (const button of buttons) button.onclick = () => { active = button.dataset.choice; show() }
            if (form) form.onsubmit = () => {
                form.querySelector('button').disabled = true
                form.querySelector('[role=status]').hidden = false
            }
            show()
        })()
        </script>
    @endif
</section>
