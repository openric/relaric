{{-- OpenRiC Workspace - what a lens follows, in words (ADR 0026). Needs what LensController::described gives. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@if($definition['purpose'] !== '')<p style="white-space: pre-line">{{ $definition['purpose'] }}</p>@endif
<dl>
    <dt>{{ __('Purpose') }}</dt><dd>{{ $lens->purpose->label(\App\Support\Vocab::languages()) }}</dd>
    <dt>{{ __('Starts from') }}</dt><dd>{{ implode('; ', $seeds) ?: __('Nothing you may read') }}</dd>
    <dt>{{ __('Follows') }}</dt><dd>@foreach($follows as $term => $phrase){{ $phrase }} @include('description._ric', ['term' => $term])@if(! $loop->last); @endif @endforeach</dd>
    <dt>{{ __('Which way') }}</dt><dd>{{ $direction }}; {{ trans_choice('{0} no further than the start|{1} one step from the start|[2,*] up to :count steps from the start', $definition['depth']) }}</dd>
    <dt>{{ __('Counts') }}</dt><dd>{{ implode(', ', $kinds) }}; {{ implode(', ', $statuses) }}</dd>
    <dt>{{ __('Selects') }}</dt><dd>{{ implode(', ', $types) ?: __('everything it reaches') }}</dd>
    @if($when)<dt>{{ __('When') }}</dt><dd>{{ $when['role'] }}: {{ $when['from'] && $when['to'] ? __('from :from to :to', ['from' => $when['from'], 'to' => $when['to']]) : ($when['from'] ? __('from :from on', ['from' => $when['from']]) : __('up to :to', ['to' => $when['to']])) }}; {{ $when['mode'] }}. {{ __('Where the date is not known') }}: {{ $when['unknown'] }}</dd>@endif
    @if($where)<dt>{{ __('Where') }}</dt><dd>{{ implode('; ', $where['places']) ?: __('Nothing you may read') }}@if($where['within']), {{ __('and the places in it') }}@endif; {{ implode(', ', $where['roles']) }}. {{ __('Where the place is not known') }}: {{ $where['unknown'] }}</dd>@endif
</dl>
