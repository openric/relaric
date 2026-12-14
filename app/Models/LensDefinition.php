<?php

// OpenRiC Workspace - a contextual lens (ADR 0026): its name, what it is for, who may run it and which revision is current. An application object, not an archival entity.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['institution_id', 'iri', 'user_id', 'title', 'purpose_id', 'sharing_id', 'current_revision'])]
class LensDefinition extends Model
{
    use Audited, HasUuids;

    /** The URL path segment of its persistent IRI: {base IRI}/lens/{UUID}. */
    public const IRI_SEGMENT = 'lens';

    protected function casts(): array
    {
        return ['current_revision' => 'integer'];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function purpose(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'purpose_id');
    }

    public function sharing(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'sharing_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(LensRevision::class)->orderByDesc('number');
    }

    public function current(): LensRevision
    {
        return $this->revisions()->where('number', $this->current_revision)->firstOrFail();
    }

    public function executions(): HasMany
    {
        return $this->hasMany(LensExecution::class)->orderByDesc('created_at')->orderByDesc('id');
    }
}
