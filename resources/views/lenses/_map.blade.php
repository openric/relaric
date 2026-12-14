{{-- OpenRiC Workspace - the places in a lens's result, on a map and as rows (ADR 0029): only coordinates the catalogue records for the place itself, and everything that could not be placed listed. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($where = $shown->places())
@php($pins = array_map(fn ($p) => ['label' => $p['label'], 'url' => $p['url'], 'at' => [$p['latitude'], $p['longitude']]], $where['points']))
<p>{{ __('A place is on the map where the catalogue records its coordinates. How something is related to a place is said beside it: it is not always where it was made.') }}</p>
@if($where['points'] !== [])
<link rel="stylesheet" href="{{ asset('vendor/leaflet/1.9.4/leaflet.min.css') }}">
<div id="lens-map" class="no-print" role="region" aria-label="{{ __('Map of the places; the table below gives the same') }}" style="height: 420px; border: 1px solid var(--line); border-radius: var(--radius); z-index: 0"></div>
<script src="{{ asset('vendor/leaflet/1.9.4/leaflet.min.js') }}"></script>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    (function () {
        const places = @json($pins);
        const map = L.map('lens-map').setView(places[0].at, 9);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; OpenStreetMap contributors'}).addTo(map);
        places.forEach(function (p) {
            const said = document.createElement(p.url ? 'a' : 'span'); said.textContent = p.label; if (p.url) { said.href = p.url; }
            L.circleMarker(p.at, {radius: 8}).addTo(map).bindPopup(said);
        });
        if (places.length > 1) { map.fitBounds(places.map(function (p) { return p.at; }), {padding: [30, 30], maxZoom: 14}); }
    })();
</script>
@endif
@if($where['points'] === [] && $where['bare'] === [])<p>{{ __('This result has no places. A lens has them when it follows a relation to a place, or asks for one.') }}</p>@else
<div role="region" tabindex="0" aria-label="{{ __('Places') }}" style="overflow-x: auto">
<table style="min-width: 40rem; overflow-wrap: break-word">
    <caption style="text-align: left">{{ __('Places') }}</caption>
    <thead><tr><th scope="col">{{ __('Place') }}</th><th scope="col">{{ __('Coordinates') }} (WGS 84)</th><th scope="col">{{ __('What is related to it, and how') }}</th></tr></thead>
    <tbody>
    @foreach([...$where['points'], ...$where['bare']] as $p)
        <tr><th scope="row" style="text-transform: none; font-size: 1em; letter-spacing: 0">@if($p['url'])<a href="{{ $p['url'] }}">{{ $p['label'] }}</a>@else{{ $p['label'] }}@endif</th>
            <td>{{ isset($p['latitude']) ? $p['latitude'].', '.$p['longitude'] : __('none recorded, so not on the map') }}</td><td>@foreach($p['related'] as $r){{ $r['phrase'] }}@if(! $loop->last)<br>@endif @endforeach</td></tr>
    @endforeach
    </tbody>
</table>
</div>
@endif
@if($where['unplaced'] !== [])
<h2>{{ trans_choice('{1} :count entity is related to no place in this result|[2,*] :count entities are related to no place in this result', count($where['unplaced'])) }}</h2>
<ul>@foreach($where['unplaced'] as $e)<li>@if($e['url'])<a href="{{ $e['url'] }}">{{ $e['label'] }}</a>@else{{ $e['label'] }}@endif</li>@endforeach</ul>
@endif
