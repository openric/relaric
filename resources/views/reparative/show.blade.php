{{-- RelaRiC - one term a reparative description scan found (roadmap 2, #72): the rule's explanation, alternatives and source, the field's wording now, and the decision: revise, keep as is (with a reason) or put off. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Wording to review'))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    @php($rule = $finding->rule)
    <p><a href="{{ route('reparative.index') }}">{{ __('Wording to review') }}</a></p>
    <h1>{{ __('":term" in :record', ['term' => $finding->matched_text, 'record' => \App\Relations\EntityKinds::label($subject)]) }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @error('reparative')<p class="error" role="alert">{{ $message }}</p>@enderror
    <p><a href="{{ route($finding->subject_table === 'agents' ? 'agents.show' : 'records.show', $subject) }}">{{ __('Open the record') }}</a></p>
    <dl>
        <div><dt>{{ __('Field') }}</dt><dd>{{ $finding->field }} ({{ $finding->language }})</dd></div>
        <div><dt>{{ __('In context') }}</dt><dd>{{ $finding->excerpt }}</dd></div>
        <div><dt>{{ __('Rule') }}</dt><dd>{{ $finding->pack_name }} {{ $finding->pack_version }}, {{ $finding->rule_key }}@if($rule) · {{ $rule->pack->categoryLabel($rule->category) }} · {{ $rule->severity->label($lang) }}@endif</dd></div>
        @if($rule?->explanation)<div><dt>{{ __('Why it is listed') }}</dt><dd>{{ $rule->explanation }}</dd></div>@endif
        @if($rule && $rule->alternatives)<div><dt>{{ __('Alternatives') }}</dt><dd>{{ implode('; ', $rule->alternatives) }}</dd></div>@endif
        @if($rule?->citation)<div><dt>{{ __('Source') }}</dt><dd>{{ $rule->citation }}</dd></div>@endif
        <div><dt>{{ __('Status') }}</dt><dd>{{ $finding->status->label($lang) }}@if($finding->decided_at) · {{ $finding->decidedBy?->name }}, {{ $finding->decided_at->format('Y-m-d H:i') }}@endif</dd></div>
        @if($finding->reason)<div><dt>{{ __('Reason') }}</dt><dd>{{ $finding->reason }}</dd></div>@endif
        @if($finding->version_after)<div><dt>{{ __('Versions') }}</dt><dd>{{ __('Version :before before, version :after after', ['before' => $finding->version_before, 'after' => $finding->version_after]) }}</dd></div>@endif
    </dl>
    @if(in_array($finding->status->notation, ['open', 'deferred'], true))
        @if($finding->suggestion)<h2>{{ __('A model\'s suggestion') }}</h2><p class="meta">{{ __('Not applied. Check every fact against the record before you use any of it.') }}</p><blockquote>{{ $finding->suggestion }}</blockquote>@endif
        @if($aiAvailable)<form method="post" action="{{ route('reparative.suggest', $finding) }}">@csrf<button type="submit" class="secondary">{{ __('Ask a model for a suggestion') }}</button></form>@endif
        <h2>{{ __('Decision') }}</h2>
        <form method="post" action="{{ route('reparative.decide', $finding) }}">@csrf
            <fieldset><legend>{{ __('Decision') }}</legend>
                <p><input type="radio" id="rp-revise" name="decision" value="revise" @checked(old('decision', 'revise') === 'revise')> <label for="rp-revise">{{ __('Revise the wording') }}</label></p>
                <p><input type="radio" id="rp-keep" name="decision" value="keep" @checked(old('decision') === 'keep')> <label for="rp-keep">{{ __('Keep as is') }}</label></p>
                <p><input type="radio" id="rp-defer" name="decision" value="defer" @checked(old('decision') === 'defer')> <label for="rp-defer">{{ __('Put off') }}</label></p></fieldset>
            <p><label for="rp-text">{{ __('The field\'s wording') }}</label><br><textarea id="rp-text" name="text" rows="8" cols="80">{{ old('text', $current) }}</textarea></p>
            <p><label for="rp-reason">{{ __('Reason (needed to revise or keep as is)') }}</label><br><textarea id="rp-reason" name="reason" rows="3" cols="80">{{ old('reason') }}</textarea></p>
            @if($finding->subject_table === 'record_resources')<p><label for="rp-note">{{ __('Content note for the public, added to the Note (optional)') }}</label><br><textarea id="rp-note" name="note" rows="3" cols="80" aria-describedby="rp-note-hint">{{ old('note') }}</textarea></p>
                <p class="meta" id="rp-note-hint">{{ __('For example: this description has been revised; the earlier wording, kept in the record\'s history, used terms the institution no longer uses.') }}</p>@endif
            <button type="submit">{{ __('Record the decision') }}</button></form>
    @elseif($finding->revised_text)<h2>{{ __('Revised wording') }}</h2><blockquote>{{ $finding->revised_text }}</blockquote>@endif
@endsection
