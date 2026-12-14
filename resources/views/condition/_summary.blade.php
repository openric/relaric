{{-- OpenRiC Workspace - the last condition report on a unit of description, on its staff page (ADR 0030). Needs $record. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
<section id="condition">
    <h2>{{ __('Condition') }} @include('description._ric', ['term' => 'rico:isOrWasAffectedBy'])</h2>
    @php($conditions = app(\App\Description\ConditionReports::class)->of($record))
    @if($last = $conditions->first())
        <p><a href="{{ route('records.condition.show', [$record, $last->id]) }}">{{ $last->grade->label(\App\Support\Vocab::languages()) }}</a>, {{ __('examined on :date by :who', ['date' => $last->examined_on->format('Y-m-d'), 'who' => $last->examiner]) }}@if($last->instantiation) ({{ \App\Relations\EntityKinds::label($last->instantiation) }})@endif.
            @if($last->next_check_on){{ __('Next check due') }}: {{ $last->next_check_on->format('Y-m-d') }}.@endif</p>
    @else<p>{{ __('No condition report yet.') }}</p>@endif
    <p><a href="{{ route('records.condition', $record) }}">{{ $conditions->isEmpty() ? __('Make a condition report') : __('All condition reports (:count)', ['count' => $conditions->count()]) }}</a></p>
</section>
