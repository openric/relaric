<?php

// RelaRiC - the manifest and decision exchange format of a transfer offer, as a file and over the API, so a department
// running Heratio, RelaRiC or another records system can submit offers and receive decisions (openric/relaric#64).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The same documents as Heratio's ahg-transfer TransferExchangeService (heratio#1855), so either system can be the
// archive for a department on the other:
//
// Manifest (JSON, format heratio-transfer-manifest/1):
//   {"format": "heratio-transfer-manifest/1", "body": "<body code>", "destination": "<destination code>",
//    "reference": "<department's own reference>", "title": "...", "description": "...", "custodial_history": "...",
//    "rights_statement": "...", "disposal_authority": "...",
//    "lines": [{"reference", "title", "dates", "extent", "format", "disposal_authority", "schedule_code",
//               "access_restrictions", "condition", "record_id"}]}
// A CSV manifest carries the lines only, one a row, with those column names in its header row.
//
// Decision (JSON, format heratio-transfer-decision/1): the offer, its status, and per line the decision, the reason,
// who decided and when, the department's answer to a query, and what happened to a line not taken on. Changed: the
// accession and record identifiers are RelaRiC's UUIDs, where Heratio's are numbers; record_id may also be an IRI.

namespace App\Transfers;

use App\Models\Institution;
use App\Models\TransferBody;
use App\Models\TransferDestination;
use App\Models\TransferOffer;
use App\Models\TransferOfferLine;
use Illuminate\Validation\ValidationException;

class TransferExchange
{
    public const MANIFEST_FORMAT = 'heratio-transfer-manifest/1';

    public const DECISION_FORMAT = 'heratio-transfer-decision/1';

    /** A JSON manifest as submit() input. Body and destination are named by code. */
    public function fromManifest(Institution $institution, array $doc): array
    {
        if (($doc['format'] ?? self::MANIFEST_FORMAT) !== self::MANIFEST_FORMAT) {
            throw ValidationException::withMessages(['format' => __('Unknown manifest format.')]);
        }
        $body = ($code = trim((string) ($doc['body'] ?? ''))) === '' ? null : TransferBody::where(['institution_id' => $institution->id, 'code' => $code])->first();
        $destination = ($code = trim((string) ($doc['destination'] ?? ''))) === '' ? null : TransferDestination::where(['institution_id' => $institution->id, 'code' => $code])->first();
        if (trim((string) ($doc['destination'] ?? '')) !== '' && $destination === null) {
            throw ValidationException::withMessages(['destination' => __('Unknown destination code.')]);
        }
        $data = ['body' => $body, 'destination' => $destination, 'external_reference' => $doc['reference'] ?? null, 'lines' => $this->lines((array) ($doc['lines'] ?? []))];
        foreach (['title', 'description', 'custodial_history', 'rights_statement', 'disposal_authority'] as $field) {
            $data[$field] = is_scalar($doc[$field] ?? null) ? (string) $doc[$field] : null;
        }

        return $data;
    }

    /** Lines from an uploaded file: a JSON manifest (its lines) or a CSV with a header row. */
    public function linesFromFile(string $path): array
    {
        $text = (string) file_get_contents($path);
        $text = str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
        $json = json_decode($text, true);
        if (is_array($json)) {
            return $this->lines((array) ($json['lines'] ?? $json));
        }
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $text);
        rewind($handle);
        $head = array_map(fn ($h) => strtolower(trim((string) $h)), fgetcsv($handle, escape: '') ?: []);
        $rows = [];
        while (($r = fgetcsv($handle, escape: '')) !== false) {
            if (count(array_filter($r, fn ($v) => trim((string) $v) !== '')) > 0 && $head !== []) {
                $rows[] = array_combine($head, array_pad(array_slice($r, 0, count($head)), count($head), null));
            }
        }
        fclose($handle);

        return $this->lines($rows);
    }

    private function lines(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            if (! is_array($r)) {
                continue;
            }
            $line = [];
            foreach ([...array_keys(TransferOffers::LINE_FIELDS), 'record_id'] as $name) {
                $value = $r[$name] ?? $r[TransferOffers::LINE_FIELDS[$name] ?? $name] ?? null;
                $line[$name] = is_scalar($value) ? (string) $value : null;
            }
            $out[] = $line;
        }

        return $out;
    }

    /** The decision document for the department. */
    public function decision(TransferOffer $offer): array
    {
        $offer->loadMissing('body', 'destination', 'status', 'lines.decision', 'lines.reason', 'lines.decidedBy');
        $decisions = TransferOffers::choices('transfer-line-decision');
        $reasons = TransferOffers::choices('transfer-decline-reason');
        $open = $offer->state() === 'submitted';

        return [
            'format' => self::DECISION_FORMAT,
            'reference' => $offer->reference,
            'external_reference' => $offer->external_reference,
            'body' => $offer->body->code,
            'destination' => $offer->destination?->code,
            'status' => $offer->state(),
            'status_label' => TransferOffers::choices('transfer-offer-status')[$offer->state()] ?? $offer->state(),
            'decided_at' => $offer->decided_at?->toIso8601String(),
            'transfer_due' => $offer->transfer_due?->toDateString(),
            'accession_id' => $offer->accession_id,
            'lines' => $offer->lines->map(fn (TransferOfferLine $l) => [
                'line_no' => $l->line_no, 'reference' => $l->reference, 'title' => $l->title,
                'decision' => $open ? null : $l->choice(),
                'decision_label' => $open || ! $l->choice() ? null : ($decisions[$l->choice()] ?? $l->choice()),
                'reason' => $open ? null : $l->reason?->notation,
                'reason_label' => $open || ! $l->reason ? null : ($reasons[$l->reason->notation] ?? $l->reason->notation),
                'note' => $open ? null : $l->reason_note, 'decided_by' => $open ? null : $l->decidedBy?->name, 'decided_at' => $open ? null : $l->decided_at?->toIso8601String(),
                'department_answer' => $l->department_answer, 'returned' => $l->return_note, 'disposal_action_id' => $l->disposal_action_id,
            ])->all(),
        ];
    }
}
