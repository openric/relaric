<?php

// OpenRiC Workspace - one examination of the condition of a unit of description or of one of its instantiations: an activity that concerns it, with who examined it, when, why, how sound it was and what is advised (ADR 0030).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['institution_id', 'iri', 'record_resource_id', 'instantiation_id', 'examined_on', 'examiner', 'entered_by_id', 'context_id', 'grade_id', 'priority_id', 'summary', 'recommendations', 'environment_notes', 'handling_notes', 'display_notes', 'storage_notes', 'next_check_on', 'deleted_at'])]
class ConditionReport extends Model
{
    use Audited, HasUuids;

    /** The URL path segment of its persistent IRI: {base IRI}/condition-report/{UUID}. */
    public const IRI_SEGMENT = 'condition-report';

    protected function casts(): array
    {
        return ['examined_on' => 'immutable_date', 'next_check_on' => 'immutable_date', 'deleted_at' => 'immutable_datetime'];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(RecordResource::class, 'record_resource_id');
    }

    public function instantiation(): BelongsTo
    {
        return $this->belongsTo(Instantiation::class, 'instantiation_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by_id');
    }

    public function context(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'context_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'grade_id');
    }

    public function priority(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'priority_id');
    }

    public function damages(): HasMany
    {
        return $this->hasMany(ConditionDamage::class)->orderBy('created_at')->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ConditionPhoto::class)->orderBy('created_at')->orderBy('id');
    }
}
