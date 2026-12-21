{{-- RelaRiC - the vendors, found by name, code or registration and filtered (Heratio's ahg-vendor list). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Vendors'))
@section('content')
    @php($lang = \App\Support\Vocab::languages())
    <h1>{{ __('Vendors') }}</h1>
    @include('vendors._nav')
    @if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    <form method="get" action="{{ route('vendors.list') }}" style="display: flex; gap: .75rem; flex-wrap: wrap; align-items: end">
        <div><label for="q" style="margin-top: 0">{{ __('Name, code or registration') }}</label><input id="q" name="q" value="{{ $q }}" maxlength="200"></div>
        @foreach(['status' => [$statuses, __('Status')], 'type' => [$types, __('Type')], 'service' => [$services, __('Service')]] as $field => [$options, $label])
            <div><label for="{{ $field }}" style="margin-top: 0">{{ $label }}</label><select id="{{ $field }}" name="{{ $field }}" style="font: inherit; padding: .5rem"><option value="">{{ __('Any') }}</option>
                @foreach($options as $o)<option value="{{ $o->notation }}" @selected(request($field) === $o->notation)>{{ $o->label($lang) }}</option>@endforeach</select></div>
        @endforeach
        <label><input type="checkbox" name="insured" value="1" @checked(request()->boolean('insured'))> {{ __('Insured now') }}</label>
        <label><input type="checkbox" name="preferred" value="1" @checked(request()->boolean('preferred'))> {{ __('Preferred') }}</label>
        <button type="submit" style="margin-top: 0">{{ __('Search') }}</button>
    </form>
    @include('vendors._vendors', ['none' => __('No vendor matches.')])
@endsection
