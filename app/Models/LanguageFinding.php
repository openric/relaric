<?php

// RelaRiC - a term a reparative description scan found in a description or an authority record (roadmap 2, #72),
// and the decision on it: revised, kept as is with a reason, or put off; with the reviewer, the reason, the rule
// (pack, version, rule id) and the versions of the entity before and after a revision.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'subject_table', 'subject_id', 'field', 'language', 'guideline_rule_id', 'pack_name', 'pack_version', 'rule_key', 'matched_text', 'offset',
    'excerpt', 'status_id', 'suggestion', 'decided_by_id', 'decided_at', 'reason', 'revised_text', 'content_note', 'version_before', 'version_after'])]
class LanguageFinding extends Model
{
    use Audited, HasUuids;

    protected function casts(): array
    {
        return ['offset' => 'integer', 'decided_at' => 'immutable_datetime', 'version_before' => 'integer', 'version_after' => 'integer'];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(GuidelineRule::class, 'guideline_rule_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Concept::class, 'status_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /** The unit of description or authority record the term was found in. */
    public function subject(): ?Model
    {
        return ['record_resources' => RecordResource::class, 'agents' => Agent::class][$this->subject_table]::find($this->subject_id);
    }
}
