@php
    $initials = collect(preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY))
        ->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
@endphp
<span class="avatar avatar-sm rounded-circle bg-primary-lt flex-shrink-0 {{ $class ?? '' }}" aria-hidden="true">{{ $initials ?: '?' }}</span>
