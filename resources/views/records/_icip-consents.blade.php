{{-- OpenRiC Workspace - a community's consent to a record (openric/workspace#19), after Heratio's ICIP consent panel: which community, where it stands, from when to when. The consent recorded last decides; once it no longer stands the record is under the "community consent ended" embargo. Staff only. Needs: $record, $canUpdate. Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($consents = app(\App\Rights\IcipConsents::class)->of($record))
@php($lang = \App\Support\Vocab::languages())
@php($statuses = \App\Models\Concept::choices(\App\Rights\IcipConsents::STATUSES)->get())
@php($communities = $canUpdate ? \App\Models\Agent::choices($record->institution_id, $lang) : [])
<section id="icip-consent">
    <h2>{{ __('Community consent') }} @include('description._ric', ['term' => null])</h2>
    @error('icip_consent')<p class="error" role="alert">{{ $message }}</p>@enderror
    @php($from = app(\App\Rights\IcipConsents::class)->withheldFrom($record))
    @if($consents->isNotEmpty())<p class="meta">@if($from === null){{ __('The consent stands.') }}@else{{ __('Withheld from the public from :date by the "community consent ended" embargo, until a consent that stands is recorded.', ['date' => $from]) }}@endif</p>@endif
    @forelse($consents as $c)
        <section style="border-top: 1px solid var(--line); padding: .3rem 0">
            <p><strong>{{ \App\Relations\EntityKinds::label($c->community) }}</strong> · {{ $c->status->label($lang) }}
                @if($c->granted_on || $c->ends_on) · {{ __(':from to :to', ['from' => $c->granted_on?->format('Y-m-d') ?? '?', 'to' => $c->ends_on?->format('Y-m-d') ?? __('no end date')]) }}@endif
                @if($loop->first && $consents->count() > 1) <span class="meta">({{ __('recorded last; this one decides') }})</span>@endif
                @if($c->note)<br><small style="white-space: pre-line">{{ $c->note }}</small>@endif</p>
            @if($canUpdate)
                <details><summary>{{ __('Change or remove it') }}</summary>
                    <form method="post" action="{{ route('records.icip-consents.update', [$record, $c]) }}">@csrf @include('records._icip-consent-fields', ['c' => $c, 'p' => 'icip'.$loop->index])<button type="submit">{{ __('Save') }}</button></form>
                    <form method="post" action="{{ route('records.icip-consents.destroy', [$record, $c]) }}">@csrf<button type="submit">{{ __('Remove') }}</button></form>
                </details>
            @endif
        </section>
    @empty<p>{{ __('No community consent recorded.') }}</p>@endforelse
    @if($canUpdate)
        <details><summary>{{ __('Record a community\'s consent') }}</summary>
            <form method="post" action="{{ route('records.icip-consents.store', $record) }}">@csrf @include('records._icip-consent-fields', ['c' => null, 'p' => 'icip-new'])<button type="submit">{{ __('Record') }}</button></form>
        </details>
    @endif
</section>
