<?php

// RelaRiC - a reparative description guideline pack (roadmap 2, #72): terms to look for in descriptions, in the
// MicroPasts guideline format that Heratio's packs share, with its own name, version, licence and categories.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['institution_id', 'name', 'version', 'description', 'licence', 'categories', 'is_active', 'imported_by_id'])]
class GuidelinePack extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['categories' => 'array', 'is_active' => 'boolean'];
    }

    public function rules(): HasMany
    {
        return $this->hasMany(GuidelineRule::class)->orderBy('position');
    }

    public function categoryLabel(string $key): string
    {
        return (string) ($this->categories[$key] ?? $key);
    }
}
