<?php

// OpenRiC Workspace - one run of a lens (ADR 0026), failed ones too: which revision, under whose read rights, within which limits, and how far it came.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['institution_id', 'lens_definition_id', 'lens_revision_id', 'user_id', 'is_public', 'status_id', 'limits', 'audit_seq', 'error_code', 'started_at', 'finished_at', 'created_at'])]
class LensExecution extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['is_public' => 'boolean', 'limits' => 'array', 'audit_seq' => 'integer', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function lens(): BelongsTo
    {
        return $this->belongsTo(LensDefinition::class, 'lens_definition_id');
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(LensRevision::class, 'lens_revision_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'status_id');
    }

    public function result(): HasOne
    {
        return $this->hasOne(LensResult::class);
    }
}
