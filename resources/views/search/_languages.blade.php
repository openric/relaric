{{-- RelaRiC - search in other languages too, by machine translation through the AI gateway (openric/relaric#61). Needs $institutionId; inside the search form. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@if(\App\Support\Modules::on('cross-language') && app(\App\Ai\Gateway::class)->available($institutionId))
    <label class="search-languages" style="margin: 0; font-weight: normal; white-space: nowrap"><input type="checkbox" name="other_languages" value="1" @checked(request()->boolean('other_languages'))> {{ __('In other languages too') }}</label>
@endif
