<?php

// OpenRiC Workspace - record, change and remove a community's consent to a record (openric/workspace#19), after Heratio's
// ICIP consent screens. Who may change a record may record its consent.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Models\IcipConsent;
use App\Models\RecordResource;
use App\Rights\IcipConsents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class IcipConsentController extends Controller
{
    public function __construct(private IcipConsents $consents) {}

    public function store(Request $request, RecordResource $record): RedirectResponse
    {
        return $this->save($request, $record);
    }

    public function update(Request $request, RecordResource $record, IcipConsent $consent): RedirectResponse
    {
        return $this->save($request, $record, $consent);
    }

    public function destroy(Request $request, RecordResource $record, IcipConsent $consent): RedirectResponse
    {
        $this->may($request, $record, $consent);
        $this->consents->remove($consent, $request->user());

        return back()->with('status', __('Removed.'));
    }

    private function save(Request $request, RecordResource $record, ?IcipConsent $consent = null): RedirectResponse
    {
        $this->may($request, $record, $consent);
        $data = $request->validate(['community_id' => ['required', 'uuid'], 'status' => ['required', 'string'], 'granted_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'], 'note' => ['nullable', 'string', 'max:5000']]);
        try {
            $this->consents->record($record, $data, $request->user(), $consent);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['icip_consent' => $e->getMessage()]);
        }

        return back()->with('status', __('Saved.'));
    }

    private function may(Request $request, RecordResource $record, ?IcipConsent $consent = null): void
    {
        abort_unless($record->institution_id === $request->user()->institution_id && $record->deleted_at === null && ($consent === null || $consent->record_resource_id === $record->id), 404);
        abort_unless($request->user()->may('update', 'description', $record), 403);
    }
}
