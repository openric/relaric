{{-- RelaRiC - the grid (roadmap 25c): units in rows, chosen fields in columns, edited from the keyboard as the ARIA grid pattern sets out. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Grid'))
@section('content')
    @php
        $keep = array_filter(['scope' => $scope['scope'], 'fonds' => $scope['fonds'], 'q' => $scope['q'], 'language' => $language]);
        $user = auth()->user();
        $gridText = ['saved' => __('Saved.'), 'readonly' => __('You may not change this cell.'), 'failed' => __('It was not saved.'), 'editing' => __('Editing. Enter saves, Escape leaves it unchanged.'), 'token' => csrf_token()];
    @endphp
    <h1 id="grid-title">{{ match ($scope['scope']) { 'fonds' => __('Grid: :name', ['name' => $fonds?->described('title', [$language, 'en']) ?? '']), 'clipboard' => __('Grid: the clipboard'), default => __('Grid: search for ":q"', ['q' => $scope['q']]) } }}</h1>
    @if($fonds)<p><a href="{{ route('records.show', $fonds) }}">{{ __('Back') }}</a></p>@endif
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <p>{{ __('Move between cells with the arrow keys. Enter or F2 edits a cell; Enter saves it, Shift and Enter starts a new line, Escape leaves it unchanged. Each cell is saved on its own, through the same checks as the edit form, and if someone changed it meanwhile your text is not saved and you are shown what it reads now.') }}</p>
    @if($more)<p role="note">{{ __('Only the first :count units are shown. Open a series inside it to work on the rest.', ['count' => \App\Description\GridService::LIMIT]) }}</p>@endif

    <details>
        <summary>{{ __('Columns and language') }}</summary>
        <form method="get" action="{{ route('records.grid') }}">
            @foreach($keep as $k => $v)@if($k !== 'language')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
            <fieldset><legend>{{ __('Columns') }}</legend>
                @foreach($fields as $notation => $label)<label style="display: inline-block; margin-inline-end: 1rem"><input type="checkbox" name="columns[]" value="{{ $notation }}" @checked(in_array($notation, $columns, true))> {{ $label }}</label>@endforeach
            </fieldset>
            <label for="grid-language">{{ __('Language') }}</label> <input id="grid-language" name="language" value="{{ $language }}" size="8">
            <button type="submit">{{ __('Show') }}</button>
        </form>
    </details>

    @if($units->isEmpty())
        <p>{{ __('There are no units here that you may read.') }}</p>
    @else
        <div class="grid-wrap">
        <table role="grid" id="grid" aria-labelledby="grid-title" aria-describedby="grid-status" data-cell="{{ route('records.grid.cell') }}" data-language="{{ $language }}">
            <thead><tr role="row"><th role="columnheader" scope="col">{{ __('Unit') }}</th>@foreach($columns as $c)<th role="columnheader" scope="col">{{ $fields[$c] }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach($units as $unit)
                <tr role="row">
                    <th role="rowheader" scope="row" tabindex="-1"><a href="{{ route('records.show', $unit) }}" tabindex="-1">{{ $unit->described('title', [$language, 'en']) ?: __('[Untitled]') }}</a></th>
                    @foreach($columns as $c)
                        @php $v = (string) $grid->value($unit, $c, $language); $may = $grid->mayChange($user, $unit, $c, $language); @endphp
                        <td role="gridcell" tabindex="-1" data-record="{{ $unit->id }}" data-field="{{ $c }}" data-was="{{ $v }}" @unless($may) aria-readonly="true" @endunless>{{ $v }}</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <p id="grid-status" role="status" aria-live="polite"></p>

        <h2>{{ __('Change many at once') }}</h2>
        <p>{{ __('A bulk edit works on every unit in this grid. You see what it would change before anything is saved, and it can be undone afterwards: a value edited since is kept as it is.') }}</p>
        <form method="post" action="{{ route('records.grid.bulk') }}" class="grid-bulk">
            @csrf
            @foreach($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            @foreach($columns as $c)<input type="hidden" name="columns[]" value="{{ $c }}">@endforeach
            <label for="bulk-operation">{{ __('Operation') }}</label>
            <select id="bulk-operation" name="operation">
                <option value="replace">{{ __('Find and replace in a field') }}</option>
                <option value="set">{{ __('Set a field') }}</option>
                <option value="rename">{{ __('Rename by a pattern') }}</option>
                <option value="sort">{{ __('Sort children by identifier') }}</option>
            </select>
            <label for="bulk-field">{{ __('Field') }}</label>
            <select id="bulk-field" name="field">@foreach($fields as $notation => $label)<option value="{{ $notation }}" @selected($notation === 'title')>{{ $label }}</option>@endforeach</select>
            <label for="bulk-find">{{ __('Find') }}</label> <input id="bulk-find" name="find">
            <label for="bulk-replace">{{ __('Replace with') }}</label> <input id="bulk-replace" name="replace">
            <label for="bulk-value">{{ __('New value') }}</label> <input id="bulk-value" name="value">
            <label for="bulk-pattern">{{ __('Pattern') }}</label> <input id="bulk-pattern" name="pattern" aria-describedby="bulk-pattern-help">
            <small id="bulk-pattern-help">{{ __('{value} is the field as it is, {title} the title, {identifier} the identifier, {n} the row number. For example: {identifier} - {value}') }}</small>
            <p><button type="submit">{{ __('Preview') }}</button></p>
        </form>
    @endif

    @if($recent->isNotEmpty())
        <h2>{{ __('Recent bulk edits') }}</h2>
        <ul>
            @foreach($recent as $edit)
                <li>{{ $edit->summary }} <small>{{ $edit->user_name }}, {{ \Illuminate\Support\Carbon::parse($edit->created_at)->format('Y-m-d H:i') }}</small>
                    @if($edit->undone_at)<small>{{ __('Undone') }}</small>
                    @else<form method="post" action="{{ route('records.grid.undo', $edit->id) }}" style="display: inline">@csrf <button type="submit">{{ __('Undo') }}</button></form>@endif
                </li>
            @endforeach
        </ul>
    @endif

    <style>
        .grid-wrap { overflow-x: auto; }
        #grid { border-collapse: collapse; width: 100%; font-size: .9rem; }
        #grid th, #grid td { border: 1px solid var(--line); padding: .3rem .5rem; vertical-align: top; text-align: start; white-space: pre-wrap; max-width: 28rem; }
        #grid td:focus, #grid th:focus, #grid td:focus-within { outline: 3px solid var(--accent); outline-offset: -3px; }
        #grid td[aria-readonly="true"] { color: var(--muted); }
        #grid td.saving { opacity: .6; }
        #grid td.conflict { background: #fff3cd; }
        #grid textarea { width: 100%; min-height: 4rem; font: inherit; }
        .grid-bulk label { display: block; margin-top: .5rem; }
    </style>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        // The ARIA grid pattern's keyboard: one cell in the tab order at a time, arrows to move, Enter or F2 to edit.
        (function () {
            const grid = document.getElementById('grid');
            if (!grid) return;
            const status = document.getElementById('grid-status');
            const text = @json($gridText);
            const cells = () => Array.from(grid.querySelectorAll('tbody tr')).map(r => Array.from(r.querySelectorAll('th, td')));
            let active = grid.querySelector('tbody td') || grid.querySelector('tbody th');
            if (active) active.tabIndex = 0;
            const focus = cell => { if (!cell) return; if (active) active.tabIndex = -1; active = cell; cell.tabIndex = 0; cell.focus(); };
            const where = cell => { const rows = cells(); for (let r = 0; r < rows.length; r++) { const c = rows[r].indexOf(cell); if (c >= 0) return [r, c, rows]; } return [0, 0, rows]; };
            function edit(cell) {
                if (cell.getAttribute('aria-readonly') === 'true') { status.textContent = text.readonly; return; }
                const box = document.createElement('textarea');
                box.value = cell.dataset.was;
                box.setAttribute('aria-label', grid.querySelectorAll('thead th')[cell.cellIndex].textContent);
                cell.textContent = '';
                cell.appendChild(box);
                box.focus();
                status.textContent = text.editing;
                box.addEventListener('keydown', e => {
                    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); cell.textContent = cell.dataset.was; focus(cell); }
                    else if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); e.stopPropagation(); save(cell, box.value); }
                    else e.stopPropagation();
                });
            }
            async function save(cell, value) {
                if (value === cell.dataset.was) { cell.textContent = value; focus(cell); return; }
                cell.classList.add('saving');
                const body = new FormData();
                body.append('_token', text.token);
                body.append('record', cell.dataset.record);
                body.append('field', cell.dataset.field);
                body.append('language', grid.dataset.language);
                body.append('was', cell.dataset.was);
                body.append('value', value);
                const r = await fetch(grid.dataset.cell, {method: 'POST', body, headers: {Accept: 'application/json'}, credentials: 'same-origin'});
                const answer = await r.json().catch(() => ({}));
                cell.classList.remove('saving');
                if (r.ok) { cell.dataset.was = value; cell.textContent = value; cell.classList.remove('conflict'); status.textContent = text.saved; focus(cell); return; }
                if (r.status === 409) { cell.dataset.was = answer.current; cell.textContent = answer.current; cell.classList.add('conflict'); }
                else cell.textContent = cell.dataset.was;
                status.textContent = answer.message || text.failed;
                focus(cell);
            }
            grid.addEventListener('click', e => { const cell = e.target.closest('td'); if (cell && !cell.querySelector('textarea')) focus(cell); });
            grid.addEventListener('dblclick', e => { const cell = e.target.closest('td'); if (cell && !cell.querySelector('textarea')) edit(cell); });
            grid.addEventListener('keydown', e => {
                const cell = e.target.closest('tbody th, tbody td');
                if (!cell || cell.querySelector('textarea')) return;
                const [r, c, rows] = where(cell);
                const move = {ArrowUp: [r - 1, c], ArrowDown: [r + 1, c], ArrowLeft: [r, c - 1], ArrowRight: [r, c + 1], Home: [r, 0], End: [r, rows[r].length - 1]}[e.key];
                if (e.ctrlKey && e.key === 'Home') { e.preventDefault(); focus(rows[0][0]); }
                else if (e.ctrlKey && e.key === 'End') { e.preventDefault(); focus(rows[rows.length - 1].at(-1)); }
                else if (move) { e.preventDefault(); focus(rows[move[0]]?.[move[1]]); }
                else if (cell.tagName === 'TH' && e.key === 'Enter') { cell.querySelector('a')?.click(); }
                else if (e.key === 'Enter' || e.key === 'F2') { e.preventDefault(); edit(cell); }
            });
        })();
    </script>
@endsection
