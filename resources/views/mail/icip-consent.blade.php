{{-- OpenRiC Workspace - IcipConsentMail body (openric/workspace#19). Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems. SPDX-License-Identifier: AGPL-3.0-or-later --}}
@php($record = \App\Relations\EntityKinds::label($consent->record))
@php($community = \App\Relations\EntityKinds::label($consent->community))
<p>{{ __('Dear :name,', ['name' => $recipient->name]) }}</p>
<p>@if($event === 'ending'){{ __('The consent of :community to :record ends on :date. From the next day the record is withheld from the public, unless the consent is renewed.', ['community' => $community, 'record' => $record, 'date' => $consent->ends_on->format('Y-m-d')]) }}
@else{{ __('The consent of :community to :record ended on :date. The record is withheld from the public until the consent is renewed.', ['community' => $community, 'record' => $record, 'date' => $consent->ends_on->format('Y-m-d')]) }}@endif</p>
<p><a href="{{ route('records.show', $consent->record) }}#icip-consent">{{ __('Open the record') }}</a></p>
<p>{{ __('Regards,') }}<br>{{ $recipient->institution->name }}</p>
