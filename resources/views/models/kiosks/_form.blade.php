{{-- RelaRiC - a 3D kiosk's set-up fields (openric/relaric#68, after Heratio's kiosk forms, heratio#1858). Needs $kiosk (a ModelKiosk, or the array of starting values), $attractModes and $action. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    $lang = \App\Support\Vocab::languages();
    $value = fn ($field) => old($field, is_array($kiosk) ? $kiosk[$field] : $kiosk->$field);
    $attract = old('attract_mode', is_array($kiosk) ? $kiosk['attract_mode'] : $kiosk->attractMode?->notation);
@endphp
<form method="post" action="{{ $action }}">
    @csrf
    <label for="k-name">{{ __('Name') }}</label>
    <input id="k-name" name="name" type="text" maxlength="191" required value="{{ $value('name') }}">
    <fieldset><legend>{{ __('Calibration') }}</legend>
        <p class="meta">{{ __('Measure the visible picture of the screen, and how far from it a visitor usually stands. The camera field of view is in the webcam\'s specification; 60 degrees suits most.') }}</p>
        @foreach([['screen_width_cm', __('Screen width in cm (10 to 1000)')], ['screen_height_cm', __('Screen height in cm (10 to 1000)')],
            ['viewing_distance_cm', __('Viewing distance in cm (20 to 500)')], ['camera_fov_deg', __('Camera field of view in degrees (30 to 120)')]] as [$field, $label])
            <label for="k-{{ $field }}">{{ $label }}</label>
            <input id="k-{{ $field }}" name="{{ $field }}" type="text" inputmode="decimal" maxlength="10" required value="{{ $value($field) }}">
        @endforeach
    </fieldset>
    <fieldset><legend>{{ __('When nobody is in front of it') }}</legend>
        <label for="k-attract_mode">{{ __('Idle attract loop') }}</label>
        <select id="k-attract_mode" name="attract_mode">
            @foreach($attractModes as $c)<option value="{{ $c->notation }}" @selected($attract === $c->notation)>{{ $c->label($lang) }}</option>@endforeach
        </select>
        <label for="k-item_seconds">{{ __('Seconds for each object (5 to 600)') }}</label>
        <input id="k-item_seconds" name="item_seconds" type="text" inputmode="numeric" maxlength="4" required value="{{ $value('item_seconds') }}">
        <label for="k-presence_timeout_s">{{ __('Seconds with nobody in front before tracking stops (3 to 120)') }}</label>
        <input id="k-presence_timeout_s" name="presence_timeout_s" type="text" inputmode="numeric" maxlength="4" required value="{{ $value('presence_timeout_s') }}">
    </fieldset>
    <input type="hidden" name="is_active" value="0">
    <label><input type="checkbox" name="is_active" value="1" @checked($value('is_active'))> {{ __('Active: the kiosk page can be opened') }}</label>
    <button type="submit">{{ __('Save') }}</button>
</form>
