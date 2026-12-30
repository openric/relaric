<?php

// RelaRiC - a term an ISAD(G) sync from an Archivematica AIP METS found and did not create (a subject, place, genre,
// name or level that RelaRiC does not have), kept for a person to add or set aside (openric/relaric#81).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'archivematica_link_id', 'record_resource_id', 'field', 'value', 'resolved_by_id', 'resolved_at'])]
class ArchivematicaPendingTerm extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(ArchivematicaLink::class, 'archivematica_link_id');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(RecordResource::class, 'record_resource_id');
    }
}
