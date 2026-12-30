<?php

// RelaRiC - the depth map of an image, for the depth pop-out (openric/relaric#67, Heratio's ahg_depth_map, heratio#1857).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'instantiation_id', 'status_id', 'review_id', 'include_override', 'manual', 'storage_path', 'width', 'height', 'checksum', 'model',
    'model_version', 'model_licence', 'inference_id', 'error', 'attempts', 'batch', 'requested_by_id', 'reviewed_by_id', 'reviewed_at', 'generated_at'])]
class DepthMap extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['include_override' => 'boolean', 'manual' => 'boolean', 'width' => 'integer', 'height' => 'integer', 'attempts' => 'integer',
            'reviewed_at' => 'immutable_datetime', 'generated_at' => 'immutable_datetime'];
    }

    public function instantiation(): BelongsTo
    {
        return $this->belongsTo(Instantiation::class);
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'status_id');
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'review_id');
    }

    public function inference(): BelongsTo
    {
        return $this->belongsTo(AiInference::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function hasStatus(string $status): bool
    {
        return $this->status?->notation === $status;
    }
}
