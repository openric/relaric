{{-- RelaRiC - a new task: find what it is about, then choose its workflow and who gets it. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('New task'))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    <h1>{{ __('New task') }}</h1>
    @include('workflow._nav')
    @if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
    @unless($subject)
        <p>{{ __('A task is about something you may change. Find it first, then choose who gets the task.') }}</p>
        <form method="get" action="{{ route('workflow.tasks.create') }}">
            <label for="kind">{{ __('What is the task about?') }}</label>
            <select id="kind" name="kind">@foreach(['record' => __('Unit of description'), 'agent' => __('Authority record'), 'repository' => __('Repository'), 'accession' => __('Accession')] as $value => $label)<option value="{{ $value }}" @selected($kind === $value)>{{ $label }}</option>@endforeach</select>
            <label for="q">{{ __('Its name or identifier') }}</label><input id="q" name="q" value="{{ $q }}" maxlength="200" required>
            <button type="submit">{{ __('Find') }}</button>
        </form>
        @if($q !== '')
            <h2>{{ __('Found') }}</h2>
            @if($candidates->isEmpty())<p>{{ __('Nothing by that name that you may change.') }}</p>
            @else<ul>@foreach($candidates as $c)<li><a href="{{ route('workflow.tasks.create', ['kind' => $kind, 'about' => $c->getKey()]) }}">{{ \App\Relations\EntityKinds::label($c) }}</a></li>@endforeach</ul>@endif
        @endif
    @else
        <p><strong>{{ __('About') }}:</strong> <a href="{{ \App\Relations\EntityKinds::route($subject) }}">{{ \App\Relations\EntityKinds::label($subject) }}</a> · <a href="{{ route('workflow.tasks.create', ['kind' => $kind]) }}">{{ __('Choose something else') }}</a></p>
        @if($workflows->isEmpty())
            <p>{{ __('There is no active workflow for this kind yet; a task is a step of one.') }}@if($manages) <a href="{{ route('workflow.admin.create') }}">{{ __('Add a workflow') }}</a>@endif</p>
        @else
            <form method="post" action="{{ route('workflow.tasks.store') }}">
                @csrf
                <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="about" value="{{ $subject->getKey() }}">
                <label for="workflow">{{ __('Workflow') }}</label>
                <select id="workflow" name="workflow" required>@foreach($workflows as $w)<option value="{{ $w->id }}" @selected(old('workflow', $applicable?->id) === $w->id)>{{ $w->name }}</option>@endforeach</select>
                <label for="assignee">{{ __('Assign to') }}</label>
                <select id="assignee" name="assignee"><option value="">{{ __('Nobody (in the pool)') }}</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected(old('assignee') === $a->id)>{{ $a->name }}</option>@endforeach</select>
                <label for="priority">{{ __('Priority') }}</label>
                <select id="priority" name="priority">@foreach($priorities as $p)<option value="{{ $p->notation }}" @selected(old('priority', 'normal') === $p->notation)>{{ $p->label($lang) }}</option>@endforeach</select>
                <label for="due_date">{{ __('Due date') }}</label><input id="due_date" name="due_date" type="date" value="{{ old('due_date') }}" style="width: auto">
                <label for="comment">{{ __('Note or comment') }}</label><textarea id="comment" name="comment" rows="3" maxlength="5000">{{ old('comment') }}</textarea>
                <button type="submit">{{ __('Create the task') }}</button>
            </form>
        @endif
    @endunless
@endsection
