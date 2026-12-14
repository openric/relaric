<?php

// OpenRiC Workspace - a photograph in a condition report, kept by the file store (ADR 0030).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['condition_report_id', 'type_id', 'caption', 'original_name', 'storage_path', 'mime_type', 'size_bytes', 'sha256', 'scanned_with', 'scanned_at', 'uploaded_by_id'])]
class ConditionPhoto extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['scanned_at' => 'immutable_datetime'];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ConditionReport::class, 'condition_report_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'type_id');
    }
}
