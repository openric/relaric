{{-- OpenRiC Workspace - the finding aids kept as evidence that speak of a unit, and what they say that its description does not (ADR 0028). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($said = app(\App\Description\Inventories::class)->of($record, auth()->user()))
@if($said['inventories']->isNotEmpty())
    @php($name = fn ($unit) => \App\Relations\EntityKinds::label($unit, [app()->getLocale(), 'en']))
    <h2 id="finding-aids">{{ __('In the finding aids') }} @include('description._ric', ['term' => 'rico:isOrWasDescribedBy'])</h2>
    <p>{{ __('Read from') }}: @foreach($said['inventories'] as $inventory)<a href="{{ route('records.show', $inventory) }}">{{ $name($inventory) }}</a>@if(! $loop->last); @endif @endforeach</p>
    @if($said['differ']->isNotEmpty())
        <p>{{ __('Here a finding aid says something else than the description above. Both are kept.') }}</p>
        <div role="region" tabindex="0" aria-label="{{ __('What the finding aids say') }}" style="overflow-x: auto">
        <table>
            <thead><tr><th scope="col">{{ __('Field') }}</th><th scope="col">{{ __('What it says') }}</th><th scope="col">{{ __('Finding aid') }}</th>@if($canUpdate)<th scope="col">{{ __('Actions') }}</th>@endif</tr></thead>
            <tbody>
            @foreach($said['differ'] as $reading)
                @php($field = $reading->element->label(\App\Support\Vocab::languages()))
                <tr><th scope="row" style="text-transform: none; font-size: 1em; letter-spacing: 0">{{ $field }}</th>
                    <td lang="{{ $reading->language }}" style="white-space: pre-line">{{ $reading->value }}</td>
                    <td>{{ $name($reading->edition->record) }}<br><span class="meta">{{ $reading->locator }}; {{ __('read on :date', ['date' => $reading->edition->created_at->timezone(config('workspace.timezone'))->format('Y-m-d')]) }}</span></td>
                    @if($canUpdate)<td><form method="post" action="{{ route('records.take-reading', [$record, $reading]) }}">@csrf<button type="submit" class="button-secondary" aria-label="{{ __('Use this: :field', ['field' => $field]) }}">{{ __('Use this') }}</button></form></td>@endif</tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endif
@endif
