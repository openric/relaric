<?php

// RelaRiC - a source an institution imports from, named as its imports name it, perhaps kept read-only here
// (openric/relaric#83).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['institution_id', 'name', 'read_only', 'changed_by_id'])]
class ImportSource extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['read_only' => 'boolean'];
    }
}
