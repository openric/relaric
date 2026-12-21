{{-- RelaRiC - choose the currency of an amount; its ISO 4217 code is what is sent. $id and $name are given; $value is the amount's own currency, else the institution's stands ready; $required asks for one. A currency that is not in the list stays when it is the value. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($chosen = (string) (($value ?? null) ?: \App\Support\Currency::default()))
@php($offered = \App\Support\Currency::choices())
<select id="{{ $id }}" name="{{ $name }}" @if($required ?? false)required @endif>
    <option value="">{{ __('Choose a currency') }}</option>
    @if($chosen !== '' && ! $offered->contains('notation', $chosen))<option value="{{ $chosen }}" selected>{{ $chosen }}</option>@endif
    @foreach($offered as $c)<option value="{{ $c->notation }}" @selected($c->notation === $chosen)>{{ $c->label(\App\Support\Vocab::languages()) }}</option>@endforeach
</select>
