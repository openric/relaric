{{-- RelaRiC - the tabs that hang at the left edge, after Heratio's feedback-tab: Favourites for who is signed in, Feedback for everyone, about the record on the page where there is one. On a narrow screen they stand in a row above the footer, so they never cover the text. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($about = request()->routeIs('discover.record', 'records.show') ? request()->route('record') : null)
<nav class="side-tabs no-print" aria-label="{{ __('Feedback and favourites') }}">
    @auth<a href="{{ route('favourites.index') }}" class="side-tab-favourites">{{ __('Favourites') }}</a>@endauth
    <a href="{{ route('feedback.create', $about ? ['record' => is_object($about) ? $about->id : $about] : []) }}">{{ __('Feedback') }}</a>
</nav>
