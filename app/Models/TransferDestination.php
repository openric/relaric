<?php

// RelaRiC - where transfer offers go: a national, provincial or other archive, and the repository that holds what it
// takes on (openric/relaric#64, heratio#1855). Set up per jurisdiction; the workflow itself is jurisdiction-neutral.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'code', 'name', 'level_id', 'jurisdiction', 'repository_id', 'is_active'])]
class TransferDestination extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'level_id');
    }

    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }
}
