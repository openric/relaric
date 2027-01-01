<!doctype html>
{{-- RelaRiC - immersive headset mode (openric/relaric#70, after Heratio's presentation/xr, heratio#1860): a 3D model or Gaussian splat life-size in front of a visitor wearing a headset (immersive-vr, and immersive-ar where the browser offers it). The enter buttons appear only when the browser reports WebXR; anywhere else the page is an ordinary preview. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $d = $config['dimensions'];
    $cm = fn ($m) => $m === null ? '?' : rtrim(rtrim(number_format($m * 100, 1, '.', ''), '0'), '.');
    $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - {{ __('View in headset') }}</title>
    <style>
        html, body { margin: 0; height: 100%; overflow: hidden; background: #10373E; color: #F2EDE6; font: 16px/1.4 Arial, Helvetica, sans-serif; }
        #xr-stage { position: absolute; inset: 0; }
        #xr-stage canvas { display: block; width: 100%; height: 100%; touch-action: none; }
        #xr-panel { position: absolute; top: 0; inset-inline-start: 0; inset-inline-end: 0; z-index: 5; padding: .8rem 1rem; background: linear-gradient(rgba(0,0,0,.6), rgba(0,0,0,0)); }
        #xr-panel h1 { font-size: 1.2rem; margin: 0 0 .25rem; color: #E1B34F; }
        #xr-panel p { margin: .2rem 0; }
        .xr-controls { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-top: .5rem; }
        .xr-btn { background: #10373E; color: #F2EDE6; border: 1px solid #E1B34F; border-radius: .4rem; padding: .5rem 1rem; font: inherit; cursor: pointer; text-decoration: none; }
        .xr-btn:focus-visible, .xr-controls input:focus-visible { outline: 3px solid #E1B34F; outline-offset: 2px; }
        #xr-help { position: absolute; bottom: 0; inset-inline-start: 0; inset-inline-end: 0; margin: 0; padding: .6rem 1rem; font-size: .9rem; background: linear-gradient(rgba(0,0,0,0), rgba(0,0,0,.6)); }
        [hidden] { display: none !important; }
    </style>
</head>
<body>
    <div id="xr-stage" role="img" aria-label="{{ $title }}"></div>
    <section id="xr-panel" data-config="{{ json_encode($config) }}">
        <h1>{{ $title }}</h1>
        @if($d)
            <p>{{ __('Shown life-size from its recorded extent: :w x :h x :d cm (width x height x depth).', ['w' => $cm($d['w']), 'h' => $cm($d['h']), 'd' => $cm($d['d'])]) }}
                <small>({{ $d['source'] === 'instantiation' ? __('from the carrier extent') : __('from the extent and medium of the record') }})</small></p>
        @else
            <p>{{ __('No size is recorded in its extent, so it is shown at the scale stored in the model file.') }}</p>
        @endif
        <div class="xr-controls">
            <button type="button" class="xr-btn" id="xr-enter-vr" hidden>{{ __('Enter headset view') }}</button>
            <button type="button" class="xr-btn" id="xr-enter-ar" hidden>{{ __('Enter mixed reality') }}</button>
            <label><input type="checkbox" id="xr-enlarge"> {{ __('Enlarge (:times times life-size)', ['times' => rtrim(rtrim(number_format($config['enlarge'], 1, '.', ''), '0'), '.')]) }}</label>
            @if(count($config['hotspots']))<label><input type="checkbox" id="xr-labels" checked> {{ __('Show annotations') }}</label>@endif
            <a class="xr-btn" href="{{ $back }}">{{ __('Back to the record') }}</a>
        </div>
        <p id="xr-unsupported" hidden>{{ __('This browser cannot open a headset view. Open this page in the browser of a WebXR headset, such as Meta Quest or Apple Vision Pro.') }}</p>
        <p id="xr-status" role="status" aria-live="polite"></p>
    </section>
    <p id="xr-help">{{ __('In the headset: walk around the object. Hold the trigger (or pinch) to grab and turn it; grab with both hands to resize; press the grip button to switch between life-size and enlarged; push the thumbstick to spin it; press A or X to show or hide annotations.') }}</p>
    <script type="importmap" nonce="{{ $nonce }}">{"imports": {"three": @json(asset('vendor/three/0.160.0/three.module.js')), "three/addons/": @json(asset('vendor/three/0.160.0/addons').'/'), "@mkkellogg/gaussian-splats-3d": @json(asset('vendor/gaussian-splats-3d/0.4.7/gaussian-splats-3d.module.js'))}}</script>
    <script type="module" src="{{ asset('vendor/openric/model3d/xr.js') }}" nonce="{{ $nonce }}"></script>
</body>
</html>
