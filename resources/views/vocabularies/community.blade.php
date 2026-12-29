{{-- RelaRiC - a community vocabulary: its community, custodian and members, and the terms, labels, notes and mappings they propose, with every decision (openric/relaric#63, after Heratio's community vocabulary screens, heratio#1854). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Community of :title', ['title' => $vocabulary->title]))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    <p><a href="{{ route('vocabularies.show', $vocabulary) }}">{{ $vocabulary->title }}</a></p>
    <h1>{{ __('Community of :title', ['title' => $vocabulary->title]) }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <p>{{ __('A community vocabulary names things the way a community does, beside the standard headings, under the community\'s own rules. Its members and custodian see the labels and notes the community keeps to itself, and propose terms, labels, notes and mappings; the custodian or an archivist decides each proposal, and every decision is kept.') }}</p>

    @if($vocabulary->community_id)
        <p><strong>{{ __('Community') }}:</strong> <a href="{{ route('agents.show', $vocabulary->community) }}">{{ $vocabulary->community->described('agent-authorised-name', $lang) }}</a>
            @if($vocabulary->custodian)<br><strong>{{ __('Custodian') }}:</strong> {{ $vocabulary->custodian->name }}@endif
            @if($vocabulary->contact_name || $vocabulary->contact_email)<br><strong>{{ __('Contact') }}:</strong> {{ $vocabulary->contact_name }}@if($vocabulary->contact_email) <a href="mailto:{{ $vocabulary->contact_email }}">{{ $vocabulary->contact_email }}</a>@endif @endif
            @if($vocabulary->community_languages)<br><strong>{{ __('Languages') }}:</strong> {{ $vocabulary->community_languages }}@endif</p>
    @else
        <p>{{ __('This vocabulary does not belong to a community yet.') }}</p>
    @endif

    @if($manages)
        <details @if(! $vocabulary->community_id) open @endif>
            <summary>{{ $vocabulary->community_id ? __('Change the community') : __('Make it a community vocabulary') }}</summary>
            <form method="post" action="{{ route('vocabularies.community.save', $vocabulary) }}">
                @csrf
                <label for="cv-community">{{ __('Community (an authority record)') }}</label>
                <select id="cv-community" name="community"><option value="">{{ __('None: an ordinary vocabulary') }}</option>@foreach($agents as $a)<option value="{{ $a->id }}" @selected($vocabulary->community_id === $a->id)>{{ $a->described('agent-authorised-name', $lang) }}</option>@endforeach</select>
                <label for="cv-custodian">{{ __('Custodian (an account)') }}</label>
                <select id="cv-custodian" name="custodian"><option value="">-</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected($vocabulary->custodian_id === $u->id)>{{ $u->name }} ({{ $u->email }})</option>@endforeach</select>
                <label for="cv-contact">{{ __('Contact name') }}</label><input id="cv-contact" name="contact_name" value="{{ $vocabulary->contact_name }}" maxlength="500">
                <label for="cv-email">{{ __('Contact email') }}</label><input id="cv-email" name="contact_email" type="email" value="{{ $vocabulary->contact_email }}" maxlength="500">
                <label for="cv-languages">{{ __('Languages the community names things in (BCP 47 tags, such as zu xh)') }}</label><input id="cv-languages" name="community_languages" value="{{ $vocabulary->community_languages }}" maxlength="500">
                <button type="submit">{{ __('Save') }}</button>
            </form>
        </details>
    @endif

    @if($vocabulary->community_id)
        <h2>{{ __('Members') }}</h2>
        @forelse($vocabulary->members->sortBy('user.name') as $m)
            <p>{{ $m->user->name }} - {{ $m->role->label($lang) }}
                @if($decides)<form method="post" action="{{ route('vocabularies.community.members.destroy', [$vocabulary, $m]) }}" style="display: inline">@csrf<button type="submit" class="secondary">{{ __('Remove') }}</button></form>@endif</p>
        @empty
            <p>{{ __('No members yet.') }}</p>
        @endforelse
        @if($decides)
            <form method="post" action="{{ route('vocabularies.community.members.store', $vocabulary) }}" style="display: flex; gap: .5rem; flex-wrap: wrap; align-items: end">
                @csrf
                <div><label for="cm-user" style="margin-top: 0">{{ __('Account') }}</label><select id="cm-user" name="user">@foreach($users as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>@endforeach</select></div>
                <div><label for="cm-role" style="margin-top: 0">{{ __('Role') }}</label><select id="cm-role" name="role"><option value="member">{{ __('Community member') }}</option><option value="custodian">{{ __('Community custodian') }}</option></select></div>
                <button type="submit" style="margin-top: 0">{{ __('Add') }}</button>
            </form>
        @endif

        <h2>{{ __('Proposals') }}</h2>
        @if($proposes)
            <details>
                <summary>{{ __('Propose a term, label, note or mapping') }}</summary>
                <form method="post" action="{{ route('vocabularies.proposals.store', $vocabulary) }}">
                    @csrf
                    <label for="vp-kind">{{ __('What you propose') }}</label>
                    <select id="vp-kind" name="kind"><option value="term">{{ __('New term') }}</option><option value="label">{{ __('Label') }}</option><option value="note">{{ __('Note') }}</option><option value="mapping">{{ __('Mapping') }}</option></select>
                    <label for="vp-concept">{{ __('Term (for a label, note or mapping)') }}</label>
                    <select id="vp-concept" name="concept"><option value="">-</option>@foreach($concepts as $c)<option value="{{ $c->id }}">{{ $c->anyLabel($lang) }}</option>@endforeach</select>
                    <label for="vp-label">{{ __('Label') }}</label><input id="vp-label" name="label" maxlength="500">
                    <label for="vp-language">{{ __('Language (BCP 47, such as zu)') }}</label><input id="vp-language" name="language" maxlength="35" value="{{ strtok((string) $vocabulary->community_languages, ' ') ?: '' }}">
                    <label for="vp-note">{{ __('Scope note') }}</label><textarea id="vp-note" name="scope_note" rows="3"></textarea>
                    <label for="vp-match">{{ __('How it matches (for a mapping)') }}</label>
                    <select id="vp-match" name="match_type">@foreach(['exact' => __('Exact match'), 'close' => __('Close match'), 'broad' => __('Broader match'), 'narrow' => __('Narrower match'), 'related' => __('Related match')] as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach</select>
                    <label for="vp-target">{{ __('IRI of the other term, such as a standard heading') }}</label><input id="vp-target" name="target" maxlength="2000" inputmode="url">
                    <label for="vp-target-label">{{ __('Its label (optional)') }}</label><input id="vp-target-label" name="target_label" maxlength="500">
                    <button type="submit">{{ __('Send for review') }}</button>
                </form>
            </details>
        @endif
        @forelse($proposals as $p)
            <article style="border-top: 1px solid var(--border); padding: .5rem 0">
                <p><strong>{{ $p->kind->label($lang) }}</strong> - {{ $p->status->label($lang) }}
                    @if($p->concept) - <a href="{{ route('concepts.show', $p->concept) }}">{{ $p->concept->anyLabel($lang) }}</a>@endif
                    <br><small>{{ __('Proposed by :name on :date', ['name' => $p->proposedBy?->name ?? '-', 'date' => $p->created_at->format('Y-m-d')]) }}@if($p->decided_at); {{ __('decided by :name on :date', ['name' => $p->decidedBy?->name ?? '-', 'date' => $p->decided_at->format('Y-m-d')]) }}@endif</small></p>
                @php($fieldNames = ['label' => __('Label'), 'language' => __('Language'), 'scope_note' => __('Scope note'), 'match_type' => __('How it matches'), 'target' => __('Other term'), 'target_label' => __('Its label')])
                <dl>@foreach(array_filter($p->payload, fn ($v) => $v !== null && $v !== '') as $field => $value)<dt>{{ $fieldNames[$field] ?? $field }}</dt><dd>{{ $value }}</dd>@endforeach</dl>
                @if($p->decision_note)<p><strong>{{ __('Reason') }}:</strong> {{ $p->decision_note }}</p>@endif
                @if($decides && $p->status->notation === 'pending')
                    <form method="post" action="{{ route('vocabularies.proposals.decide', [$vocabulary, $p]) }}" style="display: flex; gap: .5rem; flex-wrap: wrap; align-items: end">
                        @csrf
                        <div><label for="vd-note-{{ $p->id }}" style="margin-top: 0">{{ __('Reason (required to reject)') }}</label><input id="vd-note-{{ $p->id }}" name="decision_note" maxlength="2000"></div>
                        <button type="submit" name="decision" value="approve" style="margin-top: 0">{{ __('Approve') }}</button>
                        <button type="submit" name="decision" value="reject" class="secondary" style="margin-top: 0">{{ __('Reject') }}</button>
                    </form>
                @endif
            </article>
        @empty
            <p>{{ __('No proposals yet.') }}</p>
        @endforelse
    @endif
@endsection
