{{-- OpenRiC Workspace - what a lens follows, in words (ADR 0026). Needs what LensController::described gives. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@if($definition['purpose'] !== '')<p style="white-space: pre-line">{{ $definition['purpose'] }}</p>@endif
<dl>
    <dt>{{ __('Purpose') }}</dt><dd>{{ $lens->purpose->label(\App\Support\Vocab::languages()) }}</dd>
    <dt>{{ __('Starts from') }}</dt><dd>{{ implode('; ', $seeds) ?: __('Nothing you may read') }}</dd>
    <dt>{{ __('Follows') }}</dt><dd>@foreach($follows as $term => $phrase){{ $phrase }} @include('description._ric', ['term' => $term])@if(! $loop->last); @endif @endforeach</dd>
    <dt>{{ __('Which way') }}</dt><dd>{{ $direction }}; {{ trans_choice('{0} no further than the start|{1} one step from the start|[2,*] up to :count steps from the start', $definition['depth']) }}</dd>
    <dt>{{ __('Counts') }}</dt><dd>{{ implode(', ', $kinds) }}; {{ implode(', ', $statuses) }}</dd>
    <dt>{{ __('Selects') }}</dt><dd>{{ implode(', ', $types) ?: __('everything it reaches') }}</dd>
</dl>
