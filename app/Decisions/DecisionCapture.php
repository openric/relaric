<?php

// RelaRiC - capturing what a decision system posts (openric/relaric#60, after Heratio's DecisionCaptureService and
// DecisionIntegrityService): a request when it is received (intake) and a decision when it is made, each canonicalised
// (RFC 8785), hash-chained and signed on receipt, in the same transaction as the row it covers, so a stored record always
// has its receipt. An outcome that names no outcome class is refused. A receipt carries hashes, never the content, so
// disposing of a record's content later leaves the chain whole and verifiable.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Decisions;

use App\Audit\AuditChain;
use App\Audit\Crypto\JcsEncoder;
use App\Audit\Crypto\Signer;
use App\Models\Concept;
use App\Models\DecisionRecord;
use App\Models\DecisionRequest;
use App\Models\DecisionSystem;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class DecisionCapture
{
    public const CLASSES = 'https://workspace.openric.org/vocab/decision-outcome-class/';

    /** An arbitrary constant, not the audit chain's nor the inferences': the advisory lock on this chain's head. */
    private const LOCK_KEY = 6_041_879_253;

    /** @return array<string, string> each outcome class's notation and the kind it is of (merits, failure, no_decision) */
    public static function classes(): array
    {
        return Concept::choices(self::CLASSES)->whereNotNull('concepts.broader_id')->with('broader')->get()
            ->mapWithKeys(fn (Concept $c) => [$c->notation => $c->broader->notation])->all();
    }

    public static function intakeRules(): array
    {
        return ['system' => ['required', 'string', 'max:64'], 'request_ref' => ['required', 'string', 'max:191'], 'subject_ref' => ['required', 'string', 'max:191'],
            'request_type' => ['nullable', 'string', 'max:100'], 'received_at' => ['nullable', 'date']];
    }

    public static function decisionRules(): array
    {
        return ['system' => ['required', 'string', 'max:64'], 'request_ref' => ['required', 'string', 'max:191'], 'subject_ref' => ['nullable', 'string', 'max:191'],
            'request_type' => ['nullable', 'string', 'max:100'], 'received_at' => ['nullable', 'date'], 'decided_at' => ['required', 'date'],
            'outcome' => ['required', 'array'], 'outcome.class' => ['required', 'string', Rule::in(array_keys(self::classes()))],
            'outcome.code' => ['nullable', 'string', 'max:100'], 'outcome.summary' => ['nullable', 'string', 'max:2000'],
            'inputs' => ['required', 'array', 'min:1', 'max:500'], 'inputs.*.name' => ['required', 'string', 'max:255'], 'inputs.*.value' => ['nullable'],
            'inputs.*.sha256' => ['nullable', 'required_without:inputs.*.value', 'regex:/^[a-f0-9]{64}$/'], 'inputs.*.pointer' => ['nullable', 'string', 'max:2000'],
            'versions' => ['required', 'array'], 'versions.ruleset' => ['required', 'string', 'max:191'], 'versions.model' => ['nullable', 'string', 'max:191'],
            'versions.configuration' => ['nullable', 'string', 'max:191'], 'authority' => ['nullable', 'string', 'max:5000'],
            'trace' => ['required', 'array', 'min:1', 'max:1000'], 'human_step' => ['required', 'array'], 'human_step.involved' => ['required', 'boolean'],
            'human_step.statement' => ['nullable', 'required_if:human_step.involved,false,0', 'string', 'max:2000'],
            'human_step.role' => ['nullable', 'required_if:human_step.involved,true,1', 'string', 'max:255'],
            'human_step.action' => ['nullable', 'required_if:human_step.involved,true,1', 'string', 'max:255'],
            'human_step.actor' => ['nullable', 'string', 'max:255'], 'human_step.at' => ['nullable', 'date'],
            'reasons' => ['required', 'array'], 'reasons.sent' => ['required', 'boolean'], 'reasons.text' => ['nullable', 'required_if:reasons.sent,true,1', 'string', 'max:20000'],
            'reasons.sent_at' => ['nullable', 'date'], 'reasons.channel' => ['nullable', 'string', 'max:100']];
    }

    public static function messages(): array
    {
        return ['outcome.class.required' => 'The outcome must be classified: give outcome.class.',
            'outcome.class.in' => 'Unclassified outcome: outcome.class must be one of the decision outcome classes ('.implode(', ', array_keys(self::classes())).').',
            'human_step.statement.required_if' => 'With no human step, say so explicitly in human_step.statement.',
            'inputs.*.sha256.required_without' => 'Each input needs its value, or its sha256 and a pointer.'];
    }

    /** The active system with this code, of the key's institution, that this key may post for. */
    public function system(User $by, string $code, ?string $apiKeyId): DecisionSystem
    {
        $system = DecisionSystem::where(['institution_id' => $by->institution_id, 'code' => $code, 'is_active' => true])->first()
            ?? throw new CaptureRefused('No active decision system is registered with code "'.$code.'".', 422);
        if ($system->api_key_id !== null && $system->api_key_id !== $apiKeyId) {
            throw new CaptureRefused('This API key may not post for decision system "'.$code.'".', 403);
        }

        return $system;
    }

    /** Record a request as received, from data checked against intakeRules(). Posting it again returns the request already recorded, with created false. */
    public function intake(User $by, array $data, ?string $apiKeyId): array
    {
        $system = $this->system($by, $data['system'], $apiKeyId);

        return DB::transaction(function () use ($system, $data) {
            $existing = DecisionRequest::where(['system_id' => $system->id, 'request_ref' => $data['request_ref']])->lockForUpdate()->first();

            return $existing ? ['request' => $existing, 'created' => false] : ['request' => $this->recordIntake($system, $data), 'created' => true];
        });
    }

    /** Record a decision, from data checked against decisionRules(), and its intake with it when none was posted. A second decision for one request is refused. */
    public function decision(User $by, array $data, ?string $apiKeyId): DecisionRecord
    {
        $system = $this->system($by, $data['system'], $apiKeyId);
        $kind = self::classes()[$data['outcome']['class']];

        return DB::transaction(function () use ($system, $data, $kind) {
            $request = DecisionRequest::where(['system_id' => $system->id, 'request_ref' => $data['request_ref']])->lockForUpdate()->first();
            if ($request === null) {
                if (empty($data['subject_ref'])) {
                    throw new CaptureRefused('No intake was recorded for this request: give subject_ref so it can be recorded now.', 422);
                }
                $request = $this->recordIntake($system, $data);
            }
            if (DecisionRecord::where('request_id', $request->id)->exists()) {
                throw new CaptureRefused('A decision is already recorded for request "'.$data['request_ref'].'". Records are not overwritten.', 409);
            }
            $id = (string) Str::uuid7();
            $content = $this->content($id, $system, $request, $data, $kind);
            $hash = self::hash($content);
            $decided = CarbonImmutable::parse($data['decided_at'])->utc();
            $record = DecisionRecord::create(['id' => $id, 'institution_id' => $system->institution_id, 'system_id' => $system->id, 'request_id' => $request->id,
                'outcome_class_id' => Concept::where('iri', self::CLASSES.$data['outcome']['class'])->value('id'), 'outcome_code' => $data['outcome']['code'] ?? null,
                'decided_at' => $decided, 'human_involved' => filter_var($data['human_step']['involved'], FILTER_VALIDATE_BOOLEAN),
                'ruleset_version' => $data['versions']['ruleset'], 'model_version' => $data['versions']['model'] ?? null, 'config_version' => $data['versions']['configuration'] ?? null,
                'content' => json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'content_sha256' => $hash,
                'disposal_class_id' => $system->disposal_class_id, 'retention_until' => DecisionRetention::until($system, $decided)]);
            $this->append('decision', $system->institution_id, ['system' => $system->code, 'request_ref' => $request->request_ref, 'record_uuid' => $id,
                'outcome_class' => $data['outcome']['class'], 'outcome_kind' => $kind, 'content_sha256' => $hash], $request->id, $id);

            return $record;
        });
    }

    /** SHA-256 hex of a value's canonical (RFC 8785) form. */
    public static function hash(array $content): string
    {
        return hash('sha256', JcsEncoder::encode($content));
    }

    /** Append one event to the chain. Call inside a transaction: the head is locked until it commits. */
    public function append(string $event, string $institutionId, array $payload, ?string $requestId, ?string $recordId): object
    {
        $signer = AuditChain::signer();
        $payload = ['event' => $event] + $payload;
        DB::select('SELECT pg_advisory_xact_lock(?)', [self::LOCK_KEY]);
        $head = DB::table('decision_receipts')->orderByDesc('seq')->first(['seq', 'entry_hash']);
        $row = ['id' => (string) Str::uuid7(), 'seq' => $head === null ? 0 : ((int) $head->seq) + 1, 'event' => $event, 'institution_id' => $institutionId,
            'request_id' => $requestId, 'record_id' => $recordId, 'ts' => AuditChain::timestamp(new DateTimeImmutable('now', new DateTimeZone('UTC'))),
            'prev_hash' => $head === null ? AuditChain::GENESIS_PREV_HASH : (string) $head->entry_hash, 'kid' => $signer->keyPair()->kid(), 'alg' => AuditChain::ALG,
            'v' => AuditChain::VERSION, 'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
        $row['entry_hash'] = hash('sha256', JcsEncoder::encode(self::view((object) $row)));
        $row['signature'] = $signer->signBase64(hex2bin($row['entry_hash']));
        DB::table('decision_receipts')->insert($row);

        return (object) $row;
    }

    /** What is hashed and signed: the same view as Heratio's receipts. */
    public static function view(object $receipt): array
    {
        return ['v' => (int) $receipt->v, 'seq' => (int) $receipt->seq, 'ts' => $receipt->ts, 'prev_hash' => $receipt->prev_hash,
            'payload' => json_decode($receipt->payload, true, 512, JSON_THROW_ON_ERROR), 'kid' => $receipt->kid, 'alg' => $receipt->alg];
    }

    /** A receipt as the review bundle carries it. */
    public static function export(object $receipt): array
    {
        return self::view($receipt) + ['entry_hash' => $receipt->entry_hash, 'signature' => $receipt->signature];
    }

    /**
     * Walk the whole chain, recomputing every hash and checking every signature.
     *
     * @return array{intact: bool, receipts: int, problem: ?string}
     */
    public function verify(): array
    {
        $keys = DB::table('audit_signing_keys')->pluck('public_key', 'kid')->map(fn ($k) => base64_decode($k, true))->all();
        [$expected, $prev] = [0, AuditChain::GENESIS_PREV_HASH];
        foreach (DB::table('decision_receipts')->orderBy('seq')->lazyById(500, 'seq') as $row) {
            $seq = (int) $row->seq;
            $problem = match (true) {
                $seq !== $expected => "expected receipt $expected, found $seq: a receipt is missing",
                $row->prev_hash !== $prev => "receipt $seq does not point to the one before it",
                hash('sha256', JcsEncoder::encode(self::view($row))) !== $row->entry_hash => "receipt $seq does not match its hash: it was changed",
                ! isset($keys[$row->kid]) => "receipt $seq is signed with an unknown key {$row->kid}",
                ! Signer::verifyBase64($row->signature, hex2bin($row->entry_hash), $keys[$row->kid]) => "the signature of receipt $seq is not valid",
                default => null,
            };
            if ($problem !== null) {
                return ['intact' => false, 'receipts' => $seq, 'problem' => $problem];
            }
            [$expected, $prev] = [$seq + 1, $row->entry_hash];
        }

        return ['intact' => true, 'receipts' => $expected, 'problem' => null];
    }

    private function recordIntake(DecisionSystem $system, array $data): DecisionRequest
    {
        $received = isset($data['received_at']) ? CarbonImmutable::parse($data['received_at'])->utc() : CarbonImmutable::now('UTC');
        $request = DecisionRequest::create(['institution_id' => $system->institution_id, 'system_id' => $system->id, 'request_ref' => $data['request_ref'],
            'subject_ref' => $data['subject_ref'], 'request_type' => $data['request_type'] ?? null, 'received_at' => $received,
            'due_at' => $received->addDays($system->decision_period_days)]);
        $this->append('intake', $system->institution_id, ['system' => $system->code, 'request_ref' => $data['request_ref'],
            'subject_ref_sha256' => hash('sha256', (string) $data['subject_ref']), 'received_at' => $received->format('Y-m-d\TH:i:s\Z')], $request->id, null);

        return $request;
    }

    /** The decision record as kept and as hashed: Heratio's record_type decision-record, version 1. */
    private function content(string $id, DecisionSystem $system, DecisionRequest $request, array $data, string $kind): array
    {
        $iso = fn ($v) => $v ? CarbonImmutable::parse($v)->utc()->format('Y-m-d\TH:i:s\Z') : null;
        $human = $data['human_step'];
        $human['involved'] = filter_var($human['involved'], FILTER_VALIDATE_BOOLEAN);
        $reasons = $data['reasons'];
        $reasons['sent'] = filter_var($reasons['sent'], FILTER_VALIDATE_BOOLEAN);

        return array_filter(['record_type' => 'decision-record', 'version' => 1, 'uuid' => $id,
            'system' => ['code' => $system->code, 'name' => $system->name, 'operator' => $system->operator_name],
            'request' => ['ref' => $request->request_ref, 'subject_ref' => $request->subject_ref, 'type' => $request->request_type, 'received_at' => $iso($request->received_at)],
            'decided_at' => $iso($data['decided_at']),
            'outcome' => ['class' => $data['outcome']['class'], 'kind' => $kind, 'code' => $data['outcome']['code'] ?? null, 'summary' => $data['outcome']['summary'] ?? null],
            'inputs' => array_values($data['inputs']),
            'versions' => ['ruleset' => $data['versions']['ruleset'], 'model' => $data['versions']['model'] ?? null, 'configuration' => $data['versions']['configuration'] ?? null],
            'authority' => ($data['authority'] ?? null) ?: $system->authority, 'trace' => array_values($data['trace']), 'human_step' => $human, 'reasons' => $reasons,
            'captured_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z')], fn ($v) => $v !== null);
    }
}
