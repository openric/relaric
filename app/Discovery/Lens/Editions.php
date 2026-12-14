<?php

// OpenRiC Workspace - freezing, citing and withdrawing a lens's result (roadmap phase 28h, ADR 0027; OpenRiC CDKR Document 02, sections 5 to 7). A frozen result keeps what was selected. It gives nobody a right to read it: each time, it is read under the rights its reader has now.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Discovery\Lens;

use App\Audit\AuditLog;
use App\Models\Institution;
use App\Models\LensEdition;
use App\Models\LensExecution;
use App\Models\User;
use App\Research\Citations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Editions
{
    /** Who may see one, each wider than the one before. */
    private const WIDER = ['private' => 0, 'institution' => 1, 'public' => 2];

    /** The citation formats that name its maker and its address. */
    public const FORMATS = ['apa', 'chicago', 'mla', 'bibtex', 'ris', 'csl', 'endnote'];

    public function __construct(private Lenses $lenses, private Citations $citations) {}

    /** @return Builder<LensEdition> those the reader may open, withdrawn ones too: their address still answers */
    public function visible(Institution $institution, ?User $user): Builder
    {
        return $this->lenses->shared(LensEdition::where('institution_id', $institution->id), $user)->with('purpose.labels', 'sharing.labels')->orderByDesc('created_at')->orderBy('id');
    }

    /** Freeze a run of one's own, or the public's. */
    public function freeze(User $user, LensExecution $execution, string $title, string $creator, string $sharing): LensEdition
    {
        // Only what the one freezing may read now; a result that has changed is not frozen.
        new LensView($execution, $execution->is_public ? null : $user);
        $id = (string) Str::uuid7();
        $edition = new LensEdition(['institution_id' => $execution->institution_id, 'iri' => $execution->lens->institution->base_iri.'/'.LensEdition::IRI_SEGMENT.'/'.$id,
            'lens_definition_id' => $execution->lens_definition_id, 'user_id' => $user->id, 'purpose_id' => $execution->lens->purpose_id, 'sharing_id' => $this->lenses->concept('lens-sharing', $sharing),
            'title' => $title, 'creator' => $creator, 'definition' => $execution->revision->definition, 'manifest' => $execution->result->manifest, 'sha256' => $execution->result->sha256, 'created_at' => now()]);
        $edition->id = $id;
        $sharing !== 'public' || $this->mustBePublic($user, $edition);
        DB::transaction(fn () => AuditLog::actingAs($user, fn () => $edition->save()));

        return $edition;
    }

    /** Let more people see it. Never fewer: who has cited it counts on its address; a withdrawal says so instead. */
    public function share(User $user, LensEdition $edition, string $sharing): void
    {
        $this->mustManage($user, $edition);
        $id = $this->lenses->concept('lens-sharing', $sharing);
        if (self::WIDER[$sharing] < self::WIDER[$edition->sharing->notation]) {
            throw new LensError(LensError::NOT_AVAILABLE, __('A frozen result that others can see is not taken back. Withdraw it, and say why.'));
        }
        $sharing !== 'public' || $this->mustBePublic($user, $edition);
        DB::transaction(fn () => AuditLog::actingAs($user, fn () => $edition->update(['sharing_id' => $id])));
    }

    /** Withdraw one that others can see: its address then says that it was withdrawn, when and why, and shows nothing it named. */
    public function withdraw(User $user, LensEdition $edition, string $reason): void
    {
        $this->mustManage($user, $edition);
        DB::transaction(fn () => AuditLog::actingAs($user, fn () => $edition->update(['withdrawn_at' => now(), 'withdrawn_reason' => $reason])));
    }

    /** Delete one that nobody else could have cited. */
    public function delete(User $user, LensEdition $edition): void
    {
        $this->mustManage($user, $edition);
        if ($edition->sharing->notation !== 'private') {
            throw new LensError(LensError::NOT_AVAILABLE, __('Others may have cited this result, so it is not deleted. Withdraw it, and say why.'));
        }
        DB::transaction(fn () => AuditLog::actingAs($user, fn () => $edition->delete()));
    }

    public function cite(LensEdition $edition, string $format): string
    {
        return $this->citations->format([[
            'id' => $edition->id, 'title' => $edition->title.' ['.__('contextual lens result').']', 'creators' => [$edition->creator], 'repository' => $edition->institution->name,
            'date' => $edition->created_at->timezone(config('workspace.timezone'))->format('Y-m-d'), 'year' => $edition->created_at->timezone(config('workspace.timezone'))->format('Y'),
            'identifier' => null, 'extent' => null, 'doi' => null, 'url' => $edition->iri, 'accessed' => now(config('workspace.timezone')),
        ]], $format);
    }

    private function mustManage(User $user, LensEdition $edition): void
    {
        if ($edition->withdrawn_at !== null || ! $this->lenses->manages($user, $edition)) {
            throw new LensError(LensError::NOT_AVAILABLE, __('That is not yours.'));
        }
    }

    /** For the public: the permission to publish, and nothing in it that a visitor may not read today. */
    private function mustBePublic(User $user, LensEdition $edition): void
    {
        if (! $user->mayAnywhere('publish', 'description')) {
            throw new LensError(LensError::NOT_AVAILABLE, __('Only who may publish descriptions may offer a frozen result to the public.'));
        }
        try {
            new LensView($edition->readBy(null), null);
        } catch (LensError) {
            throw new LensError(LensError::NOT_AVAILABLE, __('This result names something the public may not read, so it cannot be offered to the public. Share the lens with the public and freeze what the public sees instead.'));
        }
    }
}
