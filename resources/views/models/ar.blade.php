<!doctype html>
{{-- RelaRiC - the page the "View in your room" QR code opens on a phone (openric/relaric#66, after Heratio's presentation/ar-landing): it tries to open augmented reality at once; a browser that insists on a tap gets one large button. Scene Viewer (Android) or WebXR, whichever the phone has, chosen by model-viewer. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($title = $instantiation->described('instantiation-title', \App\Support\Vocab::languages()) ?? __('3D model'))
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - {{ __('View in your room') }}</title>
    <style>html,body{margin:0;font:16px/1.4 Arial,Helvetica,sans-serif;background:#F2EDE6;color:#262626}header{padding:.75rem 1rem}h1{font-size:1.1rem;margin:0}model-viewer{width:100%;height:65vh;background:#fff}.ar-open{display:block;width:calc(100% - 2rem);margin:1rem;padding:1rem;font-size:1.1rem;font-weight:700;border:0;border-radius:.5rem;background:#10373E;color:#fff;cursor:pointer}.ar-open:focus-visible{outline:3px solid #E1B34F;outline-offset:2px}p{margin:0 1rem 1rem}a{color:#653332}</style>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">self.ModelViewerElement = {dracoDecoderLocation: @json(asset('vendor/model-viewer/draco').'/'), ktx2TranscoderLocation: @json(asset('vendor/model-viewer/basis').'/')};</script>
    <script type="module" src="{{ asset('vendor/model-viewer/model-viewer.min.js') }}"></script>
</head>
<body>
    <header><h1>{{ $title }}</h1></header>
    <model-viewer id="ar-model" src="{{ route('discover.file', $model) }}" alt="{{ $title }}" camera-controls touch-action="pan-y" shadow-intensity="1"
        ar ar-modes="webxr scene-viewer" ar-placement="{{ $settings['ar_placement'] }}" ar-scale="{{ $settings['ar_fixed_scale'] ? 'fixed' : 'auto' }}">
        <button slot="ar-button" class="ar-open" type="button">{{ __('Open in your room') }}</button>
    </model-viewer>
    <p id="ar-note" hidden>{{ __('This phone or browser cannot open augmented reality for this model. You can still turn it with your finger.') }}</p>
    <p><a href="{{ route('discover.record', $instantiation->record_resource_id) }}">{{ __('Back to the record') }}</a> - {{ $institution->name }}</p>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        (function () {
            var mv = document.getElementById('ar-model'), tried = false;
            mv.addEventListener('load', function () {
                if (!mv.canActivateAR) { document.getElementById('ar-note').hidden = false; return; }
                if (tried) { return; }
                tried = true;
                // Straight into AR; a browser that only allows it after a tap already shows the large button.
                try { mv.activateAR(); } catch (e) {}
            });
        })();
    </script>
</body>
</html>
