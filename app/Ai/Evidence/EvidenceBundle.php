<?php

// RelaRiC - the portable evidence bundle of a description's AI history (openric/relaric#59), after Heratio's
// EvidenceBundleBuilder and in the same format, so that one stand-alone verifier (tools/evidence-verifier) checks the
// bundles of both, offline, against the keys the institution publishes at /.well-known/ai-inference-pubkey:
//   - receipts: the signed receipts of every inference in the history, as the log keeps them, and the chain links (seq,
//     prev_hash, entry_hash, kid, signature) from the first to the last, showing they sit in one unbroken chain;
//   - items: the description, each contribution with its stated review status, each person's decision, and every
//     version of a review policy in force when a contribution was made;
//   - keys: the installation's signing keys, current and retired;
//   - manifest: the SHA-256 (of RFC 8785 JSON) of every item, the receipts, the keys and the README, signed with the
//     installation's Ed25519 key over "relaric-evidence-bundle/v1\n" and the manifest's hash in hex. The prefix keeps a
//     bundle's signature from being taken for a receipt's, which is over 32 raw bytes.
// Changed from Heratio: the format is named relaric-evidence-bundle; a receipt's output hash is its output_hash, as
// RelaRiC's log signed it from the start; a person's decision is the proposal they reviewed, covered by the signed
// manifest, as RelaRiC does not sign review decisions as receipts of their own.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Ai\Evidence;

use App\Ai\Inferences;
use App\Audit\AuditChain;
use App\Audit\Crypto\JcsEncoder;
use App\Models\Institution;
use App\Models\RecordResource;
use Illuminate\Support\Facades\DB;

final class EvidenceBundle
{
    public const FORMAT = 'relaric-evidence-bundle';

    public const CONTEXT = 'relaric-evidence-bundle/v1';

    // ponytail: the links between receipts are sent for spans of up to this many; past it only each receipt's own link
    // is sent and the bundle says continuity was not included. Upgrade path: signed checkpoints over the chain.
    public const MAX_CHAIN_LINKS = 20000;

    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    public function __construct(private RecordAiHistory $history) {}

    /** SHA-256 of a value's RFC 8785 form, taken over its JSON as the verifier reads it. */
    public static function digest(mixed $value): string
    {
        return hash('sha256', JcsEncoder::encode(json_decode(json_encode($value, self::JSON))));
    }

    /** The signing keys, as /.well-known/ai-inference-pubkey publishes them. */
    public static function keys(): array
    {
        return DB::table('audit_signing_keys')->orderBy('created_at')->get()->map(fn ($k) => ['kid' => $k->kid, 'alg' => AuditChain::ALG,
            'public_key_hex' => bin2hex((string) base64_decode($k->public_key, true)), 'status' => $k->retired_at === null ? 'active' : 'retired',
            'created_at' => AuditChain::timestamp(new \DateTimeImmutable($k->created_at)), 'retired_at' => $k->retired_at === null ? null : AuditChain::timestamp(new \DateTimeImmutable($k->retired_at))])->all();
    }

