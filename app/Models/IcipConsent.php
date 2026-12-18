<?php

// OpenRiC Workspace - a community's consent to a record, for Indigenous cultural and intellectual property (Heratio's
// icip_consent; openric/workspace#19). Whether it has ended is its end date.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'record_resource_id', 'community_id', 'status_id', 'granted_on', 'ends_on', 'note', 'warned_on', 'ended_notice_at', 'recorded_by_id'])]
class IcipConsent extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['granted_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'warned_on' => 'immutable_date', 'ended_notice_at' => 'immutable_datetime'];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(RecordResource::class, 'record_resource_id');
    }

    public function community(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'community_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'status_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }
}
