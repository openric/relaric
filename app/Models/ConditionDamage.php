<?php

// OpenRiC Workspace - damage a condition report found: what, where, how bad, and whether it needs treatment (ADR 0030).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['condition_report_id', 'type_id', 'severity_id', 'location', 'dimensions', 'description', 'treatment_required', 'treatment_notes'])]
class ConditionDamage extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['treatment_required' => 'boolean'];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ConditionReport::class, 'condition_report_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'type_id');
    }

    public function severity(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'severity_id');
    }
}
