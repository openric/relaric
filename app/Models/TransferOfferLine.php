<?php

// RelaRiC - one line of a transfer manifest and the archive's decision on it (openric/relaric#64, heratio#1855).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['source_item_id', 'source_size', 'source_quick_xor', 'source_metadata', 'offer_id', 'line_no', 'reference', 'title', 'date_range', 'extent', 'format', 'disposal_authority', 'schedule_code', 'access_restrictions', 'condition_note',
    'source_record_id', 'decision_id', 'reason_id', 'reason_note', 'decided_by_id', 'decided_at', 'department_answer', 'package_key', 'package_sha256', 'disposal_action_id',
    'return_note', 'record_resource_id'])]
class TransferOfferLine extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['line_no' => 'integer', 'decided_at' => 'immutable_datetime', 'source_size' => 'integer', 'source_metadata' => 'array'];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(TransferOffer::class, 'offer_id');
    }

    public function decision(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'decision_id');
    }

    public function reason(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'reason_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(RecordResource::class, 'source_record_id');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(RecordResource::class, 'record_resource_id');
    }

    public function disposal(): BelongsTo
    {
        return $this->belongsTo(DisposalAction::class, 'disposal_action_id');
    }

    /** The decision code (take, decline, query) or null while undecided. */
    public function choice(): ?string
    {
        return $this->decision?->notation;
    }
}
