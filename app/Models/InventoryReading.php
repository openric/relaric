<?php

// OpenRiC Workspace - what one edition of a kept finding aid says of a unit, under one element of description, and where it says it (ADR 0028).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['inventory_edition_id', 'record_resource_id', 'element_id', 'language', 'value', 'locator', 'created_at'])]
class InventoryReading extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(InventoryEdition::class, 'inventory_edition_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(RecordResource::class, 'record_resource_id');
    }

    public function element(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'element_id');
    }
}
