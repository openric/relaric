<?php

// RelaRiC - a description's AI history (openric/relaric#59), after Heratio's RecordAiHistoryService: every inference
// a model answered about the description or one of its instantiations, each with what it proposed and what a person
// did with it. The review status is always stated, never left to be inferred: accepted, edited, rejected, awaiting
// review, or not reviewed when nothing was proposed from the output, so it changed nothing. In RelaRiC every AI output
// reaches a description only through a proposal a person accepts, so "accepted without review" does not arise; the
// verifier still knows it, as Heratio uses it.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Ai\Evidence;

use App\Models\AiInference;
use App\Models\Proposal;
use App\Models\RecordResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class RecordAiHistory
{
    public const STATUSES = ['accepted', 'edited', 'rejected', 'accepted_no_review', 'not_reviewed', 'awaiting_review'];

    /** What each status says, in the interface's language. */
    public static function label(string $status): string
    {
        return match ($status) {
            'accepted' => __('Accepted by a person'),
            'edited' => __('Edited by a person'),
            'rejected' => __('Rejected by a person'),
            'accepted_no_review' => __('Accepted without review under its policy'),
            'awaiting_review' => __('Awaiting review'),
            default => __('Not reviewed: nothing was proposed from it, so it changed nothing'),
        };
    }

    /**
     * The contributions, oldest first: one for each proposal made from an inference, and one for an inference nothing
     * was proposed from.
     *
     * @return Collection<int, array{id: string, inference: AiInference, proposal: ?Proposal, status: string, policy: ?object}>
     */
    public function contributions(RecordResource $record): Collection
    {
        $instantiations = DB::table('instantiations')->where('record_resource_id', $record->id)->pluck('id');
        $inferences = AiInference::with('service')->where(fn ($q) => $q->where(['subject_table' => 'record_resources', 'subject_id' => $record->id])
            ->orWhere(fn ($q) => $q->where('subject_table', 'instantiations')->whereIn('subject_id', $instantiations)))->orderBy('seq')->get();
        $proposals = Proposal::with(['status', 'reviewedBy', 'element'])->whereIn('inference_id', $inferences->pluck('id'))->orderBy('created_at')->get()->groupBy('inference_id');

        return $inferences->flatMap(function (AiInference $inference) use ($proposals) {
            $policy = PolicyVersions::inForce($inference->institution_id, $inference->service_id, (string) $inference->getRawOriginal('occurred_at'));
            $made = $proposals->get($inference->id, collect());
            if ($made->isEmpty()) {
                return [['id' => $inference->id, 'inference' => $inference, 'proposal' => null, 'status' => 'not_reviewed', 'policy' => $policy]];
            }

            return $made->map(fn (Proposal $p) => ['id' => $inference->id.':'.$p->id, 'inference' => $inference, 'proposal' => $p, 'status' => self::status($p), 'policy' => $policy])->all();
        })->values();
    }

    public static function status(Proposal $proposal): string
    {
        return match ($proposal->status->notation) {
            'accepted' => $proposal->accepted_value !== null && trim($proposal->accepted_value) !== trim($proposal->value) ? 'edited' : 'accepted',
            'rejected' => 'rejected',
            default => 'awaiting_review',
        };
    }
}
