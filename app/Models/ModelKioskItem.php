<?php

// RelaRiC - one 3D model or Gaussian splat on a kiosk's playlist (openric/relaric#68, Heratio's object_3d_kiosk_item).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['kiosk_id', 'instantiation_id', 'position'])]
class ModelKioskItem extends Model
{
    use HasUuids;

    public $timestamps = false;

    public function instantiation(): BelongsTo
    {
        return $this->belongsTo(Instantiation::class);
    }
}
