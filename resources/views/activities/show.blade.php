{{-- RelaRiC - one activity, with who performed it, who took part, what it resulted in and what documents it. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', $activity->described('activity-name', \App\Support\Vocab::languages()))
@section('content')
    <p><a href="{{ route('activities.index') }}">{{ __('Activities') }}</a></p>
    <h1>{{ $activity->described('activity-name', \App\Support\Vocab::languages()) }}</h1>
    <p>{{ __('Activity') }} @include('description._ric', ['term' => 'rico:Activity']) · <a href="{{ route('activities.eac', $activity) }}">{{ __('Export as EAC-F') }}</a></p>
    @include('exports._left-out', ['lost' => $leftOut, 'format' => 'EAC-F', 'json' => route('activities.eac.loss', $activity)])
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <p><strong>{{ __('Persistent IRI') }}:</strong> <code>{{ $activity->iri }}</code>
        <br><strong>{{ __('Activity type') }}:</strong> {{ $activity->activityType ? $activity->activityType->anyLabel(\App\Support\Vocab::languages()).' ('.$activity->activityType->vocabulary->title.')' : 'not set' }} @include('description._ric', ['term' => 'rico:hasActivityType'])</p>
    @if($canUpdate)
        @include('description._actions', ['subject' => $activity, 'editRoute' => 'activities.edit', 'required' => 'activity-name'])
    @endif
    @include('description._view', ['subject' => $activity, 'standard' => \App\Description\Elements::ACTIVITY, 'drafts' => $canUpdate])

    @include('description._dates', ['subject' => $activity, 'kind' => 'activities', 'heading' => 'Dates', 'canUpdate' => $canUpdate, 'choices' => $dateChoices])
    @include('description._relations', ['subject' => $activity, 'kind' => 'activities', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Performed by', 'types' => ['performance'], 'section' => 'pf', 'add' => 'performance|source', 'addLabel' => 'Add who performed it, in a role'])
    @include('description._relations', ['subject' => $activity, 'kind' => 'activities', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Participants', 'types' => ['participation'], 'section' => 'pa', 'add' => 'participation|source', 'addLabel' => 'Add a participant, in a role such as spouse or witness'])
    @include('description._relations', ['subject' => $activity, 'kind' => 'activities', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Resulted in', 'types' => ['result'], 'section' => 're', 'add' => 'result|source', 'addLabel' => 'Add a unit of description it resulted in'])
    @include('description._relations', ['subject' => $activity, 'kind' => 'activities', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Documented by', 'types' => ['documentation'], 'section' => 'do', 'add' => 'documentation|target', 'addLabel' => 'Add a unit of description that documents it'])
    @include('description._relations', ['subject' => $activity, 'kind' => 'activities', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Part of, and parts', 'types' => ['subevent'], 'section' => 'sb', 'add' => 'subevent|source', 'addLabel' => 'Add an activity that is part of it'])
    @include('description._relations', ['subject' => $activity, 'kind' => 'activities', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Places', 'types' => ['place'], 'section' => 'pl', 'add' => 'place|target', 'addLabel' => 'Add a place where it took place'])
    @include('description._relations', ['subject' => $activity, 'kind' => 'activities', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Units of description about it', 'types' => ['subject'], 'section' => 'su', 'add' => 'subject|target', 'addLabel' => 'Add a unit of description about it'])
    @include('description._relations', ['subject' => $activity, 'kind' => 'activities', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Other relations', 'types' => ['main-subject', 'authority', 'event-association', 'temporal-order'], 'section' => 'ot', 'add' => 'event-association|source', 'addLabel' => 'Add something the event is associated with'])
    @php($planNodes = \App\Models\FilePlanNode::where('activity_id', $activity->id)->with('disposalClass', 'nodeType')->withCount('placements')->orderBy('code')->get())
    @if($planNodes->isNotEmpty())
        <h2 id="file-plan">{{ __('In the file plan') }} @include('description._ric', ['term' => 'rico:documents'])</h2>
        <p>{{ __('This function is the file plan class below: records placed there document it, and its retention follows the class.') }}</p>
        <ul>@foreach($planNodes as $n)<li><a href="{{ route('records-management.node', $n) }}">{{ $n->code }} {{ $n->title }}</a> ({{ $n->nodeType->label(\App\Support\Vocab::languages()) }}):
            {{ trans_choice('{0} no records placed|{1} :count record placed|[2,*] :count records placed', $n->placements_count, ['count' => $n->placements_count]) }}@if($n->disposalClass); {{ __('retention: :class', ['class' => trim($n->disposalClass->reference.' '.$n->disposalClass->title)]) }}@elseif($n->retention_period); {{ __('retention: :period', ['period' => $n->retention_period]) }}@endif</li>@endforeach</ul>
    @endif

    @include('description._names', ['subject' => $activity, 'kind' => 'activities', 'canUpdate' => $canUpdate])
    @include('description._identifiers', ['subject' => $activity, 'kind' => 'activities', 'canUpdate' => $canUpdate])

    <h2>{{ __('Control') }}</h2>
    <p>{{ __('Description identifier') }}: {{ $activity->description_identifier ?? __('none') }}.
        {{ __('Status') }}: {{ $activity->descriptionStatus?->label(\App\Support\Vocab::languages()) ?? __('not set') }}.
        {{ __('Level of detail') }}: {{ $activity->descriptionDetail?->label(\App\Support\Vocab::languages()) ?? __('not set') }}.</p>
    @include('custom-fields._panel', ['entity' => $activity, 'kind' => 'activities'])
@endsection
