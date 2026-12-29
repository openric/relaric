<?php

// RelaRiC - the capture API of decision records (openric/relaric#60, after Heratio's CaptureApiController and in its
// shape): a decision system posts one request when it is received and one decision when it is made, with a key of the
// institution that carries the write scope (and, where the system is bound to a key, that key); each is chained and
// signed on receipt, and the signed receipt is returned. An unclassified outcome is refused.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers\Api;

use App\Decisions\CaptureRefused;
use App\Decisions\DecisionCapture;
use App\Http\Controllers\Controller;
use App\Models\DecisionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class DecisionApiController extends Controller
{
    private const MAX_BODY_BYTES = 2_000_000;

    public function __construct(private DecisionCapture $capture) {}

    public function intake(Request $request): JsonResponse
    {
        return $this->handle($request, DecisionCapture::intakeRules(), function (array $data, $user, ?string $keyId) {
            $r = $this->capture->intake($user, $data, $keyId);

            return response()->json(['success' => true, 'created' => $r['created'], 'request' => self::requestView($r['request']),
                'receipt' => self::receipt($r['request']->id, 'intake')], $r['created'] ? 201 : 200);
        });
    }

    public function decision(Request $request): JsonResponse
    {
        return $this->handle($request, DecisionCapture::decisionRules(), function (array $data, $user, ?string $keyId) {
            $record = $this->capture->decision($user, $data, $keyId);

            return response()->json(['success' => true, 'record' => ['uuid' => $record->id, 'outcome_class' => $data['outcome']['class'],
                'content_sha256' => $record->content_sha256, 'retention_until' => $record->retention_until?->toDateString()],
                'receipt' => self::receipt($record->request_id, 'decision')], 201);
        });
    }

    /** The stored state of one request: received, decided or not, and its receipts. */
    public function show(Request $request, string $system, string $ref): JsonResponse
    {
        try {
            $sys = $this->capture->system($request->attributes->get('api_user'), $system, $request->attributes->get('api_key')?->id);
        } catch (CaptureRefused $e) {
            return self::refused($e);
        }
        $row = DecisionRequest::where(['system_id' => $sys->id, 'request_ref' => $ref])->with('record.outcomeClass')->first();
        if ($row === null) {
            return response()->json(['success' => false, 'error' => 'Not Found', 'message' => 'No such request.'], 404);
        }
        $record = $row->record;

        return response()->json(['success' => true, 'request' => self::requestView($row),
            'decision' => $record ? ['uuid' => $record->id, 'outcome_class' => $record->outcomeClass->notation, 'decided_at' => $record->decided_at->utc()->format('Y-m-d\TH:i:s\Z'),
                'content_sha256' => $record->content_sha256, 'disposed' => $record->disposed_at !== null] : null,
            'receipts' => DB::table('decision_receipts')->where('request_id', $row->id)->orderBy('seq')->get()->map(fn ($r) => DecisionCapture::export($r))->all()]);
    }

    private function handle(Request $request, array $rules, callable $store): JsonResponse
    {
        if (strlen((string) $request->getContent()) > self::MAX_BODY_BYTES) {
            return response()->json(['success' => false, 'error' => 'Payload Too Large', 'message' => 'Send the hashes and pointers of large inputs, not the inputs themselves.'], 413);
        }
        $v = Validator::make($request->all(), $rules, DecisionCapture::messages());
        if ($v->fails()) {
            return response()->json(['success' => false, 'error' => 'Unprocessable Entity', 'message' => $v->errors()->first(), 'errors' => $v->errors()], 422);
        }
        try {
            return $store($v->validated(), $request->attributes->get('api_user'), $request->attributes->get('api_key')?->id);
        } catch (CaptureRefused $e) {
            return self::refused($e);
        }
    }

    private static function refused(CaptureRefused $e): JsonResponse
    {
        return response()->json(['success' => false, 'error' => 'Refused', 'message' => $e->getMessage()], $e->status);
    }

    private static function requestView(DecisionRequest $r): array
    {
        return ['request_ref' => $r->request_ref, 'subject_ref' => $r->subject_ref, 'received_at' => $r->received_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'due_at' => $r->due_at?->utc()->format('Y-m-d\TH:i:s\Z')];
    }

    private static function receipt(string $requestId, string $event): ?array
    {
        $row = DB::table('decision_receipts')->where(['request_id' => $requestId, 'event' => $event])->first();

        return $row ? DecisionCapture::export($row) : null;
    }
}
