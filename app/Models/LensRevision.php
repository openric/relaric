<?php

// OpenRiC Workspace - one numbered revision of a lens (ADR 0026), never changed once kept.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['lens_definition_id', 'number', 'definition', 'created_by_id', 'created_at'])]
class LensRevision extends Model
{
    use Audited, HasUuids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['number' => 'integer', 'definition' => 'array', 'created_at' => 'immutable_datetime'];
    }

    public function lens(): BelongsTo
    {
        return $this->belongsTo(LensDefinition::class, 'lens_definition_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