    /** The bundle of one description, with reviewers named or withheld. */
    public function build(RecordResource $record, bool $names): array
    {
        $who = fn ($user) => $user === null ? null : ($names ? $user->name : 'withheld');
        $institution = Institution::findOrFail($record->institution_id);
        $title = (string) $record->described('title', [$record->originalLanguage('title')]);
        $items = ['record:'.$record->id => ['type' => 'record', 'id' => $record->id, 'iri' => $record->iri, 'title' => $title,
            'reference_code' => $record->referenceCode()]];
        $seqs = [];
        foreach ($this->history->contributions($record) as $c) {
            [$inference, $proposal] = [$c['inference'], $c['proposal']];
            $seqs[] = $inference->seq;
            $policy = $c['policy'] === null ? null : 'policy:'.$c['policy']->id;
            if ($c['policy'] !== null) {
                $items[$policy] = ['type' => 'policy', 'service' => $inference->service->notation, 'valid_from' => AuditChain::timestamp(new \DateTimeImmutable($c['policy']->valid_from)),
                    'policy' => json_decode($c['policy']->policy, true), 'policy_sha256' => $c['policy']->policy_hash];
            }
            $decision = null;
            if ($proposal !== null && $c['status'] !== 'awaiting_review') {
                $decision = 'decision:'.$proposal->id;
                $items[$decision] = ['type' => 'decision', 'contribution' => 'contribution:'.$c['id'], 'decision' => $c['status'], 'proposed_value' => $proposal->value,
                    'accepted_value' => $proposal->accepted_value, 'note' => $proposal->review_note, 'by' => $who($proposal->reviewedBy),
                    'at' => $proposal->reviewed_at === null ? null : AuditChain::timestamp(new \DateTimeImmutable($proposal->reviewed_at))];
            }
            $items['contribution:'.$c['id']] = ['type' => 'contribution', 'record' => 'record:'.$record->id, 'service' => $inference->service->notation,
                'model' => $inference->model, 'model_version' => $inference->model_version, 'field' => $proposal?->element?->notation ?? $inference->field,
                'occurred_at' => AuditChain::timestamp($inference->occurred_at), 'succeeded' => $inference->succeeded, 'error' => $inference->error,
                'output_excerpt' => $inference->output_excerpt, 'output_sha256' => $inference->output_hash, 'proposal' => $proposal?->id,
                'receipt' => ['seq' => $inference->seq, 'entry_hash' => $inference->entry_hash],
                'review' => ['status' => $c['status'], 'label' => RecordAiHistory::label($c['status']), 'policy' => $policy, 'decision' => $decision]];
        }
        ksort($items);

        $seqs = array_values(array_unique($seqs));
        $receipts = DB::table('ai_inferences')->whereIn('seq', $seqs)->orderBy('seq')->get()
            ->map(fn ($row) => Inferences::signingView((array) $row) + ['entry_hash' => $row->entry_hash, 'signature' => $row->signature])->all();
        $complete = $seqs === [] || max($seqs) - min($seqs) < self::MAX_CHAIN_LINKS;
        $links = DB::table('ai_inferences')->select(['seq', 'prev_hash', 'entry_hash', 'kid', 'signature'])->orderBy('seq')
            ->when($complete, fn ($q) => $q->whereBetween('seq', [$seqs === [] ? 0 : min($seqs), $seqs === [] ? -1 : max($seqs)]), fn ($q) => $q->whereIn('seq', $seqs))
            ->get()->map(fn ($l) => ['seq' => (int) $l->seq, 'prev_hash' => $l->prev_hash, 'entry_hash' => $l->entry_hash, 'kid' => $l->kid, 'signature' => $l->signature])->all();
        $keys = self::keys();
        $readme = self::readme($record->iri, $title, $institution->name, count($receipts));
        $manifest = ['format' => self::FORMAT, 'version' => 1, 'generated_at' => AuditChain::timestamp(new \DateTimeImmutable('now')),
            'institution' => $institution->name, 'records' => [$record->iri],
            'items' => array_map(fn ($id) => ['id' => $id, 'sha256' => self::digest($items[$id])], array_keys($items)),
            'receipts' => array_map(fn ($r) => ['seq' => $r['seq'], 'entry_hash' => $r['entry_hash']], $receipts),
            'chain' => ['first' => $seqs === [] ? null : min($seqs), 'last' => $seqs === [] ? null : max($seqs), 'links' => count($links), 'complete' => $complete],
            'keys_sha256' => self::digest($keys), 'readme_sha256' => self::digest($readme)];
        $signer = AuditChain::signer();

        return ['format' => self::FORMAT, 'version' => 1, 'readme' => $readme, 'manifest' => $manifest,
            'manifest_signature' => ['kid' => $signer->keyPair()->kid(), 'alg' => AuditChain::ALG, 'signature' => $signer->signBase64(self::CONTEXT."\n".self::digest($manifest))],
            'keys' => $keys, 'items' => (object) $items, 'receipts' => $receipts, 'chain_links' => $links];
    }

    public static function json(array $bundle): string
    {
        return json_encode($bundle, self::JSON | JSON_PRETTY_PRINT)."\n";
    }

    private static function readme(string $iri, string $title, string $institution, int $receipts): string
    {
        return implode("\n", [
            'Evidence of the AI history of a description, from RelaRiC.',
            '',
            "Description: {$title} ({$iri})",
            "Institution: {$institution}",
            "Receipts: {$receipts}",
            '',
            'Each contribution names the inference that made it, signed by the institution in an append-only, hash-chained log,',
            'and states what a person did with it: accepted, edited, rejected, awaiting review, or not reviewed when nothing was',
            'proposed from it, so it changed nothing. The review policy in force on the day is included with its hash.',
            '',
            'To check it with no network and no RelaRiC code, fetch the published keys once from',
            'https://<this site>/.well-known/ai-inference-pubkey and run the open verifier:',
            '  php verify.php this-file.json --keys published-keys.json',
            'or open the verifier page (/evidence/verifier), which runs in the browser and uploads nothing.',
            '',
            'It shows that the receipts were signed by the named key and are unchanged, and that the rest of the bundle is',
            'unchanged since the institution signed it. It is evidence, not a certificate of legal compliance.',
        ]);
    }
}
