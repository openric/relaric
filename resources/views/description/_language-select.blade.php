{{-- RelaRiC - choose the language of a text by name; its BCP 47 tag is what is sent. $id, $name and $value are given; $optional allows no language, $empty is what that choice says, $multiple allows several (separated by commas in $value), $describedby names a hint, $skip languages to leave out and $only the ones to offer. A value that is not listed stays. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php
    [$named, $others] = \App\Support\InterfaceLanguages::choices();
    if (isset($only)) {
        [$named, $others] = [array_combine($only, array_map(fn ($tag) => $named[$tag] ?? $others[$tag] ?? $tag, $only)), []];
    }
    [$named, $others] = [array_diff_key($named, array_flip($skip ?? [])), array_diff_key($others, array_flip($skip ?? []))];
    $multiple ??= false;
    $optional ??= $multiple;
    $chosen = array_values(array_filter($multiple ? preg_split('/\s*,\s*/', (string) $value) : [(string) $value], fn ($tag) => $tag !== ''));
@endphp
<select @isset($id)id="{{ $id }}"@endisset name="{{ $name }}{{ $multiple ? '[]' : '' }}" @if($multiple)multiple size="8" @elseif(! $optional)required @endif @isset($describedby)aria-describedby="{{ $describedby }}"@endisset>
    @if(! $multiple && ($optional || ! $chosen))<option value="">{{ $empty ?? ($optional ? __('Not set') : __('Choose a language')) }}</option>@endif
    @foreach($chosen as $tag)@unless(isset($named[$tag]) || isset($others[$tag]))<option value="{{ $tag }}" selected>{{ $tag }}</option>@endunless @endforeach
    @foreach($named as $tag => $label)<option value="{{ $tag }}" @selected(in_array((string) $tag, $chosen, true))>{{ $label }} ({{ $tag }})</option>@endforeach
    @if($others)<optgroup label="{{ __('Other languages') }}">@foreach($others as $tag => $label)<option value="{{ $tag }}" @selected(in_array((string) $tag, $chosen, true))>{{ $label }} ({{ $tag }})</option>@endforeach</optgroup>@endif
</select>
