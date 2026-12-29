<?php

// RelaRiC - a legal hold on one request, one person's requests or a whole decision system, which blocks disposal (openric/relaric#60, after Heratio's ahg-decision-records).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'system_id', 'request_id', 'subject_ref', 'reason', 'placed_by_id', 'placed_at', 'released_by_id', 'released_at', 'release_reason'])]
class DecisionHold extends Model
{
    use Audited, HasUuids;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['placed_at' => 'immutable_datetime', 'released_at' => 'immutable_datetime'];
    }

    public function system(): BelongsTo
    {
        return $this->belongsTo(DecisionSystem::class, 'system_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(DecisionRequest::class, 'request_id');
    }

    public function placedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by_id');
    }
}
