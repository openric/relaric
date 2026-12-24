<?php

// RelaRiC - a passkey or security key of an account (openric/relaric#41).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'name', 'credential_id', 'public_key', 'sign_count', 'relying_party', 'last_used_at'])]
#[Hidden(['public_key'])]
class Passkey extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['sign_count' => 'integer', 'last_used_at' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
