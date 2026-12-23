<?php

// RelaRiC - a bulk edit from the grid (roadmap 25c), kept so it can be undone; GridService writes and reads its changes.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['institution_id', 'user_id', 'operation', 'summary', 'undone_at'])]
class BulkEdit extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['undone_at' => 'datetime'];
    }
}
