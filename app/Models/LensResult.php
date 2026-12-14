<?php

// OpenRiC Workspace - what one run of a lens found (ADR 0026): its manifest of IRIs and the SHA-256 of the manifest's canonical JSON (RFC 8785), never changed once kept. It holds no description, name or text of an entity.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Crypto\JcsEncoder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['lens_execution_id', 'manifest', 'sha256', 'created_at'])]
class LensResult extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['manifest' => 'array', 'created_at' => 'immutable_datetime'];
    }

    public function execution(): BelongsTo
    {
        return $this->belongsTo(LensExecution::class, 'lens_execution_id');
    }

    /** Is the manifest still the one that was kept? That says nothing of whether the catalogue is the same. */
    public function intact(): bool
    {
        return hash_equals($this->sha256, hash('sha256', JcsEncoder::encode($this->manifest)));
    }
}
