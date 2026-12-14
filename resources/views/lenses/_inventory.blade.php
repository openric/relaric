{{-- OpenRiC Workspace - the units a lens selected as an inventory, to read or print (ADR 0028): the same result as its graph and table, with nothing run again. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($inventory = $shown->inventory())
<p>{{ __('A list of what this lens selected. It is not how the archive is arranged: the last column says where each unit is arranged.') }}</p>
@if($inventory['units'] === [])<p>{{ __('The lens selected no unit of description.') }}</p>@else
<div role="region" tabindex="0" aria-label="{{ __('Inventory') }}" style="overflow-x: auto">
<table style="min-width: 40rem; overflow-wrap: break-word">
    <caption style="text-align: left">{{ __('Inventory') }}</caption>
    <thead><tr><th scope="col">{{ __('Reference code') }}</th><th scope="col">{{ __('Title') }}</th><th scope="col">{{ __('Level') }}</th><th scope="col">{{ __('Dates') }}</th><th scope="col">{{ __('Extent') }}</th><th scope="col">{{ __('Arranged in') }}</th></tr></thead>
    <tbody>
    @foreach($inventory['units'] as $unit)
        <tr><td>{{ $unit['code'] }}</td>
            <th scope="row" style="text-transform: none; font-size: 1em; letter-spacing: 0">@if($unit['url'])<a href="{{ $unit['url'] }}">{{ $unit['title'] }}</a>@else{{ $unit['title'] }}@endif</th>
            <td>{{ $unit['level'] }}</td><td>{{ $unit['dates'] }}</td><td>{{ $unit['extent'] }}</td><td>{{ implode(' / ', $unit['within']) }}</td></tr>
    @endforeach
    </tbody>
</table>
</div>
@endif
@if($inventory['others'])<p>{{ trans_choice('{1} The lens also selected :count entity that is not a unit of description; the table has it.|[2,*] The lens also selected :count entities that are not units of description; the table has them.', $inventory['others']) }}</p>@endif
<p class="meta">{{ __('Made by the lens on :date, result :id, SHA-256 :sha.', ['date' => $execution->finished_at->timezone(config('workspace.timezone'))->format('Y-m-d H:i'), 'id' => $manifest['id'], 'sha' => $execution->result->sha256]) }}</p>
<p class="meta no-print">{{ __('Use your browser\'s print command; the menu is left out of the printout.') }}</p>
