<?php

// RelaRiC - a discrepancy found on receipt of a transfer: selected but missing, received but not selected, or a
// failed checksum, with how it was resolved (openric/relaric#64, heratio#1855).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['offer_id', 'line_id', 'reference', 'kind_id', 'expected_sha256', 'received_sha256', 'resolution', 'resolved_by_id', 'resolved_at', 'created_at'])]
class TransferReceiptIssue extends Model
{
    use Audited, HasUuids;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['resolved_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function kind(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'kind_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(TransferOfferLine::class, 'line_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_id');
    }
}
