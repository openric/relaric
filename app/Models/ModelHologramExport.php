<?php

// RelaRiC - one hologram export of a 3D model (openric/relaric#69, Heratio's object_3d_hologram_export, heratio#1859).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'instantiation_id', 'user_id', 'background_job_id', 'export_type_id', 'options', 'credit_line', 'storage_path', 'mime_type', 'size_bytes', 'properties', 'error'])]
class ModelHologramExport extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['options' => 'array', 'properties' => 'array', 'size_bytes' => 'integer'];
    }

    public function instantiation(): BelongsTo
    {
        return $this->belongsTo(Instantiation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(BackgroundJob::class, 'background_job_id');
    }

    public function exportType(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'export_type_id');
    }
}
