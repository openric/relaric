<?php

// RelaRiC - handing decision records over to archival custody (openric/relaric#60, after Heratio's
// DecisionHandoverService): the requests of one system received in a period, not yet handed over, become one accession
// with their source, custodial history, rights and preservation requirements, after CAAIS, and are marked as handed over.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Decisions;

use App\Description\AccessionService;
use App\Models\Accession;
use App\Models\DecisionRecord;
use App\Models\DecisionRequest;
use App\Models\DecisionSystem;
use App\Models\Institution;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DecisionHandover
{
    public static function rules(): array
    {
        return ['system' => ['required', 'uuid'], 'from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from'],
            'rights' => ['required', 'string', 'max:5000'], 'preservation' => ['required', 'string', 'max:5000'], 'note' => ['nullable', 'string', 'max:5000']];
    }

    /** @return array{accession: Accession, requests: int} */
    public function handover(User $by, DecisionSystem $system, array $data): array
    {
        [$from, $to] = [CarbonImmutable::parse($data['from'])->startOfDay(), CarbonImmutable::parse($data['to'])->endOfDay()];
        $requests = DecisionRequest::where('system_id', $system->id)->whereNull('accession_id')->whereBetween('received_at', [$from, $to])->orderBy('received_at')->get(['id']);
        if ($requests->isEmpty()) {
            throw ValidationException::withMessages(['from' => __('No requests in that period are waiting for handover.')]);
        }
        $ids = $requests->pluck('id')->all();
        $byClass = DecisionRecord::whereIn('request_id', $ids)->with('outcomeClass')->get()->groupBy(fn ($r) => $r->outcomeClass->label(['en']))->map->count();
        $seq = DB::table('decision_receipts')->whereIn('request_id', $ids)->selectRaw('MIN(seq) AS lo, MAX(seq) AS hi')->first();
        [$period, $today] = [$from->toDateString().' to '.$to->toDateString(), CarbonImmutable::now()->toDateString()];
        $outcomes = $byClass->map(fn ($n, $label) => "$label: $n")->implode('; ');

        return DB::transaction(function () use ($by, $system, $data, $ids, $byClass, $seq, $period, $today, $outcomes) {
            $accessions = app(AccessionService::class);
            $accession = $accessions->create(Institution::findOrFail($system->institution_id), null, 'Decision records: '.$system->name.', '.$period, 'en', $by);
            $accessions->describe($accession, ['accession-source-of-acquisition' => $system->operator_name,
                'accession-archival-history' => 'Created by the decision system '.$system->name.' ('.$system->code.'), operated by '.$system->operator_name
                    .'. Each request and decision was captured by RelaRiC at the moment it happened, canonicalised, hash-chained and signed (chain positions '
                    .$seq->lo.' to '.$seq->hi.'), and kept in the operational decision records store until transfer on '.$today.'.'.(! empty($data['note']) ? ' '.$data['note'] : ''),
                'accession-scope-and-content' => count($ids).' requests received '.$period.', '.$byClass->sum().' with a recorded decision. Outcomes: '.($outcomes ?: 'none').'.',
                'accession-received-extent-units' => count($ids).' requests, '.$byClass->sum().' decision records (JSON and JSON-LD, by online transfer)',
                'accession-physical-characteristics' => $data['preservation'].' Integrity evidence: RFC 8785 canonical JSON, SHA-256 hash chain, Ed25519 signatures; verifiable offline with the review bundle verifier.',
                'accession-rules-or-conventions' => 'CAAIS 1.0',
                'accession-processing-notes' => 'Rights: '.$data['rights']], 'en', $by);
            DecisionRequest::whereIn('id', $ids)->update(['accession_id' => $accession->id, 'handed_over_at' => now()]);

            return ['accession' => $accession->fresh(), 'requests' => count($ids)];
        });
    }
}
