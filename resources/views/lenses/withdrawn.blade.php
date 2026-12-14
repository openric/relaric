{{-- OpenRiC Workspace - a frozen lens result that was withdrawn: its address still answers, and says nothing of what it held (ADR 0027). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends($layout)
@section('title', __('Withdrawn'))
@section('content')
    <p><a href="{{ route($at === 'lenses.' ? 'lenses.index' : 'discover.lenses') }}">{{ __('Lenses') }}</a></p>
    <h1>{{ __('Withdrawn') }}</h1>
    <p>{{ __('This lens result, frozen on :frozen, was withdrawn on :date.', ['frozen' => $edition->created_at->timezone(config('workspace.timezone'))->format('Y-m-d'), 'date' => $edition->withdrawn_at->timezone(config('workspace.timezone'))->format('Y-m-d')]) }}</p>
    <p style="white-space: pre-line">{{ $edition->withdrawn_reason }}</p>
    <p>{{ __('Its persistent identifier stays, so what cites it does not break:') }} <code style="overflow-wrap: anywhere">{{ $edition->iri }}</code></p>
@endsection
