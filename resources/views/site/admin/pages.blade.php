{{-- RelaRiC - the institution's static pages (Heratio's static page browse; roadmap phase 20a). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@extends('layouts.app')
@section('title', __('Static pages'))
@section('content')
    <h1>{{ __('Static pages') }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    <p>{{ __('Pages of the public site that are not part of the catalogue, written in Markdown in each language. A page with a place in the footer is linked from the foot of every page.') }}</p>
    <p><a href="{{ route('site.pages.create') }}" class="button">{{ __('New page') }}</a></p>
    @php($missing = $starters->except($pages->pluck('slug')->all()))
    @if($missing->isNotEmpty())<h2>{{ __('Pages most institutions need') }}</h2>
        <p>{{ __('Each opens with a text to start from; nothing is public until you save it.') }}</p>
        <ul>@foreach($missing as $slug => $title)<li><a href="{{ route('site.pages.create', ['slug' => $slug]) }}">{{ $title }}</a></li>@endforeach</ul>
        <h2>{{ __('Your pages') }}</h2>@endif
    <table><thead><tr><th scope="col">{{ __('Address') }}</th><th scope="col">{{ __('Title') }}</th><th scope="col">{{ __('Languages') }}</th><th scope="col">{{ __('Changed') }}</th><th scope="col">{{ __('Actions') }}</th></tr></thead>
        <tbody>@forelse($pages as $p)<tr><td>@php($own = \Illuminate\Support\Facades\Route::has('site.'.$p->slug))<a href="{{ $own ? route('site.'.$p->slug) : route('site.page', $p->slug) }}">/{{ $own ? '' : 'pages/' }}{{ $p->slug }}</a></td>
            <td><a href="{{ route('site.pages.edit', $p) }}">{{ $p->translation(\App\Support\Vocab::languages())?->title }}</a></td>
            <td>@foreach($p->translations as $t)<a href="{{ route('site.pages.edit', [$p, 'language' => $t->language]) }}">{{ $t->language }}</a> @endforeach</td><td>{{ $p->updated_at->format('Y-m-d') }}</td>
            <td><div class="actions" style="margin: 0"><a href="{{ route('site.pages.edit', $p) }}" class="button-secondary">{{ __('Edit') }}</a><form method="post" action="{{ route('site.pages.destroy', $p) }}" style="margin: 0" data-confirm="{{ __('Delete this page in every language?') }}">@csrf @method('DELETE')<button type="submit" class="button-secondary button-danger" style="margin: 0">{{ __('Delete') }}</button></form></div></td></tr>
        @empty<tr><td colspan="5">{{ __('None yet.') }}</td></tr>@endforelse</tbody></table>
@endsection
