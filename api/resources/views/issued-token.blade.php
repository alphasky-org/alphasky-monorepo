@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    <x-core::card>
        <x-core::card.header><x-core::card.title>{{ trans('packages/api::sanctum-token.name') }}</x-core::card.title></x-core::card.header>
        <x-core::card.body>
            @if ($token)
                <x-core::form.text-input name="token" :value="$token" readonly autocomplete="off" />
            @else
                <form method="post" action="{{ route('api.sanctum-token.claim', ['claim' => $claim]) }}">
                    @csrf
                    <x-core::button type="submit" color="primary">{{ trans('packages/api::sanctum-token.reveal_once') }}</x-core::button>
                </form>
            @endif
        </x-core::card.body>
    </x-core::card>
@endsection
