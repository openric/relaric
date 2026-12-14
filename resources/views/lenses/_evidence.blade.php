{{-- OpenRiC Workspace - what a relation in a lens's result rests on (ADR 0026): how it was asserted, where it stands in review, its source and evidence, and for one a model asserted, the marks of the Inferred-Provenance profile. Needs $basis (LensView::basis), $assertion, $kindLabels, $statusLabels, $execution. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{ $kindLabels[$assertion['kind']] ?? $assertion['kind'] }}, {{ mb_strtolower($statusLabels[$assertion['status']] ?? $assertion['status']) }}
@if($relation = $basis['relation'])
    @if($basis['inferred']->isNotEmpty())
        <ul>
        @foreach($basis['inferred'] as $a)
            {{-- What the model said, as it said it: a missing confidence or receipt stays missing. --}}
            <li>{{ __('Asserted by a model: :name', ['name' => $a->origin_label ?: __('not named')]) }} @include('description._ric', ['term' => 'openricx:assertionStatus'])
                @if($a->confidence !== null)<br>{{ __('Confidence') }} {{ number_format($a->confidence, 2) }} @include('description._ric', ['term' => 'openricx:confidence'])@endif
                @if($a->inference_id)<br>{{ __('Receipt') }} <code>{{ $a->inference_id }}</code> @include('description._ric', ['term' => 'openricx:inferenceReceipt'])@endif
                @if($a->reviewed_by_id && $a->status?->notation === 'accepted')<br>{{ __('Accepted by a person') }} @include('description._ric', ['term' => 'openricx:humanConfirmed'])@endif</li>
        @endforeach
        </ul>
    @endif
    @if($relation->certainty)<br>{{ __('Certainty') }}: {{ mb_strtolower($relation->certainty->label($lang)) }}@endif
    @php([$since, $until] = [$relation->datedAs('beginning')?->display(), $relation->datedAs('end')?->display()])
    @if($since || $until)<br>{{ __(':from to :to', ['from' => $since ?? '?', 'to' => $until ?? '?']) }}@endif
    @if($relation->description)<br><span lang="{{ $relation->language }}">{{ $relation->description }}</span>@endif
    @if($relation->source_of_information)<br>{{ __('Source') }}: <span lang="{{ $relation->language }}">{{ $relation->source_of_information }}</span> @include('description._ric', ['term' => 'rico:relationSource'])@endif
    {{-- Who said so, and why, is for staff, as on the entity's own page. --}}
    @unless($execution->is_public)@foreach($relation->currentAssertions()->filter(fn ($a) => $a->basis) as $a)<br>{{ $a->asserter() }}, {{ __('on the basis:') }} <span lang="{{ $a->basis_language }}">{{ $a->basis }}</span>@endforeach @endunless
    @foreach($basis['evidence'] as $record)<br>{{ __('Evidence') }}: <a href="{{ $execution->is_public ? route('discover.record', $record) : route('records.show', $record) }}">{{ \App\Relations\EntityKinds::label($record, $lang) }}</a>@endforeach
@else
    <br><span class="meta">{{ __('From the description of the unit itself.') }}</span>
@endif
