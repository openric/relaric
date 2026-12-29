<?php

// RelaRiC - a proposed term, label, note or mapping for a community vocabulary, with its decision; never deleted
// (openric/relaric#63).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'vocabulary_id', 'concept_id', 'kind_id', 'status_id', 'payload', 'proposed_by_id', 'decided_by_id', 'decided_at', 'decision_note', 'result_concept_id'])]
class VocabularyProposal extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['payload' => 'array', 'decided_at' => 'immutable_datetime'];
    }

    public function vocabulary(): BelongsTo
    {
        return $this->belongsTo(Vocabulary::class);
    }

    public function concept(): BelongsTo
    {
        return $this->belongsTo(Concept::class);
    }

    public function kind(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'kind_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'status_id');
    }

    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }
}
