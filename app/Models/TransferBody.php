<?php

// RelaRiC - a transferring body: a department that offers its records to the archive (openric/relaric#64,
// heratio#1855). Its authority record is the donor of the accessions its transfers become; its records officers act
// for it on this installation, and an API key bound to it lets its own system submit offers.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['institution_id', 'code', 'name', 'agent_id', 'jurisdiction', 'api_key_id', 'is_active'])]
class TransferBody extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }

    public function officers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'transfer_body_officers', 'body_id', 'user_id');
    }
}
