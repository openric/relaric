{{-- RelaRiC - the links between the vendor pages (Heratio's ahg-vendor menu). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
<p><a href="{{ route('vendors.index') }}">{{ __('Vendor dashboard') }}</a> · <a href="{{ route('vendors.list') }}">{{ __('Vendors') }}</a> · <a href="{{ route('vendors.transactions') }}">{{ __('Transactions') }}</a>
    · <a href="{{ route('vendors.services') }}">{{ __('Service types') }}</a></p>
@if(auth()->user()->may('create', 'vendor') && ! request()->routeIs('vendors.create'))<p><a href="{{ route('vendors.create') }}" class="button">{{ __('Add a vendor') }}</a></p>@endif
