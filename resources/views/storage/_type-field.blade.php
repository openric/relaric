{{-- RelaRiC - the container type field. Needs $types and $current (a concept id or null). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
<label for="type">{{ __('Container type') }}</label> @include('description._ric', ['term' => 'openricx:hasContainerType'])
<select id="type" name="type" style="font: inherit; padding: .5rem" aria-describedby="type-help">
    <option value="">{{ __('Not set') }}</option>
    @foreach($types->groupBy(fn ($t) => $t->vocabulary->title) as $vocabulary => $inIt)
        <optgroup label="{{ $vocabulary }}">
            @foreach($inIt as $t)<option value="{{ $t->id }}" @selected(old('type', $current) === $t->id)>{{ $t->anyLabel(\App\Support\Vocab::languages()) }}</option>@endforeach
        </optgroup>
    @endforeach
</select>
<small id="type-help">@if(auth()->user()->may('manage-institution', 'institution') && ($typeList = \App\Models\Vocabulary::where('iri', \App\Models\Container::TYPES)->value('id'))){{ __('Add, rename or hide container types in the') }} <a href="{{ route('dropdowns.edit', $typeList) }}">{{ __('Dropdown manager') }}</a>.@else{{ __('An administrator adds container types in the Dropdown manager.') }}@endif</small>
