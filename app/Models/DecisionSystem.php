<?php

// RelaRiC - a decision system an institution registers: one application of another body that screens, approves or refuses (openric/relaric#60, after Heratio's ahg-decision-records).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['institution_id', 'code', 'name', 'operator_name', 'description', 'authority', 'decision_period_days', 'disposal_class_id', 'record_resource_id', 'api_key_id', 'is_active', 'created_by_id'])]
class DecisionSystem extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'decision_period_days' => 'integer'];
    }

    public function disposalClass(): BelongsTo
    {
        return $this->belongsTo(DisposalClass::class);
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(RecordResource::class, 'record_resource_id');
    }

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(DecisionRequest::class, 'system_id');
    }
}
