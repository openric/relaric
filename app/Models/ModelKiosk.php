<?php

// RelaRiC - a 3D kiosk screen (openric/relaric#68, Heratio's object_3d_kiosk): its calibration, idle attract loop and
// presence time-out, and its playlist.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['institution_id', 'name', 'screen_width_cm', 'screen_height_cm', 'viewing_distance_cm', 'camera_fov_deg', 'attract_mode_id', 'item_seconds', 'presence_timeout_s', 'is_active', 'created_by_id'])]
class ModelKiosk extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['screen_width_cm' => 'float', 'screen_height_cm' => 'float', 'viewing_distance_cm' => 'float', 'camera_fov_deg' => 'float', 'item_seconds' => 'integer',
            'presence_timeout_s' => 'integer', 'is_active' => 'boolean'];
    }

    public function attractMode(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'attract_mode_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ModelKioskItem::class, 'kiosk_id')->orderBy('position');
    }
}
