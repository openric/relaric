{{-- RelaRiC - the signed-in account's own profile (Heratio's user profile). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{-- Needs $account, $contact (?ContactPoint) and $languages (all it may translate into, from roles and its own). --}}
@extends('layouts.app')
@section('title', __('Profile'))
@section('content')
    <h1>{{ $account->name }}</h1>
    <p>{{ $account->email }}</p>
    <p><a href="{{ route('account.edit') }}">{{ __('Edit profile') }}</a> · <a href="{{ route('password.edit') }}">{{ __('Change password') }}</a> · <a href="{{ route('two-factor.show') }}">{{ __('Two-factor sign-in') }}</a> · <a href="{{ route('account.access') }}">{{ __('What you may do') }}</a> · <a href="{{ route('account.api-keys') }}">{{ __('API keys') }}</a></p>

    <h2>{{ __('Your roles') }}</h2>
    @forelse($account->roles as $role)<p style="margin: .2rem 0">{{ $role->name() }}</p>@empty<p>{{ __('None of your own.') }}</p>@endforelse
    @php($offered = \App\Support\InterfaceLanguages::offered(auth()->user()->institution))
    @if(count($offered) > 1)
        <h2>{{ __('Your language') }}</h2>
        <form method="post" action="{{ route('language') }}">@csrf<input type="hidden" name="redirect_to" value="{{ route('account.profile', [], false) }}">
            <label for="your-language">{{ __('RelaRiC opens in this language whenever you sign in') }}</label>
            @include('description._language-select', ['id' => 'your-language', 'name' => 'lang', 'value' => auth()->user()->interface_language ?? app()->getLocale(), 'only' => $offered]) <button type="submit">{{ __('Save') }}</button></form>
    @endif
    <h2>{{ __('Languages you may translate into') }}</h2>
    <p>{{ $languages ? implode(', ', $languages) : 'None.' }}</p>

    <h2>{{ __('Contact details') }}</h2>
    @if($contact && collect(\App\Models\ContactPoint::FIELDS)->contains(fn ($f) => filled($contact->$f)))
        <dl>
            @foreach(['title' => 'Title', 'contact_person' => 'Contact person', 'street_address' => 'Street address', 'city' => 'City', 'region' => 'Region', 'postal_code' => 'Postal code', 'country_code' => 'Country', 'telephone' => 'Telephone', 'cellphone' => 'Cellphone', 'fax' => 'Fax', 'email' => 'Email', 'website' => 'Website'] as $field => $label)
                @if(filled($contact->$field))<dt>{{ __($label) }}</dt><dd>{{ $contact->$field }}</dd>@endif
            @endforeach
        </dl>
    @else
        <p>{{ __('None given yet.') }}</p>
    @endif

    {{-- Staff notices on WhatsApp (5 November 2026), where the installation has switched them on. --}}
    @if(\App\Mail\WhatsApp::enabled() && \App\Mail\WhatsApp::isStaff($account))
    <h2 id="whatsapp">{{ __('WhatsApp') }}</h2>
    @if(session('whatsapp'))<p role="status">{{ session('whatsapp') }}</p>@endif
    @error('whatsapp_number')<p class="error" role="alert">{{ $message }}</p>@enderror
    <form method="post" action="{{ route('account.whatsapp') }}">@csrf
        <p>{{ __('The notices RelaRiC mails you can also come to WhatsApp, as a short message with a link. Mail still comes as before.') }}</p>
        <p><label for="wa-number">{{ __('Your WhatsApp number') }}</label> <input id="wa-number" name="whatsapp_number" type="tel" maxlength="32" value="{{ old('whatsapp_number', $account->whatsapp_number) }}" placeholder="082 123 4567"></p>
        <p><label><input type="checkbox" name="whatsapp_notices" value="1" @checked($account->whatsapp_notices)> {{ __('Send my notices to WhatsApp too') }}</label></p>
        <button type="submit">{{ __('Save') }}</button>
    </form>
    @endif
@endsection
