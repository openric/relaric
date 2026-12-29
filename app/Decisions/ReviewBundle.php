<?php

// RelaRiC - the review bundle (the "Rule 53 bundle") for one request or for one person's requests (openric/relaric#60,
// after Heratio's ReviewBundleService and in its layout, so the verifier each bundle carries works for both products): for
// each request its decision record, a plain summary, the request as received, its signed receipts and the record as RiC-O
// with PROV-O; then the signing key, the offline verifier (Heratio's verify.php with the RFC 8785 encoder of
// ahg-inference-receipts, of which RelaRiC's is a copy with only its namespace changed), a README, and a manifest of the
// SHA-256 of every file. One ZIP, made in seconds.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Decisions;

use App\Audit\AuditChain;
use App\Models\DecisionRecord;
use App\Models\DecisionRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

final class ReviewBundle
{
    public function __construct(private DecisionLinkedData $linkedData) {}

    /** @param Collection<int, DecisionRequest> $requests @return string the path of a temporary ZIP */
    public function build(Collection $requests, string $scope): string
    {
        $files = [];
        foreach ($requests as $request) {
            foreach ($this->requestFiles($request) as $name => $body) {
                $files['decisions/'.$this->folder($request).'/'.$name] = $body;
            }
        }
        $key = AuditChain::signer()->keyPair();
        $files['public-key.json'] = self::json(['kid' => $key->kid(), 'alg' => AuditChain::ALG, 'public_key_base64' => $key->publicKeyBase64()]);
        $files['verify.php'] = (string) file_get_contents(resource_path('decisions/verify.php'));
        $files['lib/JcsEncoder.php'] = str_replace('namespace App\\Audit\\Crypto;', 'namespace AhgInferenceReceipts;', (string) file_get_contents(app_path('Audit/Crypto/JcsEncoder.php')));
        $files['README.md'] = self::readme($scope, $requests->count());
        $manifest = ['generated_at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z'), 'scope' => $scope, 'files' => array_map(fn ($body) => hash('sha256', $body), $files)];
        $files['manifest.json'] = self::json($manifest);
        $path = tempnam(sys_get_temp_dir(), 'decision-bundle-');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException(__('The review bundle could not be written.'));
        }
        foreach ($files as $name => $body) {
            $zip->addFromString($name, $body);
        }
        $zip->close();

        return $path;
    }

    /** @return array<string, string> file name and contents */
    private function requestFiles(DecisionRequest $request): array
    {
        $request->loadMissing('system', 'record.outcomeClass.broader');
        [$system, $record] = [$request->system, $request->record];
        $receipts = DB::table('decision_receipts')->where('request_id', $request->id)->orderBy('seq')->get()->map(fn ($r) => DecisionCapture::export($r))->all();
        $files = ['request.json' => self::json(['system' => $system->code, 'system_name' => $system->name, 'operator' => $system->operator_name,
            'request_ref' => $request->request_ref, 'subject_ref' => $request->subject_ref, 'request_type' => $request->request_type,
            'received_at' => $request->received_at->utc()->format('Y-m-d\TH:i:s\Z'), 'decision_due_by' => $request->due_at?->utc()->format('Y-m-d\TH:i:s\Z')]),
            'receipts.json' => self::json($receipts)];
        $content = $record?->captured();
        if ($content !== null) {
            $files['decision-record.json'] = self::json($content);
            $files['linked-data.jsonld'] = self::json($this->linkedData->forRecord($record));
        }
        $files['summary.md'] = self::summary($request, $record, $content);

        return $files;
    }

    private static function summary(DecisionRequest $request, ?DecisionRecord $record, ?array $content): string
    {
        $system = $request->system;
        $lines = ['# Decision record summary - '.$request->request_ref, '', '- Decision system: '.$system->name.' ('.$system->code.'), operated by '.$system->operator_name,
            '- Person (subject reference): '.$request->subject_ref, '- Request received: '.$request->received_at->utc()->format('Y-m-d H:i').' UTC'];
        if ($record === null) {
            $overdue = $request->due_at !== null && $request->due_at->isPast();
            $lines[] = '- Decision: none recorded'.($overdue ? ' (the period allowed ended '.$request->due_at->utc()->format('Y-m-d H:i').' UTC)' : '');

            return implode("\n", $lines)."\n";
        }
        if ($content === null) {
            $lines[] = '- Decision record '.$record->id.' was disposed of on '.$record->disposed_at->utc()->format('Y-m-d').' under its disposal class. Its content hash '.$record->content_sha256.' remains in the signed chain.';

            return implode("\n", $lines)."\n";
        }
        [$human, $reasons, $versions] = [$content['human_step'] ?? [], $content['reasons'] ?? [], $content['versions'] ?? []];

        return implode("\n", array_merge($lines, [
            '- Decided: '.($content['decided_at'] ?? ''),
            '- Outcome: '.$record->outcomeClass->label(['en']).' (kind: '.($content['outcome']['kind'] ?? '').')'.(! empty($content['outcome']['summary']) ? ' - '.$content['outcome']['summary'] : ''),
            '- Rule-set version: '.($versions['ruleset'] ?? ''), '- Model version: '.(($versions['model'] ?? null) ?: 'none'), '- Configuration version: '.(($versions['configuration'] ?? null) ?: 'none'),
            '', '## Authority', '', (string) ($content['authority'] ?? ''),
            '', '## Human step', '',
            ! empty($human['involved'])
                ? 'A person took part: '.($human['role'] ?? '').' - '.($human['action'] ?? '').(! empty($human['actor']) ? ' ('.$human['actor'].')' : '').(! empty($human['at']) ? ', '.$human['at'] : '')
                : 'No person took part. Statement from the system: '.($human['statement'] ?? ''),
            '', '## Reasons sent to the person', '',
            ! empty($reasons['sent'])
                ? (string) ($reasons['text'] ?? '').(! empty($reasons['sent_at']) ? "\n\nSent ".$reasons['sent_at'].(! empty($reasons['channel']) ? ' by '.$reasons['channel'] : '') : '')
                : 'No reasons were sent.',
            '', '## Integrity', '', 'Record '.$record->id.', content SHA-256 '.$record->content_sha256.'. See receipts.json and run verify.php.',
        ]))."\n";
    }

    private static function readme(string $scope, int $count): string
    {
        return implode("\n", ['# Decision records review bundle', '',
            'Scope: '.$scope.' ('.$count.' request(s)). Generated '.CarbonImmutable::now('UTC')->format('j F Y H:i').' UTC by RelaRiC.', '',
            'This bundle is the record of proceedings for the decision(s) named above, as captured from the decision system at the moment each request was received and each decision was made. It is the kind of record a decision-maker must produce when a decision is taken on review (for example under Uniform Rule 53(1)(b) in South Africa).', '',
            '## Contents', '',
            '- decisions/<request>/decision-record.json - the decision record: inputs (or their hashes and pointers), rule-set, model and configuration versions in force, the authority, the processing trace, the outcome and its class, the human step (or the statement that there was none) and the reasons sent to the person.',
            '- decisions/<request>/summary.md - the same in plain language.',
            '- decisions/<request>/request.json - the request as received (intake).',
            '- decisions/<request>/receipts.json - the signed receipts for the intake, the decision and any disposal.',
            '- decisions/<request>/linked-data.jsonld - the record as RiC-O with PROV-O.',
            '- manifest.json - SHA-256 of every other file; public-key.json - the signing key; verify.php and lib/ - the offline verifier.', '',
            '## How to verify', '',
            'With PHP 8.1 or later (sodium extension), unpack the bundle and run `php verify.php` in its folder. No network or database is needed. It checks every file against manifest.json, recomputes each receipt hash from its canonical form (RFC 8785) and verifies its Ed25519 signature, and checks that each decision record hashes to the value its signed receipt carries. It ends with RESULT: VERIFIED. The same verifier checks bundles from Heratio.', '',
            'Each receipt also carries the hash of the receipt before it in the installation\'s chain (prev_hash). The continuity of the whole chain is checked on the RelaRiC server with `php artisan relaric:decisions:verify`.', '',
            'Making or auditing the decisions themselves, and legal advice, are outside what this bundle provides.'])."\n";
    }

    private function folder(DecisionRequest $request): string
    {
        return $request->system->code.'-'.(trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $request->request_ref), '-') ?: $request->id);
    }

    private static function json(mixed $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }
}
