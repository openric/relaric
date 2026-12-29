<?php

// RelaRiC - transfer offers over the API, for a department's own system (openric/relaric#64; the endpoints of
// Heratio's TransferApiController, heratio#1855, under RelaRiC's /api):
//
//   POST /api/ric/v1/transfer/offers                              submit a manifest (heratio-transfer-manifest/1)
//   GET  /api/ric/v1/transfer/offers                              the offers the caller may see, with status
//   GET  /api/ric/v1/transfer/offers/{reference}                  the decision (heratio-transfer-decision/1)
//   POST /api/ric/v1/transfer/offers/{reference}/lines/{n}/answer  answer a query on a line
//
// The caller acts for the transferring body: an API key bound to the body, a key of one of its records officers, or
// of archive staff.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\TransferBody;
use App\Models\TransferOffer;
use App\Transfers\TransferExchange;
use App\Transfers\TransferOffers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TransferApiController extends Controller
{
    public function __construct(private TransferOffers $offers, private TransferExchange $exchange) {}

    public function submit(Request $request): JsonResponse
    {
        $user = $request->attributes->get('api_user');
        try {
            $data = $this->exchange->fromManifest(Institution::findOrFail($user->institution_id), (array) $request->json()->all());
            if (! $data['body'] || ! TransferOffers::mayActFor($user, $data['body'], $this->keyId($request))) {
                return response()->json(['error' => __('This caller may not submit offers for that transferring body.')], 403);
            }
            $offer = $this->offers->submit(Institution::findOrFail($user->institution_id), $data, $user, 'api');
        } catch (ValidationException $e) {
            return response()->json(['error' => __('The manifest was not accepted.'), 'errors' => $e->errors()], 422);
        }

        return response()->json($this->exchange->decision($offer), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->attributes->get('api_user');
        $ids = TransferOffers::bodyIds($user);
        $keyBodies = TransferBody::where(['institution_id' => $user->institution_id, 'api_key_id' => $this->keyId($request)])->pluck('id')->all();
        $offers = TransferOffer::where('institution_id', $user->institution_id)
            ->when($ids !== null, fn ($q) => $q->whereIn('body_id', array_merge($ids, $keyBodies) ?: ['00000000-0000-0000-0000-000000000000']))
            ->with('status')->orderByDesc('created_at')->limit(500)->get();

        return response()->json(['offers' => $offers->map(fn (TransferOffer $o) => ['reference' => $o->reference, 'external_reference' => $o->external_reference, 'title' => $o->title,
            'status' => $o->state(), 'submitted_at' => $o->submitted_at?->toIso8601String(), 'decided_at' => $o->decided_at?->toIso8601String(),
            'transfer_due' => $o->transfer_due?->toDateString()])->all()]);
    }

    public function decision(Request $request, string $reference): JsonResponse
    {
        $offer = $this->find($request, $reference);

        return $offer ? response()->json($this->exchange->decision($offer)) : response()->json(['error' => __('No such offer.')], 404);
    }

    public function answer(Request $request, string $reference, int $lineNo): JsonResponse
    {
        $offer = $this->find($request, $reference);
        $line = $offer?->lines()->where('line_no', $lineNo)->first();
        if (! $line) {
            return response()->json(['error' => __('No such offer.')], 404);
        }
        try {
            $this->offers->answerQuery($line, (string) $request->input('answer'), $request->attributes->get('api_user'));
        } catch (ValidationException $e) {
            return response()->json(['error' => __('The answer was not accepted.'), 'errors' => $e->errors()], 422);
        }

        return response()->json($this->exchange->decision($offer->fresh()));
    }

    private function find(Request $request, string $reference): ?TransferOffer
    {
        $user = $request->attributes->get('api_user');
        $offer = TransferOffer::where(['institution_id' => $user->institution_id, 'reference' => $reference])->with('body')->first();

        return $offer && TransferOffers::mayActFor($user, $offer->body, $this->keyId($request)) ? $offer : null;
    }

    private function keyId(Request $request): ?string
    {
        return $request->attributes->get('api_key')?->id;
    }
}
