{{-- RelaRiC - the languages the descriptions are written in, and the machine translations waiting for review (openric/relaric#61).
     Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Translation coverage'))
@section('content')
    <h1>{{ __('Translation coverage') }}</h1>
    <p>{{ __('How many of the institution\'s :total units of description have text in each language, and how many machine translations of their elements wait in the review queue or were accepted. A language the AI gateway does not translate is marked; its descriptions are still found by search in their own words.', ['total' => $total]) }}</p>
    @if($languages->isEmpty())
        <p role="status">{{ __('No unit of description has text yet.') }}</p>
    @else
        <table>
            <caption>{{ __('Languages of description') }}</caption>
            <thead><tr><th scope="col">{{ __('Language') }}</th><th scope="col">{{ __('Units described') }}</th><th scope="col">{{ __('Translations waiting for review') }}</th><th scope="col">{{ __('Translations accepted') }}</th><th scope="col">{{ __('The AI gateway translates it') }}</th></tr></thead>
            <tbody>
                @foreach($languages as $code)
                    <tr><th scope="row">{{ \App\Description\IsoCodes::name('language', $code) }} ({{ $code }})</th>
                        <td>{{ $described[$code] ?? 0 }}</td><td>{{ $waiting[$code] ?? 0 }}</td><td>{{ $accepted[$code] ?? 0 }}</td>
                        <td>{{ in_array(\App\Ai\CrossLanguage::base($code), $targets, true) ? __('Yes') : __('No') }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @if(auth()->user()->mayAnywhere('review-proposals', 'description'))<p><a href="{{ route('proposals.index') }}">{{ __('Open the review queue') }}</a></p>@endif
@endsection
