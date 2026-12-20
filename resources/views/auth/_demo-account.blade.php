{{-- RelaRiC - a demonstration's public account, where a visitor cannot miss it: what it is, its e-mail and password, and one button that signs in with it. Nothing on an installation without one. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@if(config('workspace.demo_account.email') && config('workspace.demo_account.password'))
    @guest
        <section class="demo-account" aria-labelledby="demo-account-title">
            <div>
                <h2 id="demo-account-title">{{ __('Try it as a member of staff') }}</h2>
                <p>{{ __('An administrator of the demonstration, whose changes are undone every second Sunday.') }}</p>
                <dl><div><dt>{{ __('Email') }}</dt><dd><code>{{ config('workspace.demo_account.email') }}</code></dd></div><div><dt>{{ __('Password') }}</dt><dd><code>{{ config('workspace.demo_account.password') }}</code></dd></div></dl>
            </div>
            <form method="post" action="{{ route('sign-in') }}">
                @csrf
                <input type="hidden" name="email" value="{{ config('workspace.demo_account.email') }}">
                <input type="hidden" name="password" value="{{ config('workspace.demo_account.password') }}">
                <button type="submit">{{ __('Log in to the demonstration') }}</button>
            </form>
        </section>
    @endguest
@endif
