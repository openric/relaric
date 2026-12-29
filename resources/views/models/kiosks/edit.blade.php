{{-- RelaRiC - one 3D kiosk: its set-up and playlist (openric/relaric#68, after Heratio's kiosk/edit, heratio#1858). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', $kiosk->name)
@section('content')
    @php($languages = \App\Support\Vocab::languages())
    <p><a href="{{ route('models.kiosks.index') }}">{{ __('3D kiosks') }}</a></p>
    <h1>{{ $kiosk->name }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
    @if($kiosk->is_active)
        <p>{{ __('Open this address full screen in the kiosk\'s browser:') }} <a href="{{ route('discover.kiosks.show', $kiosk) }}">{{ route('discover.kiosks.show', $kiosk) }}</a></p>
    @endif
    <h2>{{ __('Playlist') }}</h2>
    <p class="meta">{{ __('Only published objects are played. An object that is withdrawn or made private leaves the kiosk at once and comes back if it is published again.') }}</p>
    @if($items->isEmpty())
        <p>{{ __('The playlist is empty.') }}</p>
    @else
        <ol>
            @foreach($items as $item)
                <li>
                    {{ $item->instantiation?->described('instantiation-title', $languages) ?? __('3D model') }}
                    @foreach([['up', __('Move up')], ['down', __('Move down')]] as [$direction, $label])
                        <form method="post" action="{{ route('models.kiosks.items.move', [$kiosk, $item]) }}" style="display: inline">@csrf<input type="hidden" name="direction" value="{{ $direction }}"><button type="submit" class="secondary">{{ $label }}</button></form>
                    @endforeach
                    <form method="post" action="{{ route('models.kiosks.items.destroy', [$kiosk, $item]) }}" style="display: inline">@csrf<button type="submit" class="secondary">{{ __('Remove') }}</button></form>
                </li>
            @endforeach
        </ol>
    @endif
    @if($candidates->isNotEmpty())
        <form method="post" action="{{ route('models.kiosks.items.store', $kiosk) }}">
            @csrf
            <label for="k-add">{{ __('Add a 3D model or Gaussian splat') }}</label>
            <select id="k-add" name="instantiation">
                @foreach($candidates as $c)<option value="{{ $c->id }}">{{ $c->described('instantiation-title', $languages) ?? __('3D model') }}</option>@endforeach
            </select>
            <button type="submit">{{ __('Add') }}</button>
        </form>
    @endif
    <h2>{{ __('Set-up') }}</h2>
    @include('models.kiosks._form', ['kiosk' => $kiosk, 'action' => route('models.kiosks.update', $kiosk)])
    <form method="post" action="{{ route('models.kiosks.destroy', $kiosk) }}">@csrf<button type="submit" class="danger">{{ __('Delete this kiosk') }}</button></form>
@endsection
