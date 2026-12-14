{{-- OpenRiC Workspace - make or revise a lens (ADR 0026): where it starts, which relations it follows, and what it selects. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', $lens ? __('Revise the lens :title', ['title' => $lens->title]) : __('Make a lens'))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    @php($was = fn (string $key, array $now) => (array) (session()->hasOldInput() ? old($key, []) : $now))
    <h1>{{ $lens ? __('Revise the lens :title', ['title' => $lens->title]) : __('Make a lens') }}</h1>
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <form method="post" action="{{ $lens ? route('lenses.update', $lens) : route('lenses.store') }}">
        @csrf
        @if($lens)<input type="hidden" name="revision" value="{{ old('revision', $lens->current_revision) }}">@endif
        <label for="title">{{ __('Title') }}</label>
        <input id="title" name="title" maxlength="500" value="{{ old('title', $definition['title']) }}">
        <label for="purpose">{{ __('Purpose') }}</label>
        <select id="purpose" name="purpose">@foreach($purposes as $p)<option value="{{ $p->notation }}" @selected(old('purpose', $purpose) === $p->notation)>{{ $p->label($lang) }}</option>@endforeach</select>
        <label for="question">{{ __('The question it answers (optional)') }}</label>
        <textarea id="question" name="question" rows="3" maxlength="5000">{{ old('question', $definition['purpose']) }}</textarea>

        <fieldset id="start"><legend>{{ __('Where it starts') }}</legend>
            @forelse($seeds as $iri => $name)
                <label style="font-weight: normal; display: block"><input type="checkbox" name="seeds[]" value="{{ $iri }}" checked style="width: auto"> {{ $name }}</label>
            @empty<p>{{ __('Nothing chosen yet. Find it by name, tick it, then save.') }}</p>@endforelse
            @foreach($found as $iri => $name)
                <label style="font-weight: normal; display: block"><input type="checkbox" name="seeds[]" value="{{ $iri }}" style="width: auto"> {{ $name }}</label>
            @endforeach
            @if($query !== '' && $found === [])<p role="status">{{ __('Nothing found for ":query".', ['query' => $query]) }}</p>@endif
            <label for="find">{{ __('Find a description, person, body, activity, rule or place by name') }}</label>
            <input id="find" name="find" maxlength="200" value="{{ $query }}">
            <button type="submit" name="do" value="find" class="button-secondary">{{ __('Find') }}</button>
        </fieldset>

        <fieldset><legend>{{ __('Which relations it follows') }}</legend>
            <p class="meta">{{ __('Each reads from its subject to its object, such as "Minutes was created by the Council".') }}</p>
            @php($chosen = $was('predicates', $definition['predicates']))
            <div style="columns: 20rem; column-gap: 1.5rem">
            @foreach($predicates as $iri => $phrase)
                <div style="break-inside: avoid"><label style="font-weight: normal; margin: 0 0 0.75rem"><input type="checkbox" name="predicates[]" value="{{ $iri }}" style="width: auto" @checked(in_array($iri, $chosen, true))> {{ $phrase }}</label> @include('description._ric', ['term' => \App\Discovery\Lens\LensDefinition::prefixed($iri)])</div>
            @endforeach
            </div>
            <label for="direction">{{ __('Which way') }}</label>
            <select id="direction" name="direction">@foreach($directions as $d)<option value="{{ $d->notation }}" @selected(old('direction', $definition['direction']) === $d->notation)>{{ $d->label($lang) }}</option>@endforeach</select>
            <label for="depth">{{ __('How many steps from the start') }}</label>
            <select id="depth" name="depth">@foreach(range(0, 3) as $n)<option value="{{ $n }}" @selected((int) old('depth', $definition['depth']) === $n)>{{ $n }}</option>@endforeach</select>
        </fieldset>

        <fieldset><legend>{{ __('Which relations count') }}</legend>
            @php($chosen = $was('kinds', $definition['assertionKinds']))
            <div role="group" aria-labelledby="kinds-name"><p id="kinds-name">{{ __('How they came to be asserted') }} @include('description._ric', ['term' => 'openricx:assertionStatus'])</p>
            @foreach($kinds as $k)<label style="font-weight: normal; display: block"><input type="checkbox" name="kinds[]" value="{{ $k->notation }}" style="width: auto" @checked(in_array($k->notation, $chosen, true))> {{ $k->label($lang) }}</label>@endforeach</div>
            @php($chosen = $was('statuses', $definition['reviewStatuses']))
            <div role="group" aria-labelledby="statuses-name"><p id="statuses-name">{{ __('Where they stand in review') }}</p>
            @foreach($statuses as $k)<label style="font-weight: normal; display: block"><input type="checkbox" name="statuses[]" value="{{ $k->notation }}" style="width: auto" @checked(in_array($k->notation, $chosen, true))> {{ $k->label($lang) }}</label>@endforeach</div>
            <p class="meta">{{ __('A relation not yet reviewed, or rejected, shows only to who may change one of the entities it joins.') }}</p>
        </fieldset>

        <fieldset><legend>{{ __('What it selects') }}</legend>
            <p class="meta">{{ __('Tick none to select everything it reaches. What lies on the way to a selected entity is kept as context, and marked so.') }}</p>
            @php($chosen = $was('types', $definition['entityTypes']))
            <div style="columns: 16rem; column-gap: 1.5rem">
            @foreach(\App\Discovery\Lens\LensDefinition::ENTITY_TYPES as $term => $name)
                @php($iri = \App\Discovery\Lens\LensDefinition::iri($term))
                <div style="break-inside: avoid"><label style="font-weight: normal; margin: 0 0 0.75rem"><input type="checkbox" name="types[]" value="{{ $iri }}" style="width: auto" @checked(in_array($iri, $chosen, true))> {{ __($name) }}</label> @include('description._ric', ['term' => $term])</div>
            @endforeach
            </div>
            <label for="nodes">{{ __('At most how many entities (optional)') }}</label>
            <input id="nodes" name="nodes" type="number" min="1" max="{{ $ceiling['nodes'] }}" aria-describedby="nodes-help" value="{{ old('nodes', $definition['limits']['nodes'] ?? '') }}">
            <small id="nodes-help">{{ __('Empty: :count, the most your institution allows. A lens that reaches its limit says that its result is partial.', ['count' => $ceiling['nodes']]) }}</small>
        </fieldset>

        <p><button type="submit" name="do" value="run">{{ __('Save and run') }}</button>
            <button type="submit" name="do" value="save" class="button-secondary">{{ __('Save') }}</button>
            <a href="{{ $lens ? route('lenses.show', $lens) : route('lenses.index') }}">{{ __('Cancel') }}</a></p>
    </form>
@endsection
