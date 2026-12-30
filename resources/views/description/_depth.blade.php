{{-- RelaRiC - the Depth view of an image (openric/relaric#67, Heratio's ahg-depth _viewer, heratio#1857): a 2.5D parallax drawn
     from the image and its depth map, labelled as a computed effect, under the image viewer; the original stays above it and
     is what IIIF and downloads serve. Needs $instantiation, $imageUrl, $public and $title.
     Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $depthMaps = app(\App\Ai\DepthMaps::class);
    $depthReader = $public ? null : auth()->user();
    $depthMap = \App\Support\Modules::on('depth') ? $depthMaps->viewable($instantiation, $depthReader) : null;
    $depthStaff = ! $public && auth()->check() && \App\Support\Modules::on('depth') && auth()->user()->may('update', 'description', $instantiation->record);
@endphp
@if($depthMap)
    @php($depthId = 'depth-'.$instantiation->id)
    <div class="ahg-depth-panel no-print">
        <div class="viewer-modes" role="group" aria-label="{{ __('Depth view') }}">
            <button type="button" data-depth-mode="image" aria-pressed="true">{{ __('Image') }}</button>
            <button type="button" data-depth-mode="depth" aria-pressed="false" aria-controls="{{ $depthId }}">{{ __('Depth') }}</button>
        </div>
        <div class="ahg-depth-body" id="{{ $depthId }}" hidden>
            <figure class="ahg-depth-view" data-image="{{ $imageUrl }}" data-depth="{{ route($public ? 'discover.depth-map' : 'depth.map', $instantiation) }}"
                data-strength="{{ (int) ($depthMaps->settings($instantiation->institution_id)->depth_strength ?? 40) }}">
                <div class="ahg-depth-stage"><img class="ahg-depth-fallback" src="{{ $imageUrl }}" alt="{{ $title }}"></div>
                <figcaption class="meta"><span class="badge">{{ __('Computed effect') }}</span> {{ __('A visual effect computed from the image and a depth map. It is not part of the original.') }}</figcaption>
                <div class="ahg-depth-controls actions" hidden>
                    <button type="button" class="button-tertiary" data-depth-action="tilt" hidden>{{ __('Move with tilt') }}</button>
                    <button type="button" class="button-tertiary" data-depth-action="motion" aria-pressed="false"><span>{{ __('Allow motion') }}</span></button>
                    <button type="button" class="button-tertiary" data-depth-action="reset">{{ __('Centre') }}</button>
                </div>
                <p class="ahg-depth-status meta" role="status" aria-live="polite"
                   data-msg-reduced="{{ __('Motion is off because your device asks for reduced motion. Use Allow motion to move the picture.') }}"
                   data-msg-nowebgl="{{ __('This browser cannot draw the Depth view, so the original image is shown.') }}"
                   data-msg-keys="{{ __('Move the mouse over the picture, tilt your phone, or focus it and use the arrow keys.') }}"
                   data-msg-tiltdenied="{{ __('Tilt was not allowed. Use the mouse, touch or the arrow keys.') }}"
                   data-label="{{ __('Depth view of :title. Computed visual effect; arrow keys move the view.', ['title' => $title ?: __('this image')]) }}"
                   data-msg-stop="{{ __('Stop motion') }}" data-msg-allow="{{ __('Allow motion') }}"></p>
            </figure>
        </div>
    </div>
    @once
        <script src="{{ asset('vendor/openric/depth/depth-parallax.js') }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" defer></script>
        <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            .ahg-depth-stage { position: relative; overflow: hidden; border: 1px solid var(--line); border-radius: var(--radius); background: var(--surface); }
            .ahg-depth-stage img, .ahg-depth-stage canvas { display: block; width: 100%; height: auto; }
        </style>
    @endonce
@endif
@if($depthStaff)<p class="meta no-print"><a href="{{ route('depth.show', $instantiation) }}">{{ __('Depth pop-out for this image') }}</a></p>@endif
