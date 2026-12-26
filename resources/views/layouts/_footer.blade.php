{{-- RelaRiC - the footer of every page, public and staff (phase 26): the institution and its own text (Settings), the static pages it gives a place in the footer (Public site, Static pages), help and accessibility, the open data, the standards the software works with, and the version it runs. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($footerOf = $institution ?? \App\Models\Institution::current())
<footer class="site-footer no-print">
    <div class="site-footer-inner">
        <section aria-label="{{ $footerOf?->headerTitle() ?? config('app.name') }}">
            <p class="site-footer-name">{{ $footerOf?->headerTitle() ?? config('app.name') }}</p>
            @if($footerOf?->text('footer_text'))<p style="white-space: pre-line">{{ $footerOf->text('footer_text') }}</p>@endif
        </section>
        <nav aria-label="{{ __('About the institution') }}">
            <ul>
                @if($footerOf)
                    @foreach(app(\App\Site\StaticPages::class)->footer($footerOf) as $sitePage)
                        <li><a href="{{ \Illuminate\Support\Facades\Route::has('site.'.$sitePage->slug) ? route('site.'.$sitePage->slug) : route('site.page', $sitePage->slug) }}">{{ $sitePage->translation(\App\Support\Vocab::languages())?->title }}</a></li>
                    @endforeach
                    @if(\App\Support\Modules::on('articles') && app(\App\Site\Articles::class)->published($footerOf)->exists())<li><a href="{{ route('site.articles-public') }}">{{ __('Articles') }}</a></li>@endif
                @endif
                <li><a href="{{ route('help.index') }}">{{ __('Help') }}</a></li>
                <li><a href="{{ route('accessibility.statement') }}">{{ __('Accessibility') }}</a></li>
            </ul>
        </nav>
        <nav aria-label="{{ __('Open data') }}">
            <ul>
                <li><a href="{{ route('api.service') }}">{{ __('OpenRiC API') }}</a></li>
                <li><a href="{{ route('api.oai') }}?verb=Identify">OAI-PMH</a></li>
                @if(\App\Federation\TripleStore::configured())<li><a href="{{ route('discover.explore') }}">{{ __('Explore the graph') }}</a></li>@endif
            </ul>
        </nav>
        {{-- The theme, kept in this browser by the script in layouts._style; hidden until that script runs, since it does nothing without it. --}}
        <div class="theme-choice" hidden>
            <label for="workspace-theme" style="margin-top: 0">{{ __('Theme') }}</label>
            <select id="workspace-theme" data-theme-choice style="width: auto; max-width: 100%">
                <option value="auto">{{ __('Automatic (as the device)') }}</option>
                <option value="light">{{ __('Light') }}</option>
                <option value="dark">{{ __('Dark') }}</option>
            </select>
        </div>
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">(function () { var s = document.getElementById("workspace-theme"); if (s && window.workspaceTheme) { s.value = window.workspaceTheme(); s.parentNode.hidden = false; } })();</script>
    </div>
    <div class="site-footer-base">
        <p>{!! __('Described in RiC (Records in Contexts). The data is open through the :api and :oai.', ['api' => '<a href="'.e(route('api.service')).'">'.e(__('OpenRiC API')).'</a>', 'oai' => '<a href="'.e(route('api.oai')).'?verb=Identify">OAI-PMH</a>']) !!}</p>
        <p><strong>{{ __('Works with') }}:</strong> <span lang="en" translate="no">RiC-O 1.1 · ISAD(G) · ISAAR(CPF) · ISDIAH · ISDF · DACS · RAD · EAD · EAC-CPF · MODS · Dublin Core · CAAIS · METS · PREMIS · BagIt · OCFL · SKOS · JSON-LD · IIIF · OAI-PMH 2.0 · SPARQL</span></p>
        <p>@if($footerOf)© {{ now()->year }} {{ $footerOf->name }} · @endif<a href="{{ route('help.index') }}">{{ __('Help') }}</a>@if($footerOf && ($contactPage = app(\App\Site\StaticPages::class)->find($footerOf, 'contact'))) · <a href="{{ route('site.page', 'contact') }}">{{ $contactPage->translation(\App\Support\Vocab::languages())?->title }}</a>@endif · <a href="{{ route('sitemap') }}">{{ __('Sitemap') }}</a>
            · {!! __('Powered by :software', ['software' => '<a href="https://www.relaric.com/">RelaRiC</a> '.e(trim((string) @file_get_contents(base_path('VERSION'))))]) !!}</p>
    </div>
</footer>
