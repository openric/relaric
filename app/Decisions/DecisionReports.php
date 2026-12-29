<?php

// RelaRiC - what the decision records show (openric/relaric#60, after Heratio's DecisionReportService): decisions by
// outcome over time, failure rates, requests not decided within the period allowed, and decisions with no human step.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Decisions;

use App\Models\Concept;
use App\Models\DecisionRequest;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DecisionReports
{
    /** @param array{system?: ?string, from?: ?string, to?: ?string} $f */
    public function __construct(private string $institutionId, private array $f = []) {}

    /** @return array<string, array<string, int>> month (Y-m), outcome class notation, count */
    public function byOutcomeOverTime(): array
    {
        $out = [];
        foreach ($this->decisions()->selectRaw("to_char(d.decided_at, 'YYYY-MM') AS month, c.notation, COUNT(*) AS n")->groupBy('month', 'c.notation')->orderBy('month')->get() as $r) {
            $out[$r->month][$r->notation] = (int) $r->n;
        }

        return $out;
    }

    /** @return array<string, array{total: int, failures: int, rate: float}> month (Y-m) */
    public function failureRates(): array
    {
        $out = [];
        foreach ($this->decisions()->selectRaw("to_char(d.decided_at, 'YYYY-MM') AS month, COUNT(*) AS total, COUNT(*) FILTER (WHERE k.notation = 'failure') AS failures")
            ->groupBy('month')->orderBy('month')->get() as $r) {
            $out[$r->month] = ['total' => (int) $r->total, 'failures' => (int) $r->failures, 'rate' => $r->total ? round(100 * $r->failures / $r->total, 1) : 0.0];
        }

        return $out;
    }

    /** Requests with no decision whose period allowed has ended, oldest due first. */
    public function overdue(int $limit = 200)
    {
        return $this->requests()->whereDoesntHave('record')->where('due_at', '<', now())->orderBy('due_at')->limit($limit)->get();
    }

    public function withoutHumanStep(int $limit = 200)
    {
        return $this->decisions()->where('d.human_involved', false)->orderByDesc('d.decided_at')->limit($limit)
            ->get(['d.id', 'd.request_id', 'r.request_ref', 'c.notation', 'd.decided_at', 's.name as system_name']);
    }

    /** @return array{requests: int, decisions: int, by_kind: array<string, int>, no_human: int, overdue: int} */
    public function totals(): array
    {
        $byKind = ['merits' => 0, 'failure' => 0, 'no_decision' => 0];
        foreach ($this->decisions()->selectRaw('k.notation, COUNT(*) AS n')->groupBy('k.notation')->get() as $r) {
            $byKind[$r->notation] = (int) $r->n;
        }

        return ['requests' => $this->requests()->count(), 'decisions' => array_sum($byKind), 'by_kind' => $byKind,
            'no_human' => $this->decisions()->where('d.human_involved', false)->count(), 'overdue' => $this->requests()->whereDoesntHave('record')->where('due_at', '<', now())->count()];
    }

    public function requests()
    {
        return DecisionRequest::where('institution_id', $this->institutionId)->when($this->f['system'] ?? null, fn ($q, $v) => $q->where('system_id', $v))
            ->when($this->f['from'] ?? null, fn ($q, $v) => $q->where('received_at', '>=', $v))
            ->when($this->f['to'] ?? null, fn ($q, $v) => $q->where('received_at', '<=', $v.' 23:59:59'));
    }

    private function decisions(): Builder
    {
        return DB::table('decision_records as d')->join('decision_requests as r', 'r.id', '=', 'd.request_id')->join('decision_systems as s', 's.id', '=', 'd.system_id')
            ->join('concepts as c', 'c.id', '=', 'd.outcome_class_id')->join('concepts as k', 'k.id', '=', 'c.broader_id')
            ->where('d.institution_id', $this->institutionId)->when($this->f['system'] ?? null, fn ($q, $v) => $q->where('d.system_id', $v))
            ->when($this->f['from'] ?? null, fn ($q, $v) => $q->where('d.decided_at', '>=', $v))
            ->when($this->f['to'] ?? null, fn ($q, $v) => $q->where('d.decided_at', '<=', $v.' 23:59:59'));
    }

    /** Each outcome class's label, by notation. */
    public static function labels(array $languages): array
    {
        return Concept::choices(DecisionCapture::CLASSES)->get()->mapWithKeys(fn (Concept $c) => [$c->notation => $c->label($languages)])->all();
    }
}
