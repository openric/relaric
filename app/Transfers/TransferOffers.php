<?php

// RelaRiC - offer before transfer, and item-level selection (openric/relaric#64, twin of heratio#1855).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// After Heratio's ahg-transfer TransferOfferService and TransferDisposalReturn (heratio-2.0, v2.0.0-beta.4). A
// transferring body submits a manifest as an offer, with no files. The archive marks every line take on, do not take
// on, or query; "do not take on" needs a reason (transfer-decline-reason, Heratio's offer reasons) and keeps who
// decided and when. Sending the decision returns the lines not taken on to the department's disposal process, so no
// line is left without a decision. Changed: Heratio opens a separate appraisal record (heratio#1849); here the offer is
// kept as an accession from submission, whose intake (submitted, under review, accepted, rejected, withdrawn) is that
// record and feeds the report of offers (#58), and whose CAAIS fields are filled on ingest. A line names the
// department's record when it is described on this installation; that record then goes back to the disposal workflow
// for review, else the return is carried in the decision document.

namespace App\Transfers;

use App\Audit\AuditLog;
use App\Description\AccessionIntakeService;
use App\Description\AccessionService;
use App\Description\AgentService;
use App\Models\Accession;
use App\Models\Agent;
use App\Models\Concept;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\TransferBody;
use App\Models\TransferDestination;
use App\Models\TransferOffer;
use App\Models\TransferOfferLine;
use App\Models\User;
use App\Relations\RelationService;
use App\Retention\DisposalService;
use App\Support\Vocab;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class TransferOffers
{
    /** Exchange name => line column, as Heratio's TransferExchangeService maps them. */
    public const LINE_FIELDS = ['reference' => 'reference', 'title' => 'title', 'dates' => 'date_range', 'extent' => 'extent', 'format' => 'format',
        'disposal_authority' => 'disposal_authority', 'schedule_code' => 'schedule_code', 'access_restrictions' => 'access_restrictions', 'condition' => 'condition_note'];

    /** Days the department has to transfer the selected lines, from the decision (Heratio's transfer_due_days default). */
    public const DUE_DAYS = 90;

    public static function concept(string $vocabulary, string $notation): Concept
    {
        return Concept::where('iri', Vocab::BASE.$vocabulary.'/'.$notation)->firstOrFail();
    }

    /** @return array<string, string> notation => label */
    public static function choices(string $vocabulary): array
    {
        return Concept::choices(Vocab::BASE.$vocabulary.'/')->get()->mapWithKeys(fn (Concept $c) => [$c->notation => $c->label(Vocab::languages())])->all();
    }

    /** Archive staff see and decide every offer: those who may change accessions. */
    public static function isStaff(?User $user): bool
    {
        return $user !== null && $user->may('update', 'accession');
    }

    /** The bodies a user acts for; null for archive staff, who act for all. */
    public static function bodyIds(?User $user): ?array
    {
        if (self::isStaff($user)) {
            return null;
        }

        return $user ? DB::table('transfer_body_officers')->where('user_id', $user->id)->pluck('body_id')->all() : [];
    }

    public static function mayActFor(?User $user, TransferBody $body, ?string $apiKeyId = null): bool
    {
        if ($body->institution_id !== $user?->institution_id) {
            return false;
        }
        $ids = self::bodyIds($user);

        return $ids === null || in_array($body->id, $ids, true) || ($apiKeyId !== null && $body->api_key_id === $apiKeyId);
    }

    public function nextReference(Institution $institution): string
    {
        $prefix = 'TRF-'.now()->format('Y').'-';
        $last = TransferOffer::where('institution_id', $institution->id)->where('reference', 'like', $prefix.'%')->orderByDesc('reference')->value('reference');

        return $prefix.str_pad((string) ($last ? ((int) substr($last, strlen($prefix))) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Submit a manifest as an offer. $data: body (a TransferBody), destination (or null for the first active one),
     * title, description, custodial_history, rights_statement, disposal_authority, external_reference, and lines, each
     * with a reference and a title and optionally record_id (the department's record here, by UUID or IRI).
     */
    public function submit(Institution $institution, array $data, User $actor, string $channel = 'portal'): TransferOffer
    {
        $body = $data['body'] ?? null;
        $errors = [];
        if (! $body instanceof TransferBody || $body->institution_id !== $institution->id || ! $body->is_active) {
            $errors['body'] = __('Choose the transferring body.');
        }
        $destination = $data['destination'] ?? null;
        if ($destination !== null && (! $destination instanceof TransferDestination || $destination->institution_id !== $institution->id || ! $destination->is_active)) {
            $errors['destination'] = __('Choose a destination archive.');
        }
        if (trim((string) ($data['title'] ?? '')) === '') {
            $errors['title'] = __('Give the offer a title.');
        }
        $lines = array_values(array_filter((array) ($data['lines'] ?? []), fn ($l) => is_array($l) && trim(implode('', array_map('strval', array_filter($l, 'is_scalar')))) !== ''));
        if ($lines === []) {
            $errors['lines'] = __('The manifest has no lines.');
        }
        if (count($lines) > 5000) {
            $errors['lines'] = __('A manifest has at most 5000 lines; split the offer.');
        }
        foreach ($lines as $i => $l) {
            if (trim((string) ($l['reference'] ?? '')) === '' || trim((string) ($l['title'] ?? '')) === '') {
                $errors['lines.'.$i] = __('Line :n needs a reference and a title.', ['n' => $i + 1]);
            }
            if (($key = trim((string) ($l['record_id'] ?? ''))) !== '' && $this->sourceRecord($institution, $key) === null) {
                $errors['lines.'.$i] = __('Line :n names a record that is not here: :record', ['n' => $i + 1, 'record' => $key]);
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $destination ??= TransferDestination::where(['institution_id' => $institution->id, 'is_active' => true])->orderBy('created_at')->first();

        return DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($institution, $data, $lines, $actor, $channel, $body, $destination) {
            $reference = $this->nextReference($institution);
            $accession = $this->openAccession($institution, $body, $reference, (string) $data['title'], count($lines), $actor);
            $offer = TransferOffer::create(['institution_id' => $institution->id, 'reference' => $reference, 'external_reference' => $this->str($data['external_reference'] ?? null, 100),
                'body_id' => $body->id, 'destination_id' => $destination?->id, 'title' => $this->str($data['title'], 2000), 'description' => $this->str($data['description'] ?? null, 20000),
                'custodial_history' => $this->str($data['custodial_history'] ?? null, 20000), 'rights_statement' => $this->str($data['rights_statement'] ?? null, 20000),
                'disposal_authority' => $this->str($data['disposal_authority'] ?? null, 1000), 'status_id' => self::concept('transfer-offer-status', 'submitted')->id,
                'channel' => $channel, 'accession_id' => $accession->id, 'submitted_by_id' => $actor->id, 'submitted_at' => now()]);
            foreach ($lines as $i => $l) {
                $row = ['line_no' => $i + 1];
                foreach (self::LINE_FIELDS as $from => $column) {
                    $row[$column] = $this->str($l[$from] ?? $l[$column] ?? null, $column === 'schedule_code' ? 100 : 20000);
                }
                $row['source_record_id'] = ($key = trim((string) ($l['record_id'] ?? ''))) === '' ? null : $this->sourceRecord($institution, $key)?->id;
                $offer->lines()->create($row);
            }

            return $offer;
        }));
    }

    /** Mark one line. A line not taken on needs a reason, a query says what it asks; who and when are kept. */
    public function decideLine(TransferOfferLine $line, array $data, User $actor): TransferOfferLine
    {
        $offer = $line->offer;
        $decision = (string) ($data['decision'] ?? '');
        $reason = (string) ($data['reason'] ?? '');
        $note = $this->str($data['reason_note'] ?? null, 20000);
        $errors = [];
        if (! array_key_exists($decision, self::choices('transfer-line-decision'))) {
            $errors['decision'] = __('Choose take on, do not take on, or query.');
        }
        if ($decision === 'decline' && ! array_key_exists($reason, self::choices('transfer-decline-reason'))) {
            $errors['reason'] = __('A reason is required for a line not taken on.');
        }
        if ($decision === 'decline' && $reason === 'other' && $note === null) {
            $errors['reason_note'] = __('Say what the other reason is.');
        }
        if ($decision === 'query' && $note === null) {
            $errors['reason_note'] = __('Say what the query is.');
        }
        $reopen = $offer->state() === 'decided' && $line->choice() === 'query';
        if ($offer->state() !== 'submitted' && ! $reopen) {
            $errors['decision'] = __('The selection has been sent; only a line under query can still be decided.');
        }
        if (! self::isStaff($actor)) {
            $errors['decision'] = __('Only the archive decides what it takes on.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($line, $offer, $decision, $reason, $note, $actor, $reopen) {
            $line->update(['decision_id' => self::concept('transfer-line-decision', $decision)->id,
                'reason_id' => $decision === 'decline' ? self::concept('transfer-decline-reason', $reason)->id : null,
                'reason_note' => $note, 'decided_by_id' => $actor->id, 'decided_at' => now()]);
            if ($reopen) {
                if ($decision === 'decline') {
                    $this->returnLines($offer, [$line->fresh()], $actor);
                }
                $this->settleAccession($offer->fresh(), $actor);
            }

            return $line->fresh();
        }));
    }

    /** The department answers a query on a line. */
    public function answerQuery(TransferOfferLine $line, string $answer, User $actor): void
    {
        $line->choice() === 'query' || throw ValidationException::withMessages(['answer' => __('Only a line under query can be answered.')]);
        trim($answer) !== '' || throw ValidationException::withMessages(['answer' => __('Write the answer.')]);
        AuditLog::actingAs($actor, fn () => $line->update(['department_answer' => $this->str($answer, 20000)]));
    }

    /** Send the selection back to the department. Every line needs a decision; lines not taken on go back to disposal. */
    public function sendDecision(TransferOffer $offer, User $actor): TransferOffer
    {
        self::isStaff($actor) || throw ValidationException::withMessages(['offer' => __('Only the archive decides what it takes on.')]);
        $offer->state() === 'submitted' || throw ValidationException::withMessages(['offer' => __('This offer is not waiting for a selection.')]);
        $open = $offer->lines()->whereNull('decision_id')->pluck('line_no')->all();
        $open === [] || throw ValidationException::withMessages(['lines' => __('Every line needs a decision. Undecided: :lines.', ['lines' => implode(', ', $open)])]);

        DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($offer, $actor) {
            $offer->update(['status_id' => self::concept('transfer-offer-status', 'decided')->id, 'decided_by_id' => $actor->id, 'decided_at' => now(),
                'transfer_due' => now()->addDays(self::DUE_DAYS)->toDateString()]);
            $this->returnLines($offer, $offer->lines()->whereHas('decision', fn ($q) => $q->where('notation', 'decline'))->get()->all(), $actor);
            $this->settleAccession($offer->fresh(), $actor);
        }));

        return $offer->fresh();
    }

    /** The department withdraws an offer the archive has not yet decided. */
    public function withdraw(TransferOffer $offer, ?string $reason, User $actor): void
    {
        self::mayActFor($actor, $offer->body) || throw ValidationException::withMessages(['offer' => __('You do not act for this transferring body.')]);
        $offer->state() === 'submitted' || throw ValidationException::withMessages(['offer' => __('Only an offer still waiting for its selection can be withdrawn.')]);
        DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($offer, $reason, $actor) {
            $offer->update(['status_id' => self::concept('transfer-offer-status', 'withdrawn')->id]);
            if ($offer->accession) {
                app(AccessionIntakeService::class)->transition($offer->accession, 'withdrawn', $reason, $actor);
            }
        }));
    }

    /**
     * The accession follows the selection: under review once the archive is deciding; accepted when any line is taken
     * on (the institution's conditions for accepting, an agreement or a completed appraisal, apply); rejected with the
     * reasons when nothing is taken on and nothing is still under query.
     */
    private function settleAccession(TransferOffer $offer, User $actor): void
    {
        $accession = $offer->accession;
        if (! $accession instanceof Accession || $accession->deleted_at !== null) {
            return;
        }
        $intake = app(AccessionIntakeService::class);
        $counts = $offer->lines()->reorder()->join('concepts', 'concepts.id', '=', 'transfer_offer_lines.decision_id')->groupBy('concepts.notation')
            ->selectRaw('concepts.notation, count(*) as n')->pluck('n', 'notation')->all();
        if ($accession->fresh()->intakeStatus->notation === 'submitted') {
            $intake->transition($accession->fresh(), 'under-review', null, $actor);
        }
        if ($accession->fresh()->intakeStatus->notation !== 'under-review') {
            return;
        }
        if (($counts['take'] ?? 0) > 0) {
            try {
                $intake->transition($accession->fresh(), 'accepted', null, $actor);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['offer' => __('The accession :number for this offer cannot be accepted yet: :why', ['number' => $accession->number(), 'why' => $e->getMessage()])]);
            }
        } elseif (($counts['query'] ?? 0) === 0) {
            $reasons = self::choices('transfer-decline-reason');
            $why = $offer->lines()->with('reason')->get()->map(fn (TransferOfferLine $l) => $l->reason ? ($reasons[$l->reason->notation] ?? $l->reason->notation) : null)->filter()->countBy()
                ->map(fn ($n, $r) => $r.' ('.$n.')')->implode('; ');
            $intake->transition($accession->fresh(), 'rejected', __('No line of transfer offer :ref was taken on: :reasons', ['ref' => $offer->reference, 'reasons' => $why]), $actor);
        }
    }

    /** Lines not taken on go back to the department's disposal process (Heratio's TransferDisposalReturn). */
    private function returnLines(TransferOffer $offer, array $lines, User $actor): void
    {
        $reasons = self::choices('transfer-decline-reason');
        foreach ($lines as $line) {
            if ($line->disposal_action_id) {
                continue;
            }
            $why = __('Not taken on by the archive in transfer offer :ref (line :n): :reason', ['ref' => $offer->reference, 'n' => $line->line_no,
                'reason' => trim(($reasons[$line->reason?->notation] ?? (string) $line->reason?->notation).($line->reason_note ? ' - '.$line->reason_note : ''))]);
            $update = [];
            if ($line->sourceRecord && $line->sourceRecord->deleted_at === null) {
                try {
                    $update['disposal_action_id'] = app(DisposalService::class)->initiate($line->sourceRecord, 'review', $why, $actor)->id;
                    $update['return_note'] = __('Returned to the disposal queue for review.');
                } catch (InvalidArgumentException $e) {
                    $update['return_note'] = $e->getMessage();
                }
            } else {
                $update['return_note'] = __('Returned to the department in the decision document.');
            }
            $line->update($update);
        }
    }

    /** The offer kept as an accession from the start: the body as its donor, in intake as submitted. */
    private function openAccession(Institution $institution, TransferBody $body, string $reference, string $title, int $lines, User $actor): Accession
    {
        $accessions = app(AccessionService::class);
        $accession = $accessions->create($institution, null, mb_substr($title, 0, 1000), 'en', $actor);
        $accessions->describe($accession, ['accession-source-of-acquisition' => $body->name,
            'accession-received-extent-units' => trans_choice(':count manifest line offered|:count manifest lines offered', $lines, ['count' => $lines]),
            'accession-processing-notes' => __('Transfer offer :ref from :body.', ['ref' => $reference, 'body' => $body->name])], 'en', $actor);
        app(RelationService::class)->create($accession, 'participation', $this->donor($institution, $body, $actor), ['role' => 'donor'], $actor);
        app(AccessionIntakeService::class)->transition($accession->fresh(), 'submitted', null, $actor);

        return $accession->fresh();
    }

    /** CAAIS 2.1: the transferring body as an authority record, made once. */
    public function donor(Institution $institution, TransferBody $body, ?User $actor): Agent
    {
        if ($body->agent && $body->agent->deleted_at === null) {
            return $body->agent;
        }
        $agent = app(AgentService::class)->create($institution, 'corporate-body', $body->name, 'en', null, $actor);
        $body->update(['agent_id' => $agent->id]);

        return $agent;
    }

    private function sourceRecord(Institution $institution, string $key): ?RecordResource
    {
        $query = RecordResource::where('institution_id', $institution->id)->whereNull('deleted_at');

        return preg_match('/^[0-9a-f-]{36}$/i', $key) ? $query->find($key) : $query->where('iri', $key)->first();
    }

    private function str(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
