<?php

// RelaRiC - the screens of transfer offer and selection (openric/relaric#64, twin of heratio#1855): offers a records
// officer may see for their bodies and archive staff for all, a new offer typed in or from a manifest file, the
// selection line by line, the decision, packaging, receipt, ingest, the report and the set-up.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Models\ApiKey;
use App\Models\Repository;
use App\Models\SharePointConnection;
use App\Models\TransferBody;
use App\Models\TransferDestination;
use App\Models\TransferOffer;
use App\Models\TransferOfferLine;
use App\Models\TransferReceiptIssue;
use App\Models\User;
use App\Support\Vocab;
use App\Transfers\SharePoint;
use App\Transfers\TransferExchange;
use App\Transfers\TransferOffers;
use App\Transfers\TransferReceipts;
use App\Transfers\TransferSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TransferController extends Controller
{
    public function __construct(private TransferOffers $offers, private TransferReceipts $receipts, private TransferExchange $exchange) {}

    public function index(Request $request): View
    {
        $ids = $this->actsFor($request);
        $status = (string) $request->query('status', '');
        $offers = TransferOffer::where('institution_id', $request->user()->institution_id)
            ->when($ids !== null, fn ($q) => $q->whereIn('body_id', $ids ?: ['00000000-0000-0000-0000-000000000000']))
            ->when($status !== '', fn ($q) => $q->whereHas('status', fn ($s) => $s->where('notation', $status)))
            ->with('body', 'destination', 'status')->withCount('lines')->orderByDesc('created_at')->paginate(30)->withQueryString();

        return view('transfers.index', ['offers' => $offers, 'status' => $status, 'statuses' => TransferOffers::choices('transfer-offer-status'), 'staff' => $ids === null]);
    }

    public function create(Request $request): View
    {
        $ids = $this->actsFor($request);

        return view('transfers.create', ['bodies' => $this->bodies($request, $ids), 'destinations' => TransferDestination::where(['institution_id' => $request->user()->institution_id, 'is_active' => true])->orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $ids = $this->actsFor($request);
        $request->validate(['body' => ['required', 'uuid'], 'destination' => ['nullable', 'uuid'], 'title' => ['required', 'string', 'max:2000'], 'manifest' => ['nullable', 'file', 'max:20480'],
            'lines' => ['nullable', 'array', 'max:200'], 'external_reference' => ['nullable', 'string', 'max:100']]);
        $body = $this->bodies($request, $ids)->firstWhere('id', $request->input('body')) ?? abort(403);
        $lines = $request->file('manifest') ? $this->exchange->linesFromFile($request->file('manifest')->getRealPath()) : (array) $request->input('lines', []);
        $offer = $this->offers->submit($request->user()->institution, ['body' => $body,
            'destination' => $request->filled('destination') ? TransferDestination::where('institution_id', $request->user()->institution_id)->find($request->input('destination')) ?? abort(404) : null,
            'lines' => $lines] + $request->only('title', 'description', 'custodial_history', 'rights_statement', 'disposal_authority', 'external_reference'),
            $request->user(), $request->file('manifest') ? 'file' : 'portal');

        return redirect()->route('transfers.show', $offer)->with('status', __('Offer :ref submitted with :n lines.', ['ref' => $offer->reference, 'n' => $offer->lines()->count()]));
    }

    public function show(Request $request, TransferOffer $offer): View
    {
        $this->visible($request, $offer);
        $offer->load('body', 'destination.repository', 'status', 'accession', 'record', 'package', 'decidedBy', 'lines.decision', 'lines.reason', 'lines.decidedBy', 'lines.sourceRecord', 'lines.record', 'issues.kind', 'issues.resolvedBy');

        return view('transfers.show', ['offer' => $offer, 'staff' => TransferOffers::isStaff($request->user()), 'decisions' => TransferOffers::choices('transfer-line-decision'),
            'reasons' => TransferOffers::choices('transfer-decline-reason'), 'statuses' => TransferOffers::choices('transfer-offer-status')]);
    }

    public function decide(Request $request, TransferOffer $offer, TransferOfferLine $line): RedirectResponse
    {
        $this->visible($request, $offer);
        abort_unless($line->offer_id === $offer->id, 404);
        $this->offers->decideLine($line, $request->only('decision', 'reason', 'reason_note'), $request->user());

        return redirect()->to(route('transfers.show', $offer).'#line-'.$line->line_no)->with('status', __('Line :n decided.', ['n' => $line->line_no]));
    }

    public function answer(Request $request, TransferOffer $offer, TransferOfferLine $line): RedirectResponse
    {
        $this->visible($request, $offer);
        abort_unless($line->offer_id === $offer->id, 404);
        $this->offers->answerQuery($line, (string) $request->input('answer'), $request->user());

        return redirect()->to(route('transfers.show', $offer).'#line-'.$line->line_no)->with('status', __('Answer sent.'));
    }

    /** decision, withdraw, package, transmitted, close or ingest. */
    public function step(Request $request, TransferOffer $offer, string $step): RedirectResponse
    {
        $this->visible($request, $offer);
        $user = $request->user();
        $message = match ($step) {
            'decision' => [$this->offers->sendDecision($offer, $user), __('Selection sent to the department.')][1],
            'withdraw' => [$this->offers->withdraw($offer, $request->input('reason'), $user), __('Offer withdrawn.')][1],
            'package' => [$this->receipts->package($offer, $user), __('The selected items are packaged.')][1],
            'transmitted' => [$this->receipts->markTransmitted($offer, $user), __('Marked as sent to the archive.')][1],
            'close' => [$this->receipts->closeReceipt($offer, $user), __('Receipt closed.')][1],
            'ingest' => ($done = $this->receipts->ingest($offer, $user)) && $done->package_id ? __('Ingested as accession :number, with its descriptions and an AIP.', ['number' => $done->accession->number()])
                : __('Ingested as accession :number, with its descriptions. The AIP could not be built; build it from the description.', ['number' => $done->accession->number()]),
        };

        return redirect()->route('transfers.show', $offer)->with('status', $message);
    }

    public function receive(Request $request, TransferOffer $offer): RedirectResponse
    {
        $this->visible($request, $offer);
        $request->validate(['package' => ['nullable', 'file', 'max:'.((int) config('workspace.max_upload_megabytes') * 1024)]]);
        $file = $request->file('package');
        $issues = $this->receipts->receive($offer, $file?->getRealPath(), $file?->getClientOriginalName(), $request->user());

        return redirect()->route('transfers.show', $offer)->with('status', $issues->isEmpty() ? __('Received: everything selected came, and nothing else.')
            : trans_choice(':count discrepancy found; record how each is resolved.|:count discrepancies found; record how each is resolved.', $issues->count(), ['count' => $issues->count()]));
    }

    public function resolve(Request $request, TransferOffer $offer, TransferReceiptIssue $issue): RedirectResponse
    {
        $this->visible($request, $offer);
        abort_unless($issue->offer_id === $offer->id, 404);
        $this->receipts->resolveIssue($issue, (string) $request->input('resolution'), $request->user());

        return redirect()->route('transfers.show', $offer)->with('status', __('Resolution recorded.'));
    }

    public function package(Request $request, TransferOffer $offer): BinaryFileResponse
    {
        $this->visible($request, $offer);
        $path = $this->receipts->packageFile($offer);
        abort_unless($path && is_file($path), 404);

        return response()->download($path, $offer->reference.'.tar.gz', ['Content-Type' => 'application/gzip']);
    }

    /** The decision document (heratio-transfer-decision/1) for a department's own system. */
    public function decision(Request $request, TransferOffer $offer): JsonResponse
    {
        $this->visible($request, $offer);

        return response()->json($this->exchange->decision($offer), 200, ['Content-Disposition' => 'attachment; filename="'.$offer->reference.'-decision.json"'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    public function report(Request $request): View
    {
        abort_unless(TransferOffers::isStaff($request->user()), 403);

        return view('transfers.report', $this->receipts->report($request->user()->institution_id) + ['statuses' => TransferOffers::choices('transfer-offer-status'),
            'decisions' => TransferOffers::choices('transfer-line-decision'), 'reasons' => TransferOffers::choices('transfer-decline-reason')]);
    }

    public function setup(Request $request): View
    {
        $this->mayManage($request);
        $institution = $request->user()->institution_id;

        return view('transfers.setup', ['bodies' => TransferBody::where('institution_id', $institution)->with('officers', 'apiKey')->orderBy('name')->get(),
            'destinations' => TransferDestination::where('institution_id', $institution)->with('level', 'repository')->orderBy('name')->get(),
            'levels' => TransferOffers::choices('transfer-destination-level'), 'users' => User::where('institution_id', $institution)->whereNull('disabled_at')->orderBy('name')->get(),
            'keys' => ApiKey::where('institution_id', $institution)->whereNull('revoked_at')->orderBy('name')->get(),
            'repositories' => Repository::where('institution_id', $institution)->whereNull('deleted_at')->get(),
            'connections' => SharePointConnection::where('institution_id', $institution)->orderBy('label')->get()]);
    }

    public function saveBody(Request $request, ?TransferBody $body = null): RedirectResponse
    {
        $this->mayManage($request);
        abort_if($body && $body->institution_id !== $request->user()->institution_id, 404);
        app(TransferSetup::class)->saveBody($request->user()->institution, $request->all(), $request->user(), $body);

        return redirect()->route('transfers.setup')->with('status', __('Transferring body saved.'));
    }

    public function saveDestination(Request $request, ?TransferDestination $destination = null): RedirectResponse
    {
        $this->mayManage($request);
        abort_if($destination && $destination->institution_id !== $request->user()->institution_id, 404);
        app(TransferSetup::class)->saveDestination($request->user()->institution, $request->all(), $request->user(), $destination);

        return redirect()->route('transfers.setup')->with('status', __('Destination saved.'));
    }

    /** Offer a SharePoint folder (#76): archive staff only, as the connection reads every site it is granted. */
    public function sharePointCreate(Request $request): View
    {
        abort_unless(TransferOffers::isStaff($request->user()), 403);
        $institution = $request->user()->institution_id;

        return view('transfers.sharepoint', ['connections' => SharePointConnection::where(['institution_id' => $institution, 'is_active' => true])->orderBy('label')->get(),
            'bodies' => $this->bodies($request, null), 'destinations' => TransferDestination::where(['institution_id' => $institution, 'is_active' => true])->orderBy('name')->get()]);
    }

    public function sharePointStore(Request $request): RedirectResponse
    {
        abort_unless(TransferOffers::isStaff($request->user()), 403);
        $institution = $request->user()->institution_id;
        $request->validate(['connection' => ['required', 'uuid'], 'body' => ['required', 'uuid'], 'destination' => ['nullable', 'uuid'], 'title' => ['required', 'string', 'max:2000'],
            'site' => ['required', 'string', 'max:2000'], 'library' => ['nullable', 'string', 'max:500'], 'path' => ['nullable', 'string', 'max:2000']]);
        $offer = app(SharePoint::class)->offer($request->user()->institution, SharePointConnection::where('institution_id', $institution)->find($request->input('connection')) ?? abort(404),
            ['body' => $this->bodies($request, null)->firstWhere('id', $request->input('body')) ?? abort(404),
                'destination' => $request->filled('destination') ? TransferDestination::where('institution_id', $institution)->find($request->input('destination')) ?? abort(404) : null]
            + $request->only('title', 'description', 'disposal_authority', 'site', 'library', 'path'), $request->user());

        return redirect()->route('transfers.show', $offer)->with('status', __('Offer :ref submitted with :n lines.', ['ref' => $offer->reference, 'n' => $offer->lines()->count()]));
    }

    public function saveSharePoint(Request $request, ?SharePointConnection $connection = null): RedirectResponse
    {
        $this->mayManage($request);
        abort_if($connection && $connection->institution_id !== $request->user()->institution_id, 404);
        $connection = app(SharePoint::class)->saveConnection($request->user()->institution, $request->all(), $request->user(), $connection);
        if ($request->boolean('test')) {
            SharePoint::token($connection, true);

            return redirect()->route('transfers.setup')->with('status', __('Microsoft accepted the app registration of :name.', ['name' => $connection->label]));
        }

        return redirect()->route('transfers.setup')->with('status', __('SharePoint connection saved.'));
    }

    /** The bodies the user acts for (null: archive staff, every body); refused for anyone else. */
    private function actsFor(Request $request): ?array
    {
        $ids = TransferOffers::bodyIds($request->user());
        abort_if($ids === [], 403);

        return $ids;
    }

    private function bodies(Request $request, ?array $ids)
    {
        return TransferBody::where(['institution_id' => $request->user()->institution_id, 'is_active' => true])->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get();
    }

    private function visible(Request $request, TransferOffer $offer): void
    {
        abort_unless($offer->institution_id === $request->user()->institution_id, 404);
        $ids = TransferOffers::bodyIds($request->user());
        abort_unless($ids === null || in_array($offer->body_id, $ids, true), 404);
    }

    private function mayManage(Request $request): void
    {
        abort_unless($request->user()->may('update', 'accession') && $request->user()->can(Vocab::permission('manage-institution')), 403);
    }
}
