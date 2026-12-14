{{-- OpenRiC Workspace - the dates in a lens's result, in order, as rows with a bar beside each (ADR 0029). The rows say it all; the bars are for the eye. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($time = $shown->timeline())
@if($time['rows'] === [])<p>{{ __('Nothing in this result has a date.') }}</p>@else
<p>{{ __('Every date as it is recorded, the earliest first. A dashed bar is a date that is not certain, or has only one end recorded.') }}</p>
<div role="region" tabindex="0" aria-label="{{ __('Timeline') }}" style="overflow-x: auto">
<table style="min-width: 44rem; overflow-wrap: break-word">
    <caption style="text-align: left">{{ __('Timeline') }}@if($time['span']), {{ __('from :from to :to', ['from' => $time['span'][0], 'to' => $time['span'][1]]) }}@endif</caption>
    <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Which date') }}</th><th scope="col">{{ __('Of what') }}</th><th scope="col" aria-hidden="true" style="width: 35%"></th></tr></thead>
    <tbody>
    @foreach($time['rows'] as $row)
        <tr><td>{{ $row['when'] }}@if($row['uncertain']) <span class="meta">({{ __('not certain') }})</span>@endif</td><td>{{ $row['what'] }}</td>
            <th scope="row" style="text-transform: none; font-size: 1em; letter-spacing: 0">@if($row['url'])<a href="{{ $row['url'] }}">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endif @if($row['context'])<span class="meta">({{ __('context') }})</span>@endif</th>
            <td aria-hidden="true"><span style="display: block; position: relative; height: 0.9rem">@if($row['left'] !== null)<span style="position: absolute; left: {{ $row['left'] }}%; width: {{ min(100 - $row['left'], $row['width']) }}%; height: 100%; box-sizing: border-box; border: 1px {{ $row['uncertain'] ? 'dashed' : 'solid' }} currentColor; @unless($row['uncertain']) background: currentColor; @endunless"></span>@endif</span></td></tr>
    @endforeach
    </tbody>
</table>
</div>
@endif
@if($time['undated'] !== [])
<h2>{{ trans_choice('{1} :count entity has no date recorded|[2,*] :count entities have no date recorded', count($time['undated'])) }}</h2>
<ul>@foreach($time['undated'] as $e)<li>@if($e['url'])<a href="{{ $e['url'] }}">{{ $e['label'] }}</a>@else{{ $e['label'] }}@endif</li>@endforeach</ul>
@endif
@if($time['relations'])<p class="meta">{{ trans_choice('{1} :count relation has no date recorded; the table has it.|[2,*] :count relations have no date recorded; the table has them.', $time['relations']) }}</p>@endif
