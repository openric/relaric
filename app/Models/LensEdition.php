<?php

// OpenRiC Workspace - a lens's result frozen to be cited (ADR 0027): what was found, as its manifest and checksum, with an IRI of its own. It holds IRIs, never the text of a description. An application object, not an archival entity.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use App\Audit\Audited;
use App\Audit\Crypto\JcsEncoder;
use App\Support\Vocab;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'iri', 'lens_definition_id', 'user_id', 'purpose_id', 'sharing_id', 'title', 'creator', 'definition', 'manifest', 'sha256', 'created_at', 'withdrawn_at', 'withdrawn_reason'])]
class LensEdition extends Model
{
    use Audited, HasUuids;

    /** The URL path segment of its persistent IRI: {base IRI}/lens-result/{UUID}. */
    public const IRI_SEGMENT = 'lens-result';

    public const UPDATED_AT = null;

    /** Left out of the audit log, which keeps the checksum. */
    protected $hidden = ['definition', 'manifest'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'manifest' => 'array', 'created_at' => 'immutable_datetime', 'withdrawn_at' => 'immutable_datetime'];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function lens(): BelongsTo
    {
        return $this->belongsTo(LensDefinition::class, 'lens_definition_id');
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

    public function intact(): bool
    {
        return hash_equals($this->sha256, hash('sha256', JcsEncoder::encode($this->manifest)));
    }

    /**
     * The frozen result as a run of this reader's own (null: the public), for LensView and the pages to read it under
     * this reader's rights. Nothing of it is saved.
     */
    public function readBy(?User $user): LensExecution
    {
        $lens = new LensDefinition(['institution_id' => $this->institution_id, 'title' => $this->title, 'purpose_id' => $this->purpose_id]);
        $lens->setRelation('institution', $this->institution)->setRelation('purpose', $this->purpose);
        $partial = $this->manifest['completeness'] === 'partial';

        return (new LensExecution(['institution_id' => $this->institution_id, 'is_public' => $user === null, 'user_id' => $user?->id, 'limits' => $this->manifest['limits'], 'finished_at' => $this->manifest['executedAt']]))
            ->setRelation('lens', $lens)
            ->setRelation('revision', new LensRevision(['number' => $this->manifest['definition']['revision'], 'definition' => $this->definition]))
            ->setRelation('result', new LensResult(['manifest' => $this->manifest, 'sha256' => $this->sha256]))
            ->setRelation('status', Concept::where('iri', Vocab::BASE.'lens-execution-status/'.($partial ? 'partial' : 'succeeded'))->firstOrFail());
    }
}
