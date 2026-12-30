{{-- RelaRiC - the institution's depth maps (openric/relaric#67, after Heratio's depth admin index, heratio#1857). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@php($languages = \App\Support\Vocab::languages())
@section('title', __('Depth pop-out'))
@section('content')
    <h1>{{ __('Depth pop-out') }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <p>{{ __('A photograph shown with a sense of depth: the subject seems to stand out from its background as the reader moves the mouse or tilts the phone. Each depth map is made by a depth model through the AI gateway, in GPU hours (06:00 to 18:00), and kept beside the image. It is a computed effect, never part of the original.') }}
        <a href="{{ route('help.article', 'depth-pop-out-user-guide') }}">{{ __('Help') }}</a></p>
    <ul class="badges">
        <li class="badge">{{ __('Depth view on pages') }}: {{ $settings->depth_enabled ? __('on') : __('off') }}</li>
        <li class="badge">{{ __('Depth maps through AI') }}: {{ $settings->depth_ai_enabled ? __('on') : __('off') }}</li>
        @foreach($statuses as $s)<li class="badge">{{ $s->label($languages) }}: {{ $counts[$s->notation] ?? 0 }}</li>@endforeach
    </ul>
    <p><a href="{{ route('ai.index') }}#depth">{{ __('Depth settings') }}</a></p>
    @if(($counts['queued'] ?? 0) > 0)
        @if($night)<p role="status">{{ __('Outside GPU hours: the queue is kept and made from 06:00.') }}</p>
        @else<form method="post" action="{{ route('depth.process') }}">@csrf<button type="submit">{{ __('Make the queued depth maps now') }}</button></form>@endif
    @endif
    <form method="get" class="no-print">
        <label for="d-status">{{ __('Status') }}</label>
        <select id="d-status" name="status"><option value="">{{ __('Any') }}</option>@foreach($statuses as $s)<option value="{{ $s->notation }}" @selected(($filters['status'] ?? '') === $s->notation)>{{ $s->label($languages) }}</option>@endforeach</select>
        <label for="d-review">{{ __('Review') }}</label>
        <select id="d-review" name="review"><option value="">{{ __('Any') }}</option>@foreach($reviews as $r)<option value="{{ $r->notation }}" @selected(($filters['review'] ?? '') === $r->notation)>{{ $r->label($languages) }}</option>@endforeach</select>
        <button type="submit">{{ __('Show') }}</button>
    </form>
    @if($maps->isEmpty())
        <p>{{ __('No depth map yet. Queue an image from its page, or all the images of a unit from the unit\'s page.') }}</p>
    @else
        <table>
            <caption>{{ __('Depth maps') }}</caption>
            <thead><tr><th scope="col">{{ __('Image') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Review') }}</th><th scope="col">{{ __('Model') }}</th><th scope="col">{{ __('Note') }}</th></tr></thead>
            <tbody>
                @foreach($maps as $map)
                    <tr><th scope="row"><a href="{{ route('depth.show', $map->instantiation_id) }}">{{ $map->instantiation?->described('instantiation-title', $languages) ?? $map->instantiation?->record?->described('title', $languages) ?? __('Image') }}</a></th>
                        <td>{{ $map->status->label($languages) }}</td><td>{{ $map->review->label($languages) }}</td>
                        <td>{{ $map->manual ? __('Uploaded by hand') : ($map->model ? $map->model.' '.$map->model_version.' ('.$map->model_licence.')' : '') }}</td>
                        <td>{{ \Illuminate\Support\Str::limit((string) $map->error, 160) }}</td></tr>
                @endforeach
            </tbody>
        </table>
        {{ $maps->links() }}
    @endif
@endsection
