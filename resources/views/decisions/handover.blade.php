{{-- RelaRiC - handing decision records over to archival custody as an accession (openric/relaric#60, after Heratio's ahg-decision-records). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Handover to the archive'))
@section('content')
    <h1>{{ __('Handover to the archive') }}</h1>
    @include('decisions._nav')
    <p>{{ __('The requests of one decision system received in a period, not yet handed over, become one accession, with their source, custodial history, rights and preservation requirements, after CAAIS.') }}</p>
    <form method="post" action="{{ route('decisions.handover.store') }}">@csrf
        <label for="ho-system">{{ __('Decision system') }}</label><select id="ho-system" name="system" required>@foreach($systems as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
        <label for="ho-from">{{ __('Received from') }}</label><input id="ho-from" name="from" type="date" required>
        <label for="ho-to">{{ __('Received to') }}</label><input id="ho-to" name="to" type="date" required>
        <label for="ho-rights">{{ __('Rights (who may see them, under which law)') }}</label><textarea id="ho-rights" name="rights" rows="2" required maxlength="5000"></textarea>
        <label for="ho-preservation">{{ __('Preservation requirements') }}</label><textarea id="ho-preservation" name="preservation" rows="2" required maxlength="5000"></textarea>
        <label for="ho-note">{{ __('Note for the custodial history') }}</label><textarea id="ho-note" name="note" rows="2" maxlength="5000"></textarea>
        <button type="submit">{{ __('Hand over') }}</button>
    </form>
@endsection
