<?php

// RelaRiC - one request a decision system received (openric/relaric#60, after Heratio's ahg-decision-records).
// Not audited: the subject reference names a person, and the audit log keeps what it is given for good.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['institution_id', 'system_id', 'request_ref', 'subject_ref', 'request_type', 'received_at', 'due_at', 'accession_id', 'handed_over_at'])]
class DecisionRequest extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['received_at' => 'immutable_datetime', 'due_at' => 'immutable_datetime', 'handed_over_at' => 'immutable_datetime'];
    }

    public function system(): BelongsTo
    {
        return $this->belongsTo(DecisionSystem::class, 'system_id');
    }

    public function record(): HasOne
    {
        return $this->hasOne(DecisionRecord::class, 'request_id');
    }

    public function accession(): BelongsTo
    {
        return $this->belongsTo(Accession::class);
    }
}
