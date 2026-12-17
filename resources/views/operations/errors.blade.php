{{-- OpenRiC Workspace - the error log for the installation's operators (openric/workspace#21), as Heratio's /admin/errorLog. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems; SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Error log'))
@section('content')
    @php($tz = config('workspace.timezone'))
    <p><a href="{{ route('operations.index') }}">{{ __('Operations') }}</a></p>
    <h1>{{ __('Error log') }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    <p>{{ __('Faults met by people, background jobs and scheduled commands. A fault that recurs while open is counted on its row; once resolved, a recurrence opens a new row. The log file on the server keeps everything as well.') }}
        {{ __('Errors not seen for :days days are removed each night.', ['days' => $retention]) }}</p>
    <form method="get" action="{{ route('operations.errors') }}" style="display: flex; gap: .75rem; flex-wrap: wrap; align-items: end">
        <p><label for="status">{{ __('Show') }}</label>
            <select id="status" name="status">@foreach(['open' => __('Open'), 'resolved' => __('Resolved'), 'all' => __('All')] as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach</select></p>
        <p><label for="search">{{ __('Search') }}</label> <input id="search" name="search" value="{{ $search }}"></p>
        <p><button type="submit">{{ __('Show') }}</button></p>
    </form>
    <div class="actions">
        <form method="post" action="{{ route('operations.errors.all', 'read') }}" style="display: inline">@csrf<button type="submit" class="button-secondary">{{ __('Mark all read') }} ({{ $unread }})</button></form>
        <form method="post" action="{{ route('operations.errors.all', 'resolve') }}" style="display: inline">@csrf<button type="submit" class="button-secondary">{{ __('Resolve all open') }}</button></form>
        <form method="post" action="{{ route('operations.errors.all', 'clear') }}" style="display: inline">@csrf<label for="days">{{ __('Clear those not seen for') }}</label> <input id="days" name="days" type="number" min="1" value="30" style="width: 5rem"> {{ __('days') }} <button type="submit" class="button-secondary">{{ __('Clear') }}</button></form>
    </div>
    <table><thead><tr><th scope="col">{{ __('Last seen') }}</th><th scope="col">{{ __('Times') }}</th><th scope="col">{{ __('Where') }}</th><th scope="col">{{ __('Error') }}</th><th scope="col"><span class="visually-hidden">{{ __('Actions') }}</span></th></tr></thead>
        <tbody>@forelse($errors as $error)
            <tr @unless($error->is_read) style="font-weight: 600" @endunless>
                <td>{{ \Carbon\Carbon::parse($error->last_seen_at)->timezone($tz)->format('Y-m-d H:i') }}@if($error->occurrences > 1)<br><small>{{ __('first') }} {{ \Carbon\Carbon::parse($error->first_seen_at)->timezone($tz)->format('Y-m-d H:i') }}</small>@endif</td>
                <td>{{ $error->occurrences }}</td>
                <td><small>{{ $error->origin }}@if($error->status_code) · {{ $error->status_code }}@endif</small></td>
                <td><details><summary>{{ \Illuminate\Support\Str::limit($error->message, 200) }}</summary>
                    <p><small><code>{{ $error->exception_class }}</code> {{ __('at') }} <code>{{ $error->file }}:{{ $error->line }}</code></small></p>
                    @if($error->trace)<pre style="white-space: pre-wrap; font-size: .75rem">{{ $error->trace }}</pre>@endif</details></td>
                <td>@foreach($error->resolved_at ? ['reopen' => __('Reopen'), 'delete' => __('Delete')] : ['resolve' => __('Resolve'), 'delete' => __('Delete')] as $action => $label)<form method="post" action="{{ route('operations.errors.act', [$error->id, $action]) }}" style="display: inline">@csrf<button type="submit" style="margin-top: 0; padding: .1rem .5rem">{{ $label }}</button></form> @endforeach</td>
            </tr>
        @empty<tr><td colspan="5">{{ __('None.') }}</td></tr>@endforelse</tbody></table>
    {{ $errors->links() }}
@endsection
