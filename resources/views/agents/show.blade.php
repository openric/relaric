{{-- RelaRiC - one authority record; with $print, the record alone, without its forms. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@php($name = $agent->described('agent-authorised-name', \App\Support\Vocab::languages()))
@section('title', $name)
@section('content')
    @unless($print)<p><a href="{{ route('agents.index') }}">{{ __('Authority records') }}</a></p>@endunless
    <h1>{{ $name }}</h1>
    @include('clipboard._button', ['type' => 'agents', 'id' => $agent->id])
    @include('favourites._button', ['entity' => $agent])
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <p><strong>{{ __('Type of entity') }}:</strong> {{ $agent->agentType->label(\App\Support\Vocab::languages()) }} @include('description._ric', ['term' => \App\Relations\EntityKinds::ricClass($agent)])
        @if($agent->identifier)<br><strong>{{ __('Identifier') }}:</strong> {{ $agent->identifier }}@endif
        <br><strong>{{ __('Persistent IRI') }}:</strong> <code>{{ $agent->iri }}</code>
        @if($agent->isEmbargoed())<br><strong>{{ __('Embargoed until :date', ['date' => $agent->embargo_until->format('Y-m-d')]) }}:</strong> {{ __('only those who may update authority records see it.') }}@endif
        @unless($print)<br><strong>{{ __('Completeness') }}:</strong> {{ __(':percent% of the ISAAR(CPF) elements.', ['percent' => $completeness['percent']]) }}
            @if($completeness['missing']){{ __('Missing essential elements: :missing.', ['missing' => implode(', ', $completeness['missing'])]) }}@endif @endunless</p>
    @php($canUpdate = ! $print && auth()->user()->may('update', 'authority', $agent))
    @unless($print)
        @if($canUpdate)
            @include('description._actions', ['subject' => $agent, 'editRoute' => 'agents.edit', 'required' => 'agent-authorised-name'])
        @endif
        <p><a href="{{ route('agents.print', $agent) }}">{{ __('Print view') }}</a>
            @if(\App\Description\EacCpf::exportable($agent)) · <a href="{{ route('agents.eac', $agent) }}">{{ __('Export as EAC-CPF') }}</a>@endif
            @if($canUpdate && auth()->user()->may('create', 'authority')) · <a href="{{ route('agents.split-form', $agent) }}">{{ __('Split into two') }}</a>@endif
            @if(auth()->user()->may('delete', 'authority', $agent)) · <a href="{{ route('agents.merge-form', $agent) }}">{{ __('Merge into another') }}</a>@endif
            @if($canUpdate) · <a href="{{ route('versions.index', ['agents', $agent->id]) }}">{{ __('Versions') }}</a>@endif</p>
        @if(($leftOut ?? null) !== null)@include('exports._left-out', ['lost' => $leftOut, 'format' => 'EAC-CPF', 'json' => route('agents.eac.loss', $agent)])@endif
    @endunless
    @include('description._view', ['subject' => $agent, 'standard' => \App\Description\Elements::ISAAR_CPF, 'drafts' => auth()->user()->may('update', 'authority', $agent)])

    @if($canUpdate && auth()->user()->may('create', 'authority'))
        @php($mandates = \App\Models\Rule::where('institution_id', $agent->institution_id)->whereNull('deleted_at')->whereHas('ruleType', fn ($q) => $q->where('iri', \App\Models\Rule::TYPES.'mandate'))->get()->sortBy(fn ($r) => mb_strtolower(\App\Relations\EntityKinds::label($r)))->values())
        @php($mandateText = $agent->described('agent-mandates', \App\Support\Vocab::languages()))
        <details id="link-mandate"><summary>{{ __('Link a mandate (5.2.6)') }}</summary>
            <p>{{ __('Make the mandate a linked entity (rico:Mandate, rico:authorizes) as well as text. The text above stays as it is.') }}</p>
            @error('mandate')<div class="error" role="alert"><p>{{ $message }}</p></div>@enderror
            <form method="post" action="{{ route('rules.mandate-for', $agent->id) }}">@csrf
                @if($mandates->isNotEmpty())
                    <label for="mandate-rule">{{ __('An existing mandate') }}</label>
                    <select id="mandate-rule" name="rule"><option value="">{{ __('None: name a new one below') }}</option>@foreach($mandates as $m)<option value="{{ $m->id }}">{{ \App\Relations\EntityKinds::label($m) }}</option>@endforeach</select>
                @endif
                <label for="mandate-name">{{ __('Or a new mandate, by name') }}</label>
                <input id="mandate-name" name="name" maxlength="2000" value="{{ $mandateText !== null ? \Illuminate\Support\Str::limit(strtok($mandateText, "\n"), 300, '') : '' }}">
                <button type="submit">{{ __('Link') }}</button>
            </form>
        </details>
    @endif

    @include('description._names', ['subject' => $agent, 'kind' => 'agents', 'canUpdate' => $canUpdate])
    @include('description._identifiers', ['subject' => $agent, 'kind' => 'agents', 'canUpdate' => $canUpdate])
    @php($held = app(\App\Rights\RightsReport::class)->heldBy($agent))
    @if($held->isNotEmpty())
        <h2 id="rights-held">{{ __('Rights held') }} @include('description._ric', ['term' => 'rico:isOrWasHolderOfIntellectualPropertyRightsOf'])</h2>
        <ul>@foreach($held as ['right' => $right, 'subject' => $subject])<li><a href="{{ \App\Relations\EntityKinds::route($subject) }}#rights">{{ \App\Relations\EntityKinds::label($subject) }}</a>:
            {{ collect([$right->basis->label(\App\Support\Vocab::languages()), $right->statement?->label(\App\Support\Vocab::languages()), $right->licence?->label(\App\Support\Vocab::languages())])->filter()->join(' · ') }}@unless($right->inForce()) <span class="meta">({{ __('not in force today') }})</span>@endunless</li>@endforeach</ul>
    @endif
    @include('description._dates', ['subject' => $agent, 'kind' => 'agents', 'heading' => 'Dates (5.2.1)', 'canUpdate' => $canUpdate, 'choices' => $dateChoices])
    @if($agent->typeNotation() === 'person')
        @include('description._relations', ['subject' => $agent, 'kind' => 'agents', 'relations' => $relations, 'canUpdate' => $canUpdate,
            'heading' => 'Occupations (5.2.5)', 'types' => ['occupation'], 'section' => 'oc', 'add' => 'occupation|source', 'addLabel' => 'Add an occupation'])
    @endif
    @include('description._relations', ['subject' => $agent, 'kind' => 'agents', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Legal status (5.2.4)', 'types' => ['legal-status'], 'section' => 'ls', 'add' => 'legal-status|source', 'addLabel' => 'Add a legal status'])
    @if(in_array($agent->typeNotation(), ['person', 'family', 'corporate-body'], true))
        @include('description._relations', ['subject' => $agent, 'kind' => 'agents', 'relations' => $relations, 'canUpdate' => $canUpdate,
            'heading' => 'Demographic groups', 'types' => ['demographic-group'], 'section' => 'dg', 'add' => 'demographic-group|source', 'addLabel' => 'Add a demographic group'])
    @endif
    @if($agent->typeNotation() === 'family')
        @include('description._relations', ['subject' => $agent, 'kind' => 'agents', 'relations' => $relations, 'canUpdate' => $canUpdate,
            'heading' => 'Family type', 'types' => ['family-type'], 'section' => 'ft', 'add' => 'family-type|source', 'addLabel' => 'Add a family type'])
    @endif
    @include('description._relations', ['subject' => $agent, 'kind' => 'agents', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Places (5.2.3)', 'types' => ['place'], 'section' => 'pl', 'add' => 'place|target', 'addLabel' => 'Add a place'])
    @include('description._relations', ['subject' => $agent, 'kind' => 'agents', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Relationships (5.3) and units of description'])
    @include('description._relations', ['subject' => $agent, 'kind' => 'agents', 'relations' => $relations, 'canUpdate' => $canUpdate,
        'heading' => 'Units of description about it', 'types' => ['subject'], 'section' => 'su', 'add' => 'subject|target', 'addLabel' => 'Add a unit of description about it'])

    @if(auth()->user()->mayAnywhere('read', 'vendor'))
        @php($vendor = \App\Models\Vendor::where('agent_id', $agent->id)->first())
        @if($vendor)<p>{{ __('A vendor:') }} <a href="{{ route('vendors.show', $vendor) }}">{{ $vendor->vendor_code }}</a></p>
        @elseif(auth()->user()->may('create', 'vendor'))<p><a href="{{ route('vendors.create', ['agent' => $agent->id]) }}">{{ __('Make this a vendor') }}</a></p>@endif
    @endif
    <h2>{{ __('Contact points') }}</h2>
    @forelse($agent->contactPoints as $contact)
        @unless($canUpdate)
            <p>{{ $contact->heading() }}@if($contact->is_primary) {{ __('(primary)') }}@endif: {{ collect([$contact->person(), $contact->street_address, $contact->city, $contact->region, $contact->postal_code, $contact->country_code, $contact->telephone, $contact->cellphone, $contact->fax, $contact->email, $contact->website, $contact->latitude !== null ? $contact->latitude.', '.$contact->longitude : null, $contact->note])->filter()->join(', ') }}</p>
            @continue
        @endunless
        <details>
            <summary>{{ $contact->heading() }}@if($contact->is_primary) {{ __('(primary)') }}@endif: {{ collect([$contact->person(), $contact->street_address, $contact->city, $contact->country_code, $contact->telephone, $contact->cellphone, $contact->email])->filter()->join(', ') }} <small lang="en">{{ __('- edit or remove') }}</small></summary>
            <form method="post" action="{{ route('agents.contacts.update', [$agent, $contact]) }}">
                @csrf
                @include('repositories._contact-fields', ['contact' => $contact, 'prefix' => 'c'.$loop->index])
                <button type="submit">{{ __('Save contact point') }}</button>
            </form>
            <form method="post" action="{{ route('agents.contacts.destroy', [$agent, $contact]) }}">
                @csrf
                <button type="submit">{{ __('Remove contact point') }}</button>
            </form>
        </details>
    @empty
        <p>{{ __('None.') }}</p>
    @endforelse
    @if($canUpdate)
        <details>
            <summary>{{ __('Add a contact point') }}</summary>
            <form method="post" action="{{ route('agents.contacts.store', $agent) }}">
                @csrf
                @include('repositories._contact-fields', ['contact' => null, 'prefix' => 'new'])
                <button type="submit">{{ __('Add contact point') }}</button>
            </form>
        </details>
    @endif

    <h2>{{ __('Control') }} (5.4)</h2>
    <p>{{ __('Description identifier') }}: {{ $agent->description_identifier ?? __('none') }}.
        {{ __('Maintained by') }}: {{ $agent->maintainer ? $agent->maintainer->described('authorised-name', ['en']) : __('not set') }}.
        {{ __('Status') }}: {{ $agent->descriptionStatus?->label(\App\Support\Vocab::languages()) ?? __('not set') }}.
        {{ __('Level of detail') }}: {{ $agent->descriptionDetail?->label(\App\Support\Vocab::languages()) ?? __('not set') }}.
        @if($agent->source_standard){{ __('Source standard') }}: {{ $agent->source_standard }}.@endif
        {{ __('ICIP sensitivity') }}: {{ $agent->icipSensitivity?->label(\App\Support\Vocab::languages()) ?? __('not classified') }}.</p>
    @if($canUpdate)@include('reparative._scan', ['subject' => $agent, 'route' => 'reparative.scan-agent'])@endif
    @include('custom-fields._panel', ['entity' => $agent, 'kind' => 'agents'])
@endsection
