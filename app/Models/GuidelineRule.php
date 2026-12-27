<?php

// RelaRiC - a term of a reparative description guideline pack (roadmap 2, #72): its pattern, category, severity,
// explanation, alternatives, source, and where it is not flagged (inside quotation marks, or in a context it names).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['guideline_pack_id', 'rule_key', 'term', 'pattern', 'is_regex', 'case_sensitive', 'category', 'severity_id', 'explanation', 'alternatives', 'citation',
    'exempt_in_quotes', 'exempt_contexts', 'position'])]
class GuidelineRule extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['is_regex' => 'boolean', 'case_sensitive' => 'boolean', 'exempt_in_quotes' => 'boolean', 'alternatives' => 'array', 'exempt_contexts' => 'array', 'position' => 'integer'];
    }

    public function pack(): BelongsTo
    {
        return $this->belongsTo(GuidelinePack::class, 'guideline_pack_id');
    }

    public function severity(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'severity_id');
    }
}
