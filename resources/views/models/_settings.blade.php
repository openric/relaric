{{-- RelaRiC - the settings of how a 3D model is shown, for one model or an institution's defaults (roadmap phase 21, after Heratio's ahg-3d-model). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{-- Needs $action, $own (the row kept, or null), $effective (what applies now) and $placements. --}}
@php($lang = \App\Support\Vocab::languages())
@php($yesNo = fn (string $field, string $label) => ['field' => $field, 'label' => $label])
<form method="post" action="{{ $action }}">@csrf
    @foreach([['auto_rotate', __('Turn by itself')], ['neutral_lighting', __('Even, neutral lighting')], ['ar_enabled', __('Offer augmented reality (on a phone or tablet)')], ['ar_fixed_scale', __('In augmented reality, keep its real size')]] as [$field, $label])
        <label for="s-{{ $field }}">{{ $label }}</label>
        <select id="s-{{ $field }}" name="{{ $field }}">
            <option value="" @selected($own?->$field === null)>{{ __('As the default (:value)', ['value' => $effective[$field] ? __('yes') : __('no')]) }}</option>
            <option value="1" @selected($own?->$field === true)>{{ __('Yes') }}</option>
            <option value="0" @selected($own?->$field === false)>{{ __('No') }}</option>
        </select>
    @endforeach
    @foreach([['rotation_speed', __('Turning speed, degrees a second'), 'number'], ['camera_orbit', __('Starting view (angle, height, distance), as 0deg 75deg 105%'), 'text'],
        ['min_camera_orbit', __('Closest view'), 'text'], ['max_camera_orbit', __('Farthest view'), 'text'], ['field_of_view', __('Field of view, as 30deg'), 'text'],
        ['exposure', __('Brightness (0 to 5)'), 'text'], ['shadow_intensity', __('Shadow (0 to 5)'), 'text'], ['shadow_softness', __('Softness of the shadow (0 to 1)'), 'text'],
        ['background_color', __('Background colour, as #f5f5f5'), 'text']] as [$field, $label, $type])
        <label for="s-{{ $field }}">{{ $label }}</label>
        <input id="s-{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field, $own?->$field) }}" placeholder="{{ $effective[$field] }}" maxlength="100">
    @endforeach
    <label for="s-ar_placement">{{ __('In augmented reality, place it') }}</label>
    <select id="s-ar_placement" name="ar_placement">
        <option value="">{{ __('As the default (:value)', ['value' => $placements->firstWhere('notation', $effective['ar_placement'])?->label($lang) ?? $effective['ar_placement']]) }}</option>
        @foreach($placements as $p)<option value="{{ $p->notation }}" @selected($own && $own->ar_placement_id === $p->id)>{{ $p->label($lang) }}</option>@endforeach
    </select>
    <fieldset><legend>{{ __('Presentation') }}</legend>
        <p class="meta">{{ __('Floating: no frame, the model rises and falls slowly and turns, with a shadow on the floor. Scroll-in: it comes forward as the reader scrolls to it. Readers who ask their device for less motion see it still, and floating models have a Pause motion button.') }}</p>
        @foreach([['presentation_mode', __('How the model is presented'), \App\Files\ModelViews::PRESENTATION_MODES], ['scroll_behaviour', __('How it moves in scroll-in'), \App\Files\ModelViews::SCROLL_BEHAVIOURS]] as [$field, $label, $scheme])
            @php($choices = \App\Models\Concept::choices($scheme)->get())
            <label for="s-{{ $field }}">{{ $label }}</label>
            <select id="s-{{ $field }}" name="{{ $field }}">
                <option value="">{{ __('As the default (:value)', ['value' => $choices->firstWhere('notation', $effective[$field])?->label($lang) ?? $effective[$field]]) }}</option>
                @foreach($choices as $c)<option value="{{ $c->notation }}" @selected($own && $own->{$field.'_id'} === $c->id)>{{ $c->label($lang) }}</option>@endforeach
            </select>
        @endforeach
        @foreach([['float_shadow', __('Floating: a shadow on the floor')], ['ar_qr_enabled', __('On a computer, offer a QR code that opens augmented reality on a phone')],
            ['xr_enabled', __('Offer View in headset (in a WebXR headset browser only)')]] as [$field, $label])
            <label for="s-{{ $field }}">{{ $label }}</label>
            <select id="s-{{ $field }}" name="{{ $field }}">
                <option value="" @selected($own?->$field === null)>{{ __('As the default (:value)', ['value' => $effective[$field] ? __('yes') : __('no')]) }}</option>
                <option value="1" @selected($own?->$field === true)>{{ __('Yes') }}</option>
                <option value="0" @selected($own?->$field === false)>{{ __('No') }}</option>
            </select>
        @endforeach
        @foreach([['float_height_px', __('Floating: how high it rises, in pixels (0 to 120)')], ['float_period_s', __('Floating: seconds for one rise and fall (2 to 30)')],
            ['float_rotation_dps', __('Floating: turning speed, degrees a second (0 to 90)')], ['float_shadow_strength', __('Floating: darkness of the shadow (0 to 1)')],
            ['scroll_start_scale', __('Scroll-in: size it starts at (0.2 to 1)')], ['xr_enlarge_factor', __('Headset: how many times life-size Enlarge makes it (1.5 to 20)')]] as [$field, $label])
            <label for="s-{{ $field }}">{{ $label }}</label>
            <input id="s-{{ $field }}" name="{{ $field }}" type="text" inputmode="decimal" value="{{ old($field, $own?->$field) }}" placeholder="{{ $effective[$field] }}" maxlength="10">
        @endforeach
    </fieldset>
    <fieldset><legend>{{ __('Window mode') }}</legend>
        <p class="meta">{{ __('Window mode shows the model full screen, and with the visitor\'s permission the camera follows their head so the object seems to stand in front of the screen. The camera picture stays in the browser: nothing is recorded, stored or sent. The screen sizes below are for the screen it is shown on.') }}</p>
        <label for="s-kiosk_window_enabled">{{ __('Offer window mode') }}</label>
        <select id="s-kiosk_window_enabled" name="kiosk_window_enabled">
            <option value="" @selected($own?->kiosk_window_enabled === null)>{{ __('As the default (:value)', ['value' => $effective['kiosk_window_enabled'] ? __('yes') : __('no')]) }}</option>
            <option value="1" @selected($own?->kiosk_window_enabled === true)>{{ __('Yes') }}</option>
            <option value="0" @selected($own?->kiosk_window_enabled === false)>{{ __('No') }}</option>
        </select>
        @foreach([['kiosk_screen_width_cm', __('Screen width in cm (10 to 1000)')], ['kiosk_screen_height_cm', __('Screen height in cm (10 to 1000)')],
            ['kiosk_distance_cm', __('Viewing distance in cm (20 to 500)')], ['kiosk_camera_fov_deg', __('Camera field of view in degrees (30 to 120)')],
            ['kiosk_presence_timeout_s', __('Seconds with nobody in front before tracking stops (3 to 120)')]] as [$field, $label])
            <label for="s-{{ $field }}">{{ $label }}</label>
            <input id="s-{{ $field }}" name="{{ $field }}" type="text" inputmode="decimal" value="{{ old($field, $own?->$field) }}" placeholder="{{ $effective[$field] }}" maxlength="10">
        @endforeach
    </fieldset>
    <button type="submit">{{ __('Save') }}</button>
</form>
