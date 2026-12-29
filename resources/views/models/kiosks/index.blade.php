{{-- RelaRiC - the institution's 3D kiosks (openric/relaric#68, after Heratio's kiosk/index, heratio#1858). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('3D kiosks'))
@section('content')
    <h1>{{ __('3D kiosks') }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    <p>{{ __('A kiosk is a screen in a reading room or exhibition that plays published 3D models and Gaussian splats in turn. With a webcam and the visitor\'s permission, the view follows their head so the object seems to stand in front of the screen. The camera picture stays in the browser: nothing is recorded, stored or sent. Without a camera, visitors use touch or a mouse.') }}</p>
    @if($kiosks->isEmpty())
        <p>{{ __('There are no kiosks yet.') }}</p>
    @else
        <table>
            <caption>{{ __('Kiosks') }}</caption>
            <thead><tr><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Screen') }}</th><th scope="col">{{ __('Objects') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Kiosk page') }}</th></tr></thead>
            <tbody>
                @foreach($kiosks as $k)
                    <tr>
                        <td><a href="{{ route('models.kiosks.edit', $k) }}">{{ $k->name }}</a></td>
                        <td>{{ __(':w x :h cm', ['w' => $k->screen_width_cm, 'h' => $k->screen_height_cm]) }}</td>
                        <td>{{ $k->items_count }}</td>
                        <td>{{ $k->is_active ? __('Active') : __('Not active') }}</td>
                        <td>@if($k->is_active)<a href="{{ route('discover.kiosks.show', $k) }}">{{ __('Open') }}</a>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    <h2>{{ __('New kiosk') }}</h2>
    @include('models.kiosks._form', ['kiosk' => $kiosk, 'action' => route('models.kiosks.store')])
@endsection
