<?php

// RelaRiC - one decision a decision system made, as captured, with its classified outcome (openric/relaric#60, after Heratio's ahg-decision-records).
// Not audited: its content is the record itself, and disposing of it must leave no copy in the audit log.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['id', 'institution_id', 'system_id', 'request_id', 'outcome_class_id', 'outcome_code', 'decided_at', 'human_involved', 'ruleset_version', 'model_version',
    'config_version', 'content', 'content_sha256', 'disposal_class_id', 'retention_until', 'disposed_at', 'disposed_by_id', 'disposal_reason'])]
class DecisionRecord extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime', 'human_involved' => 'boolean', 'retention_until' => 'immutable_date', 'disposed_at' => 'immutable_datetime'];
    }

    public function system(): BelongsTo
    {
        return $this->belongsTo(DecisionSystem::class, 'system_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(DecisionRequest::class, 'request_id');
    }

    public function outcomeClass(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'outcome_class_id');
    }

    public function disposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disposed_by_id');
    }

    /** The record as captured, or null once disposed of. */
    public function captured(): ?array
    {
        return $this->content === null ? null : json_decode($this->content, true);
    }
}
