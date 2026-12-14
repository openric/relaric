{{-- OpenRiC Workspace - the fields of a condition report (ADR 0030). Needs $record, $editing (a report or null), $contexts, $grades, $priorities, $carriers, $today. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($lang = \App\Support\Vocab::languages())
@csrf
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: 0 1rem">
    <div><label for="cr-date">{{ __('Date examined') }}</label> @include('description._ric', ['term' => 'rico:hasOrHadDate'])
        <input id="cr-date" name="examined_on" type="date" required max="{{ $today }}" value="{{ old('examined_on', $editing?->examined_on->format('Y-m-d') ?? $today) }}"></div>
    <div><label for="cr-examiner">{{ __('Examined by') }}</label> @include('description._ric', ['term' => 'rico:isOrWasPerformedBy'])
        <input id="cr-examiner" name="examiner" required maxlength="500" value="{{ old('examiner', $editing?->examiner ?? auth()->user()->name) }}"></div>
    <div><label for="cr-context">{{ __('Why it was examined') }}</label> @include('description._ric', ['term' => null])
            <select id="cr-context" name="context">@foreach($contexts as $c)<option value="{{ $c->notation }}" @selected(old('context', $editing?->context->notation ?? 'routine') === $c->notation)>{{ $c->label($lang) }}</option>@endforeach</select></div>
    <div><label for="cr-carrier">{{ __('What was examined') }}</label> @include('description._ric', ['term' => 'rico:affectsOrAffected'])
        <select id="cr-carrier" name="instantiation"><option value="">{{ __('The unit as a whole') }}</option>@foreach($carriers as $c)<option value="{{ $c->id }}" @selected(old('instantiation', $editing?->instantiation_id) === $c->id)>{{ \App\Relations\EntityKinds::label($c) }}</option>@endforeach</select></div>
    <div><label for="cr-grade">{{ __('Overall condition') }}</label> @include('description._ric', ['term' => null])
        <select id="cr-grade" name="grade" required><option value="">{{ __('Choose') }}</option>@foreach($grades as $c)<option value="{{ $c->notation }}" @selected(old('grade', $editing?->grade->notation) === $c->notation)>{{ $c->label($lang) }}</option>@endforeach</select></div>
    <div><label for="cr-priority">{{ __('Treatment priority') }}</label> @include('description._ric', ['term' => null])
            <select id="cr-priority" name="priority">@foreach($priorities as $c)<option value="{{ $c->notation }}" @selected(old('priority', $editing?->priority->notation ?? 'normal') === $c->notation)>{{ $c->label($lang) }}</option>@endforeach</select></div>
    <div><label for="cr-next">{{ __('Next check due') }}</label> @include('description._ric', ['term' => null])
        <input id="cr-next" name="next_check_on" type="date" value="{{ old('next_check_on', $editing?->next_check_on?->format('Y-m-d')) }}"></div>
</div>
@foreach(['summary' => __('What was found'), 'recommendations' => __('Treatment recommended'), 'environment_notes' => __('Advice on temperature, humidity and light'), 'handling_notes' => __('Advice on handling'), 'display_notes' => __('Advice on display'), 'storage_notes' => __('Advice on storage')] as $field => $label)
    <label for="cr-{{ $field }}">{{ $label }}</label> @include('description._ric', ['term' => $field === 'summary' ? 'rico:generalDescription' : null])
    <textarea id="cr-{{ $field }}" name="{{ $field }}" rows="{{ $loop->index < 2 ? 3 : 2 }}" style="width: 100%; font: inherit">{{ old($field, $editing?->{$field}) }}</textarea>
@endforeach
