{{-- RelaRiC - one image's depth pop-out: preview, review, queue and upload (openric/relaric#67, after Heratio's depth admin show, heratio#1857). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@php
    $languages = \App\Support\Vocab::languages();
    $title = $instantiation->described('instantiation-title', $languages) ?? $instantiation->record->described('title', $languages) ?? __('Image');
@endphp
@section('title', __('Depth pop-out').' - '.$title)
@section('content')
    <p><a href="{{ route('records.show', $instantiation->record_resource_id) }}">{{ __('Back to the record') }}</a> · <a href="{{ route('depth.index') }}">{{ __('All depth maps') }}</a></p>
    <h1>{{ __('Depth pop-out') }}: {{ $title }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    @if(! $image)
        <p role="status">{{ __('It has no image.') }}</p>
    @else
        <dl class="summary">
            <div><dt>{{ __('Status') }}</dt><dd>{{ $map?->status->label($languages) ?? __('No depth map') }}</dd></div>
            @if($map)<div><dt>{{ __('Review') }}</dt><dd>{{ $map->review->label($languages) }}</dd></div>@endif
            <div><dt>{{ __('Shown to readers') }}</dt><dd>{{ $shown ? __('Yes') : __('No') }}</dd></div>
            @if($map?->manual)<div><dt>{{ __('Model') }}</dt><dd>{{ __('Uploaded by hand') }}</dd></div>
            @elseif($map?->model)<div><dt>{{ __('Model') }}</dt><dd>{{ $map->model }} {{ $map->model_version }} ({{ $map->model_licence }})</dd></div>@endif
            @if($map?->inference_id)<div><dt>{{ __('Inference') }}</dt><dd><a href="{{ route('ai.inference', $map->inference_id) }}">{{ __('The receipt of the call') }}</a></dd></div>@endif
        </dl>
        @if($excluded)<p role="status">{{ $excluded }} {{ __('The Depth view is not offered for it unless you include it.') }}</p>@endif
        @if($map?->error)<p role="status">{{ $map->error }}</p>@endif
        @if($preview)
            <h2>{{ __('Preview') }}</h2>
            <figure class="ahg-depth-view" data-image="{{ route('files.show', $image) }}" data-depth="{{ route('depth.map', [$instantiation, 'preview' => 1]) }}" data-strength="{{ (int) ($settings->depth_strength ?? 40) }}">
                <div class="ahg-depth-stage"><img class="ahg-depth-fallback" src="{{ route('files.show', $image) }}" alt="{{ $title }}"></div>
                <figcaption class="meta"><span class="badge">{{ __('Computed effect') }}</span> {{ __('A visual effect computed from the image and a depth map. It is not part of the original.') }}</figcaption>
                <div class="ahg-depth-controls actions" hidden>
                    <button type="button" class="button-tertiary" data-depth-action="tilt" hidden>{{ __('Move with tilt') }}</button>
                    <button type="button" class="button-tertiary" data-depth-action="motion" aria-pressed="false"><span>{{ __('Allow motion') }}</span></button>
                    <button type="button" class="button-tertiary" data-depth-action="reset">{{ __('Centre') }}</button>
                </div>
                <p class="ahg-depth-status meta" role="status" aria-live="polite" data-msg-reduced="{{ __('Motion is off because your device asks for reduced motion. Use Allow motion to move the picture.') }}"
                   data-msg-nowebgl="{{ __('This browser cannot draw the Depth view, so the original image is shown.') }}" data-msg-keys="{{ __('Move the mouse over the picture, tilt your phone, or focus it and use the arrow keys.') }}"
                   data-msg-tiltdenied="{{ __('Tilt was not allowed. Use the mouse, touch or the arrow keys.') }}" data-label="{{ __('Depth view of :title. Computed visual effect; arrow keys move the view.', ['title' => $title]) }}"
                   data-msg-stop="{{ __('Stop motion') }}" data-msg-allow="{{ __('Allow motion') }}"></p>
            </figure>
            <script src="{{ asset('vendor/openric/depth/depth-parallax.js') }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" defer></script>
            <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">.ahg-depth-stage { position: relative; overflow: hidden; border: 1px solid var(--line); border-radius: var(--radius); max-width: 40rem; } .ahg-depth-stage img, .ahg-depth-stage canvas { display: block; width: 100%; height: auto; }</style>
        @endif
        <h2>{{ __('Decide') }}</h2>
        <div class="actions">
            @if($map?->hasStatus('ready'))
                @foreach(['accept' => __('Accept: show the Depth view'), 'switch-off' => __('Switch the effect off'), 'reset' => __('Back to waiting for review')] as $action => $label)
                    <form method="post" action="{{ route('depth.review', $map) }}">@csrf<input type="hidden" name="action" value="{{ $action }}"><button type="submit" class="button-secondary">{{ $label }}</button></form>
                @endforeach
            @endif
            @if($map)
                <form method="post" action="{{ route('depth.review', $map) }}">@csrf<input type="hidden" name="action" value="{{ $map->include_override ? 'exclude' : 'include' }}"><button type="submit" class="button-tertiary">{{ $map->include_override ? __('Exclude it again') : __('Include it although it looks like a document') }}</button></form>
            @endif
            <form method="post" action="{{ route('depth.queue', $instantiation) }}">@csrf<button type="submit" class="button-secondary">{{ $map?->hasStatus('ready') ? __('Make it again through AI') : __('Queue it for a depth map') }}</button></form>
            @if($map)<form method="post" action="{{ route('depth.destroy', $map) }}">@csrf<button type="submit" class="button-danger">{{ __('Delete the depth map') }}</button></form>@endif
        </div>
        @if($refusal)<p class="meta">{{ __('It cannot be sent to the gateway now:') }} {{ $refusal }}</p>@endif
        <h2>{{ __('Upload a depth map') }}</h2>
        <form method="post" action="{{ route('depth.upload', $instantiation) }}" enctype="multipart/form-data">@csrf
            <p class="meta">{{ __('A greyscale image the same shape as the photograph, light for near and dark for far, made elsewhere or drawn by hand. It is shown without review.') }}</p>
            <label for="d-upload">{{ __('Depth map (PNG or JPEG, at most 10 MB)') }}</label><input id="d-upload" type="file" name="depth_map" accept="image/png,image/jpeg" required>
            <button type="submit">{{ __('Upload') }}</button>
        </form>
    @endif
@endsection
