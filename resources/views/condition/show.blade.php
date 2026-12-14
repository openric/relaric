{{-- OpenRiC Workspace - one condition report: what was found, the damage, photographs and advice (openric/workspace#20, ADR 0030). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Condition report').' '.$report->examined_on->format('Y-m-d').': '.\App\Relations\EntityKinds::label($record))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    <p><a href="{{ route('records.condition', $record) }}">{{ __('All condition reports on this unit') }}</a></p>
    <h1>{{ __('Condition report') }} {{ $report->examined_on->format('Y-m-d') }}</h1>
    <p><a href="{{ route('records.show', $record) }}">{{ \App\Relations\EntityKinds::label($record) }}</a></p>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <dl>
        @foreach([__('What was examined') => $report->instantiation ? \App\Relations\EntityKinds::label($report->instantiation) : __('The unit as a whole'), __('Overall condition') => $report->grade->label($lang),
            __('Examined by') => $report->examiner, __('Why it was examined') => $report->context->label($lang), __('Treatment priority') => $report->priority->label($lang),
            __('Next check due') => $report->next_check_on?->format('Y-m-d'), __('What was found') => $report->summary, __('Treatment recommended') => $report->recommendations,
            __('Advice on temperature, humidity and light') => $report->environment_notes, __('Advice on handling') => $report->handling_notes, __('Advice on display') => $report->display_notes, __('Advice on storage') => $report->storage_notes,
            __('Entered by') => $report->enteredBy?->name, __('Persistent identifier') => $report->iri] as $label => $value)
            @if($value !== null && $value !== '')<dt>{{ $label }}</dt><dd style="white-space: pre-line; overflow-wrap: anywhere">{{ $value }}</dd>@endif
        @endforeach
    </dl>

    <section id="damage">
        <h2>{{ __('Damage found') }}</h2>
        @forelse($report->damages as $d)
            <div style="border-bottom: 1px solid var(--line); padding: 0 0 .6rem">
                <p><strong>{{ $d->type->label($lang) }}</strong> ({{ $d->severity->label($lang) }})@if($d->location), {{ $d->location }}@endif @if($d->dimensions), {{ $d->dimensions }}@endif
                    @if($d->description)<br><span style="white-space: pre-line">{{ $d->description }}</span>@endif
                    @if($d->treatment_required)<br>{{ __('Needs treatment') }}@if($d->treatment_notes): {{ $d->treatment_notes }}@endif @elseif($d->treatment_notes)<br>{{ $d->treatment_notes }}@endif</p>
                <form method="post" action="{{ route('records.condition.damage.destroy', [$record, $report->id, $d->id]) }}">@csrf<button type="submit" aria-label="{{ __('Remove') }}: {{ $d->type->label($lang) }} {{ $d->location }}">{{ __('Remove') }}</button></form>
            </div>
        @empty<p>{{ __('No damage recorded.') }}</p>@endforelse
        <details @if($errors->hasAny(['type', 'severity', 'location'])) open @endif><summary>{{ __('Add damage') }}</summary>
            <form method="post" action="{{ route('records.condition.damage.store', [$record, $report->id]) }}">@csrf
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: 0 1rem">
                    <div><label for="cd-type">{{ __('Kind of damage') }}</label> @include('description._ric', ['term' => null])<select id="cd-type" name="type">@foreach($damageTypes as $c)<option value="{{ $c->notation }}">{{ $c->label($lang) }}</option>@endforeach</select></div>
                    <div><label for="cd-severity">{{ __('How bad') }}</label> @include('description._ric', ['term' => null])<select id="cd-severity" name="severity">@foreach($severities as $c)<option value="{{ $c->notation }}">{{ $c->label($lang) }}</option>@endforeach</select></div>
                    <div><label for="cd-location">{{ __('Where on it, such as folio 12, lower edge') }}</label> @include('description._ric', ['term' => null])<input id="cd-location" name="location" maxlength="500"></div>
                    <div><label for="cd-dimensions">{{ __('How large, such as 40 x 15 mm') }}</label> @include('description._ric', ['term' => null])<input id="cd-dimensions" name="dimensions" maxlength="100"></div>
                </div>
                <label for="cd-description">{{ __('Description') }}</label> @include('description._ric', ['term' => null])<textarea id="cd-description" name="description" rows="2" style="width: 100%; font: inherit"></textarea>
                <p><label><input type="checkbox" name="treatment_required" value="1"> {{ __('Needs treatment') }}</label> @include('description._ric', ['term' => null])</p>
                <label for="cd-treatment">{{ __('Treatment') }}</label> @include('description._ric', ['term' => null])<textarea id="cd-treatment" name="treatment_notes" rows="2" style="width: 100%; font: inherit"></textarea>
                <button type="submit">{{ __('Add the damage') }}</button></form>
        </details>
    </section>

    <section id="photographs">
        <h2>{{ __('Photographs') }}</h2>
        @forelse($report->photos as $p)
            <figure style="margin: 0 0 1rem">
                @if($p->mime_type !== 'image/tiff')<img src="{{ route('records.condition.photographs.show', [$record, $report->id, $p->id]) }}" alt="{{ $p->caption }}" loading="lazy" style="max-width: 100%; max-height: 24rem; height: auto">@endif
                <figcaption>{{ $p->type->label($lang) }}: {{ $p->caption }} <a href="{{ route('records.condition.photographs.show', [$record, $report->id, $p->id, 'download' => 1]) }}">{{ __('Download') }} {{ $p->original_name }}</a></figcaption>
                <form method="post" action="{{ route('records.condition.photographs.destroy', [$record, $report->id, $p->id]) }}">@csrf<button type="submit" aria-label="{{ __('Remove') }}: {{ $p->caption }}">{{ __('Remove') }}</button></form>
            </figure>
        @empty<p>{{ __('No photographs yet.') }}</p>@endforelse
        <details><summary>{{ __('Add a photograph') }}</summary>
            <form method="post" action="{{ route('records.condition.photographs.store', [$record, $report->id]) }}" enctype="multipart/form-data">@csrf
                <label for="cp-file">{{ __('Photograph (JPEG, PNG, WebP or TIFF)') }}</label> @include('description._ric', ['term' => null])<input id="cp-file" name="photo" type="file" required accept="image/jpeg,image/png,image/webp,image/tiff">
                <label for="cp-type">{{ __('What kind of view') }}</label> @include('description._ric', ['term' => null])<select id="cp-type" name="type">@foreach($photoTypes as $c)<option value="{{ $c->notation }}">{{ $c->label($lang) }}</option>@endforeach</select>
                <label for="cp-caption">{{ __('What it shows, also read out in place of the picture') }}</label> @include('description._ric', ['term' => null])<input id="cp-caption" name="caption" required maxlength="500">
                <button type="submit">{{ __('Add the photograph') }}</button></form>
        </details>
    </section>

    <section>
        <h2>{{ __('Correct or remove this report') }}</h2>
        <p>{{ __('Correct a mistake here. When it was examined again, make another report, so that the earlier one is kept.') }}</p>
        <details><summary>{{ __('Correct the report') }}</summary>
            <form method="post" action="{{ route('records.condition.update', [$record, $report->id]) }}">@include('condition._form')<button type="submit">{{ __('Save') }}</button></form></details>
        <details><summary>{{ __('Remove the report') }}</summary>
            <form method="post" action="{{ route('records.condition.destroy', [$record, $report->id]) }}">@csrf<p>{{ __('Only for a report made by mistake. The audit log keeps that it was there.') }}</p><button type="submit">{{ __('Remove the report') }}</button></form></details>
    </section>
@endsection
