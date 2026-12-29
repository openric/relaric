<?php

// RelaRiC - setting up transfer offers: transferring bodies with their records officers and API key, and the
// destinations offers go to (openric/relaric#64, after Heratio's TransferSetupService, heratio#1855 v2.0.0-beta.7).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Transfers;

use App\Audit\AuditLog;
use App\Models\ApiKey;
use App\Models\Institution;
use App\Models\Repository;
use App\Models\TransferBody;
use App\Models\TransferDestination;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class TransferSetup
{
    public function saveBody(Institution $institution, array $data, User $actor, ?TransferBody $body = null): TransferBody
    {
        [$code, $name] = [trim((string) ($data['code'] ?? '')), trim((string) ($data['name'] ?? ''))];
        $errors = [];
        preg_match('/^[A-Za-z0-9._-]{1,50}$/', $code) || $errors['code'] = __('A code is 1 to 50 letters, digits, dots, dashes or underscores.');
        $name !== '' || $errors['name'] = __('Give the body its name.');
        if (TransferBody::where(['institution_id' => $institution->id, 'code' => $code])->when($body, fn ($q) => $q->whereKeyNot($body->id))->exists()) {
            $errors['code'] = __('Another transferring body has that code.');
        }
        $key = ($id = trim((string) ($data['api_key'] ?? ''))) === '' ? null : ApiKey::where('institution_id', $institution->id)->find($id);
        $id === '' || $key !== null || $errors['api_key'] = __('Choose one of the institution\'s API keys.');
        $officers = User::where('institution_id', $institution->id)->whereIn('id', array_filter((array) ($data['officers'] ?? [])))->pluck('id')->all();
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return AuditLog::actingAs($actor, function () use ($institution, $body, $code, $name, $data, $key, $officers) {
            $values = ['code' => $code, 'name' => mb_substr($name, 0, 500), 'jurisdiction' => mb_substr(trim((string) ($data['jurisdiction'] ?? '')), 0, 20) ?: null,
                'api_key_id' => $key?->id, 'is_active' => (bool) ($data['is_active'] ?? false)];
            $body ? $body->update($values) : $body = TransferBody::create($values + ['institution_id' => $institution->id]);
            $body->officers()->sync($officers);

            return $body;
        });
    }

    public function saveDestination(Institution $institution, array $data, User $actor, ?TransferDestination $destination = null): TransferDestination
    {
        [$code, $name] = [trim((string) ($data['code'] ?? '')), trim((string) ($data['name'] ?? ''))];
        $errors = [];
        preg_match('/^[A-Za-z0-9._-]{1,50}$/', $code) || $errors['code'] = __('A code is 1 to 50 letters, digits, dots, dashes or underscores.');
        $name !== '' || $errors['name'] = __('Give the destination its name.');
        $levels = TransferOffers::choices('transfer-destination-level');
        isset($levels[$data['level'] ?? '']) || $errors['level'] = __('Choose national, provincial or other.');
        if (TransferDestination::where(['institution_id' => $institution->id, 'code' => $code])->when($destination, fn ($q) => $q->whereKeyNot($destination->id))->exists()) {
            $errors['code'] = __('Another destination has that code.');
        }
        $repository = ($id = trim((string) ($data['repository'] ?? ''))) === '' ? null : Repository::where('institution_id', $institution->id)->whereNull('deleted_at')->find($id);
        $id === '' || $repository !== null || $errors['repository'] = __('Choose one of the institution\'s repositories.');
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return AuditLog::actingAs($actor, function () use ($institution, $destination, $code, $name, $data, $repository) {
            $values = ['code' => $code, 'name' => mb_substr($name, 0, 500), 'level_id' => TransferOffers::concept('transfer-destination-level', $data['level'])->id,
                'jurisdiction' => mb_substr(trim((string) ($data['jurisdiction'] ?? '')), 0, 20) ?: null, 'repository_id' => $repository?->id, 'is_active' => (bool) ($data['is_active'] ?? false)];

            return $destination ? tap($destination)->update($values) : TransferDestination::create($values + ['institution_id' => $institution->id]);
        });
    }
}
