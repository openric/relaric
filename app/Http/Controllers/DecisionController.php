<?php

// RelaRiC - decision records for records managers (openric/relaric#60, after Heratio's DecisionRecordsController and
// DecisionAdminController): the reports and the requests, one request with its decision and receipts, its review bundle
// or a person's, its record as RiC-O, disposal; the decision systems; legal holds; handover to archival custody. Everything
// needs an account that may delete descriptions, as retention and disposal do (ADR 0015).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Audit\AuditLog;
use App\Decisions\DecisionCapture;
use App\Decisions\DecisionHandover;
use App\Decisions\DecisionLinkedData;
use App\Decisions\DecisionReports;
use App\Decisions\DecisionRetention;
use App\Decisions\ReviewBundle;
use App\Models\ApiKey;
use App\Models\DecisionHold;
use App\Models\DecisionRecord;
use App\Models\DecisionRequest;
use App\Models\DecisionSystem;
use App\Models\DisposalClass;
use App\Support\Vocab;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DecisionController extends Controller
{
    public function index(Request $request): View
    {
        $this->may($request);
        $f = $request->validate(['system' => ['nullable', 'uuid'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'outcome' => ['nullable', 'string', 'max:50'],
            'subject_ref' => ['nullable', 'string', 'max:191']]);
        $reports = new DecisionReports($request->user()->institution_id, $f);
        $requests = $reports->requests()->with('system', 'record.outcomeClass')
            ->when($f['outcome'] ?? null, fn ($q, $v) => $q->whereHas('record.outcomeClass', fn ($q) => $q->where('notation', $v)))
            ->when($f['subject_ref'] ?? null, fn ($q, $v) => $q->where('subject_ref', $v))->orderByDesc('received_at')->paginate(50)->withQueryString();

        return view('decisions.index', ['f' => $f, 'totals' => $reports->totals(), 'byOutcome' => $reports->byOutcomeOverTime(), 'failures' => $reports->failureRates(),
            'overdue' => $reports->overdue(), 'noHuman' => $reports->withoutHumanStep(), 'requests' => $requests, 'systems' => $this->systemsOf($request),
            'labels' => DecisionReports::labels(Vocab::languages())]);
    }

    public function show(Request $request, DecisionRequest $decisionRequest): View
    {
        $this->own($request, $decisionRequest->institution_id);
        $decisionRequest->load('system', 'record.outcomeClass', 'record.disposedBy', 'accession');

        return view('decisions.show', ['req' => $decisionRequest, 'record' => $decisionRequest->record, 'content' => $decisionRequest->record?->captured(),
            'receipts' => DB::table('decision_receipts')->where('request_id', $decisionRequest->id)->orderBy('seq')->get(),
            'hold' => app(DecisionRetention::class)->holding($decisionRequest)]);
    }

    public function bundle(Request $request, DecisionRequest $decisionRequest): BinaryFileResponse
    {
        $this->own($request, $decisionRequest->institution_id);
        $path = app(ReviewBundle::class)->build(collect([$decisionRequest]), 'request '.$decisionRequest->request_ref);

        return response()->download($path, 'decision-bundle-'.$decisionRequest->system->code.'-'.preg_replace('/[^A-Za-z0-9._-]+/', '-', $decisionRequest->request_ref).'.zip',
            ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** Every request of one person, of one system or all. */
    public function subjectBundle(Request $request): BinaryFileResponse|RedirectResponse
    {
        $this->may($request);
        $data = $request->validate(['subject_ref' => ['required', 'string', 'max:191'], 'system' => ['nullable', 'uuid']]);
        $requests = DecisionRequest::where(['institution_id' => $request->user()->institution_id, 'subject_ref' => $data['subject_ref']])
            ->when($data['system'] ?? null, fn ($q, $v) => $q->where('system_id', $v))->orderBy('received_at')->get();
        if ($requests->isEmpty()) {
            return back()->withErrors(['subject_ref' => __('No requests are recorded for this person.')]);
        }

        return response()->download(app(ReviewBundle::class)->build($requests, 'all requests of subject '.$data['subject_ref']), 'decision-bundle-subject.zip',
            ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function linkedData(Request $request, DecisionRecord $decisionRecord): JsonResponse
    {
        $this->own($request, $decisionRecord->institution_id);

        return response()->json(app(DecisionLinkedData::class)->forRecord($decisionRecord), 200, ['Content-Type' => 'application/ld+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function dispose(Request $request, DecisionRecord $decisionRecord): RedirectResponse
    {
        $this->own($request, $decisionRecord->institution_id);
        app(DecisionRetention::class)->dispose($request->user(), $decisionRecord, (string) $request->input('reason'));

        return back()->with('status', __('Decision record disposed of; its hash stays in the signed chain.'));
    }

    public function systems(Request $request, ?DecisionSystem $decisionSystem = null): View
    {
        $this->may($request);
        if ($decisionSystem?->exists) {
            $this->own($request, $decisionSystem->institution_id);
        }
        $institution = $request->user()->institution_id;

        return view('decisions.systems', ['systems' => $this->systemsOf($request), 'editing' => $decisionSystem?->exists ? $decisionSystem : null,
            'classes' => DisposalClass::whereHas('schedule', fn ($q) => $q->where('institution_id', $institution))->where('is_active', true)->orderBy('reference')->get(),
            'keys' => ApiKey::where('institution_id', $institution)->whereNull('revoked_at')->orderBy('name')->get()]);
    }

    public function saveSystem(Request $request, ?DecisionSystem $decisionSystem = null): RedirectResponse
    {
        $this->may($request);
        $institution = $request->user()->institution_id;
        abort_if($decisionSystem?->exists && $decisionSystem->institution_id !== $institution, 404);
        $data = $request->validate(['code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/',
            Rule::unique('decision_systems')->where('institution_id', $institution)->ignore($decisionSystem?->id)],
            'name' => ['required', 'string', 'max:255'], 'operator_name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
            'authority' => ['required', 'string', 'max:5000'], 'decision_period_days' => ['required', 'integer', 'between:1,3650'],
            'disposal_class_id' => ['nullable', 'uuid'], 'api_key_id' => ['nullable', 'uuid', Rule::exists('api_keys', 'id')->where('institution_id', $institution)]]);
        $data['disposal_class_id'] = DisposalClass::whereHas('schedule', fn ($q) => $q->where('institution_id', $institution))->find($data['disposal_class_id'] ?? null)?->id;
        $data['is_active'] = $request->boolean('is_active', true);
        AuditLog::actingAs($request->user(), fn () => $decisionSystem?->exists ? $decisionSystem->update($data)
            : DecisionSystem::create($data + ['institution_id' => $institution, 'created_by_id' => $request->user()->id]));

        return redirect()->route('decisions.systems')->with('status', __('Decision system saved.'));
    }

    public function holds(Request $request): View
    {
        $this->may($request);

        return view('decisions.holds', ['holds' => DecisionHold::where('institution_id', $request->user()->institution_id)->whereNull('released_at')
            ->with('system', 'request', 'placedBy')->orderByDesc('placed_at')->get(), 'systems' => $this->systemsOf($request)]);
    }

    public function hold(Request $request): RedirectResponse
    {
        $this->may($request);
        app(DecisionRetention::class)->hold($request->user(), $request->only(['scope', 'request', 'subject_ref', 'system', 'reason']));

        return back()->with('status', __('Legal hold placed: the records it covers cannot be disposed of until it is released.'));
    }

    public function release(Request $request, DecisionHold $decisionHold): RedirectResponse
    {
        $this->own($request, $decisionHold->institution_id);
        app(DecisionRetention::class)->release($request->user(), $decisionHold, (string) $request->input('reason'));

        return back()->with('status', __('Legal hold released.'));
    }

    public function handoverForm(Request $request): View
    {
        $this->may($request);

        return view('decisions.handover', ['systems' => $this->systemsOf($request)]);
    }

    public function handover(Request $request): RedirectResponse
    {
        $this->may($request);
        $data = $request->validate(DecisionHandover::rules());
        $system = DecisionSystem::where('institution_id', $request->user()->institution_id)->findOrFail($data['system']);
        $result = app(DecisionHandover::class)->handover($request->user(), $system, $data);

        return redirect()->route('accessions.show', $result['accession'])->with('status', trans_choice(':count request handed over as this accession.|:count requests handed over as this accession.', $result['requests'], ['count' => $result['requests']]));
    }

    public function verify(Request $request): RedirectResponse
    {
        $this->may($request);
        $r = app(DecisionCapture::class)->verify();

        return back()->with('status', $r['intact'] ? trans_choice('The chain is whole: :count receipt checked.|The chain is whole: :count receipts checked.', $r['receipts'], ['count' => $r['receipts']])
            : __('The chain is broken: :problem', ['problem' => $r['problem']]));
    }

    private function systemsOf(Request $request)
    {
        return DecisionSystem::where('institution_id', $request->user()->institution_id)->with('disposalClass')->orderBy('name')->get();
    }

    private function may(Request $request): void
    {
        abort_unless($request->user()->may('delete', 'description'), 403);
    }

    private function own(Request $request, string $institutionId): void
    {
        abort_unless($institutionId === $request->user()->institution_id, 404);
        $this->may($request);
    }
}
