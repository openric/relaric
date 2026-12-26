{{-- RelaRiC - institution settings. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Settings'))
@section('content')
    <h1>{{ __('Settings') }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    <form method="post" action="{{ route('settings.update') }}" enctype="multipart/form-data">
        @csrf
        @if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif
        <label for="name">{{ __('Name of the institution') }}</label>
        <input id="name" name="name" required value="{{ old('name', $institution->name) }}">
        <label for="header_title">{{ __('Text in the header of every page') }}</label>
        <small id="header-help">{{ __('Leave empty to show ":name".', ['name' => config('app.name')]) }}</small>
        <input id="header_title" name="header_title" aria-describedby="header-help" value="{{ old('header_title', $institution->header_title) }}">
        <label for="logo">{{ __('Logo (PNG, JPEG or WebP, at most 1 MB)') }}</label>
        @if($institution->logo_path)<p><img src="{{ route('branding.logo') }}?v={{ md5($institution->logo_path) }}" alt="{{ __('Current logo') }}" style="max-height: 64px"></p>@endif
        <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp">
        @if($institution->logo_path)
            <label style="font-weight: normal"><input type="checkbox" name="remove_logo" value="1" style="width: auto"> {{ __('Remove the logo') }}</label>
        @endif
        <h2>{{ __('Public catalogue') }}</h2>
        <label for="catalogue_heading">{{ __('Heading on the catalogue\'s home page') }}</label>
        <small id="heading-help">{{ __('Empty: "The catalogue of" and the name of the institution.') }}</small>
        <input id="catalogue_heading" name="catalogue_heading" maxlength="255" aria-describedby="heading-help" value="{{ old('catalogue_heading', $institution->catalogue_heading) }}">
        <label for="catalogue_introduction">{{ __('Introduction on the catalogue\'s home page') }}</label>
        <small id="intro-help">{{ __('What the catalogue and the institution offer, shown first on the home page. Plain text: an empty line starts a new paragraph, and a web address becomes a link.') }}</small>
        <textarea id="catalogue_introduction" name="catalogue_introduction" rows="8" aria-describedby="intro-help">{{ old('catalogue_introduction', $institution->catalogue_introduction) }}</textarea>
        <input type="hidden" name="catalogue_show_counts" value="0">
        <label style="font-weight: normal"><input type="checkbox" name="catalogue_show_counts" value="1" @checked(old('catalogue_show_counts', $institution->catalogue_show_counts)) style="width: auto"> {{ __('Show the counts of what is published under the introduction') }}</label>
        <label for="catalogue_credits">{{ __('Credits for data reused from others') }}</label>
        <small id="credits-help">{{ __('Shown on the catalogue\'s home page. Many open-data licences require a credit with each reuse: give the author, the dataset, its version and date, and a link.') }}</small>
        <textarea id="catalogue_credits" name="catalogue_credits" rows="6" aria-describedby="credits-help">{{ old('catalogue_credits', $institution->catalogue_credits) }}</textarea>
        <label for="brand_colour">{{ __('Colour of the public catalogue') }}</label>
        <small id="colour-help">{{ __('The band at the top of the public catalogue\'s pages, behind white text, so choose a dark colour. Empty: the OpenRiC navy.') }}</small>
        <input id="brand_colour" name="brand_colour" type="color" value="{{ old('brand_colour', $institution->brand_colour ?? '#0f3e75') }}" aria-describedby="colour-help" style="width: 4rem; height: 2.6rem; padding: .2rem">
        <label for="footer_text">{{ __('Text in the footer') }}</label>
        <small id="footer-help">{{ __('Shown in the footer of every page: an address, contact details, opening hours. Plain text; a new line starts a new line. The footer\'s links are the static pages given a place in it, under Public site, Static pages.') }}</small>
        <textarea id="footer_text" name="footer_text" rows="4" aria-describedby="footer-help">{{ old('footer_text', $institution->footer_text) }}</textarea>
        @php($otherLanguages = array_values(array_diff(\App\Support\InterfaceLanguages::offered($institution), ['en'])))
        @if($otherLanguages !== [])
            <h3>{{ __('These texts in other languages') }}</h3>
            <p><small>{{ __('A visitor who chooses one of the interface languages below sees the heading, introduction, credits and footer text written for it; where one is empty, the text above is shown.') }}</small></p>
            @foreach($otherLanguages as $tag)
                <details @if(collect($institution->text_translations ?? [])->contains(fn ($byLanguage) => isset($byLanguage[$tag]))) open @endif>
                    <summary lang="{{ $tag }}">{{ \App\Support\InterfaceLanguages::name($tag) }}</summary>
                    @foreach(['catalogue_heading' => __('Heading on the catalogue\'s home page'), 'catalogue_introduction' => __('Introduction on the catalogue\'s home page'), 'catalogue_credits' => __('Credits for data reused from others'), 'footer_text' => __('Text in the footer')] as $field => $label)
                        <label for="t-{{ $tag }}-{{ $field }}">{{ $label }}</label>
                        @if($field === 'catalogue_heading')
                            <input id="t-{{ $tag }}-{{ $field }}" name="text_translations[{{ $tag }}][{{ $field }}]" lang="{{ $tag }}" maxlength="255" value="{{ old("text_translations.$tag.$field", $institution->text_translations[$field][$tag] ?? '') }}">
                        @else
                            <textarea id="t-{{ $tag }}-{{ $field }}" name="text_translations[{{ $tag }}][{{ $field }}]" lang="{{ $tag }}" rows="{{ $field === 'footer_text' ? 4 : 6 }}">{{ old("text_translations.$tag.$field", $institution->text_translations[$field][$tag] ?? '') }}</textarea>
                        @endif
                    @endforeach
                </details>
            @endforeach
        @endif
        <h2>{{ __('Images') }}</h2>
        <p><a href="{{ route('watermark.edit') }}">{{ __('Watermark on the reference copies of images') }}</a></p>
        <h2>{{ __('Users') }}</h2>
        <label style="font-weight: normal"><input type="hidden" name="registration_open" value="0"><input type="checkbox" name="registration_open" value="1" style="width: auto" @checked(old('registration_open', $institution->registration_open))> {{ __('Visitors may ask for an account; an administrator approves or rejects each request under Accounts') }}</label>
        <h2>{{ __('Currency') }}</h2>
        <label for="currency">{{ __('Currency') }}</label>
        @include('description._currency-select', ['id' => 'currency', 'name' => 'currency', 'value' => old('currency', $institution->currency)])
        <p><small>{{ __('Offered first wherever an amount is given: valuations, purchases, vendors, funding and reproductions. Amounts already kept stay in their own currency.') }}</small></p>
        <h2>{{ __('Interface languages') }}</h2>
        <p><small>{{ __('The languages people may choose for the screens of RelaRiC and the public catalogue. English is always offered; a string with no translation in a language is shown in English.') }}</small></p>
        @php($chosen = old('interface_languages', $institution->interface_languages ?? ['en']))
        @php($available = \App\Support\InterfaceLanguages::available())
        @php($complete = \App\Support\InterfaceLanguages::complete())
        @php($machine = collect($available)->mapWithKeys(fn ($tag) => [$tag => count(app(\App\Translation\InterfaceStrings::class)->unreviewed($institution->id, $tag))]))
        <input type="hidden" name="interface_languages[]" value="en">
<fieldset aria-describedby="languages-help"><legend>{{ __('Interface languages') }}</legend>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: .2rem 1rem">
            @foreach($available as $tag)
                <label style="font-weight: normal"><input type="checkbox" name="interface_languages[]" value="{{ $tag }}" style="width: auto" @checked($tag === 'en' || in_array($tag, $chosen, true)) @disabled($tag === 'en')> <span lang="{{ $tag }}">{{ \App\Support\InterfaceLanguages::name($tag) }}</span> ({{ $complete[$tag] }}%@if($machine[$tag] ?? 0), {{ __('partly by machine, not reviewed') }}@endif)</label>
            @endforeach
            </div>
        </fieldset>
        <small id="languages-help">{{ __('The percentage is how much of the interface is translated; the rest shows in English.') }} {{ __('Strings translated by machine and not yet reviewed are reviewed under Interface wording.') }}</small>
        @module('lenses')
        <h2>{{ __('Lenses') }}</h2>
        <p><small>{{ __('The most one run of a lens may gather. Empty: the ceiling shown. A visitor always gets less.') }}</small></p>
        @foreach(['nodes' => __('Entities'), 'edges' => __('Relations'), 'seconds' => __('Seconds')] as $key => $name)
            @php($most = config("workspace.lenses.ceiling.$key"))
            <label for="lens_{{ $key }}">{{ $name }} ({{ __('at most :count', ['count' => $most]) }})</label>
            <input id="lens_{{ $key }}" name="lens_limits[{{ $key }}]" type="number" min="1" max="{{ $most }}" value="{{ old("lens_limits.$key", $institution->lens_limits[$key] ?? '') }}">
        @endforeach
        @endmodule
        <h2>{{ __('Jurisdiction packs') }}</h2>
        <p><small>{{ __('The work a national archive or heritage law asks of the institution. A pack switched off leaves the menus; what it holds is kept.') }}</small></p>
        @php($packs = old('jurisdiction_packs', $institution->jurisdictionPacks->pluck('notation')->all()))
        <input type="hidden" name="jurisdiction_packs[]" value="">
        @foreach(\App\Models\Concept::choices(\App\Support\Vocab::BASE.'jurisdiction-pack/')->get() as $pack)
            <label style="font-weight: normal"><input type="checkbox" name="jurisdiction_packs[]" value="{{ $pack->notation }}" style="width: auto" @checked(in_array($pack->notation, $packs, true))> {{ $pack->label(\App\Support\Vocab::languages()) }}</label>
        @endforeach
        <p><small>{{ __('The persistent IRIs of records are built from :iri, which is set at installation and does not change.', ['iri' => $institution->base_iri]) }}</small></p>
        <button type="submit">{{ __('Save settings') }}</button>
    </form>
@endsection
