<?php

// RelaRiC - reparative description review (roadmap 2, #72, twin of heratio#1862): the queue of wording a scan found,
// a reviewer's decisions, the guideline packs (imported and exported in the MicroPasts format), and the scan of a
// unit of description (with everything inside it) or an authority record from its page.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Ai\AiUnavailable;
use App\Ai\Gateway;
use App\Models\Agent;
use App\Models\Concept;
use App\Models\GuidelinePack;
use App\Models\LanguageFinding;
use App\Models\RecordResource;
use App\Reparative\GuidelinePacks;
use App\Reparative\Review;
use App\Support\Vocab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use InvalidArgumentException;

class ReparativeController extends Controller
{
    public function __construct(private Review $review, private GuidelinePacks $packs) {}

    /** The wording waiting for review, put off, and decided, with counts by category, severity and outcome. */
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->mayAnywhere('review-proposals', 'description'), 403);
        $filters = $request->validate(['status' => ['nullable', 'in:open,deferred,revised,kept'], 'severity' => ['nullable', 'in:high,medium,low'], 'category' => ['nullable', 'string', 'max:100']]);
        $status = $filters['status'] ?? 'open';
        $all = LanguageFinding::where('institution_id', $user->institution_id)->with('status', 'rule.severity', 'rule.pack')->get();
        $shown = $all->filter(fn ($f) => $f->status->notation === $status)
            ->when($filters['severity'] ?? null, fn ($c, $s) => $c->filter(fn ($f) => $f->rule?->severity->notation === $s))
            ->when($filters['category'] ?? null, fn ($c, $cat) => $c->filter(fn ($f) => $f->rule?->category === $cat))
            ->sortBy(fn ($f) => [['high' => 0, 'medium' => 1, 'low' => 2][$f->rule?->severity->notation ?? 'low'], $f->subject_id, $f->offset])->take(200);

        return view('reparative.index', ['findings' => $shown, 'status' => $status, 'filters' => $filters,
            'byStatus' => $all->countBy(fn ($f) => $f->status->notation), 'bySeverity' => $all->filter(fn ($f) => $f->status->notation === 'open')->countBy(fn ($f) => $f->rule?->severity->notation ?? '-'),
            'byCategory' => $all->filter(fn ($f) => $f->status->notation === 'open')->countBy(fn ($f) => $f->rule?->pack->categoryLabel($f->rule->category) ?? '-'),
            'statuses' => Concept::choices(Review::STATUSES)->get(), 'severities' => Concept::choices(GuidelinePacks::SEVERITIES)->get(),
            'packs' => GuidelinePack::where('institution_id', $user->institution_id)->count(),
            'aiAvailable' => app(Gateway::class)->refusal($user->institution_id, 'reparative') === null]);
    }

    /** One term in context, with the field's wording now and the decision form. */
    public function show(Request $request, LanguageFinding $finding): View
    {
        [$subject] = $this->authoriseFinding($request, $finding);

        return view('reparative.show', ['finding' => $finding->load('status', 'rule.severity', 'rule.pack', 'decidedBy'), 'subject' => $subject,
            'current' => $this->review->current($subject, $finding), 'aiAvailable' => app(Gateway::class)->refusal($subject->institution_id, 'reparative') === null]);
    }

    public function decide(Request $request, LanguageFinding $finding): RedirectResponse
    {
        $this->authoriseFinding($request, $finding);
        $data = $request->validate(['decision' => ['required', 'in:revise,keep,defer'], 'text' => ['nullable', 'string', 'max:65000'],
            'reason' => ['nullable', 'string', 'max:4000'], 'note' => ['nullable', 'string', 'max:4000']]);
        try {
            $this->review->decide($finding, $data['decision'], $data['text'] ?? null, $data['reason'] ?? null, $data['note'] ?? null, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['reparative' => $e->getMessage()]);
        }

        return redirect()->route('reparative.index')->with('status', __('Decision recorded.'));
    }

    public function suggest(Request $request, LanguageFinding $finding): RedirectResponse
    {
        $this->authoriseFinding($request, $finding);
        try {
            $this->review->suggest($finding, $request->user());
        } catch (AiUnavailable|InvalidArgumentException $e) {
            return back()->withErrors(['reparative' => $e->getMessage()]);
        }

        return back()->with('status', __('A model suggested a revision. Check it before you use any of it.'));
    }

    public function scanRecord(Request $request, RecordResource $record): RedirectResponse
    {
        abort_unless($record->institution_id === $request->user()->institution_id && $request->user()->may('update', 'description', $record), 403);
        try {
            [$units, $found] = $request->boolean('tree') ? $this->review->scanTree($record, $request->user()) : [1, $this->review->scan($record, $request->user())];
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['reparative' => $e->getMessage()]);
        }

        return back()->with('status', trans_choice(':found term to review in :units unit.|:found terms to review in :units units.', $units, ['found' => $found, 'units' => $units]));
    }

    public function scanAgent(Request $request, Agent $agent): RedirectResponse
    {
        abort_unless($agent->institution_id === $request->user()->institution_id && $request->user()->may('update', 'authority', $agent), 403);
        try {
            $found = $this->review->scan($agent, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['reparative' => $e->getMessage()]);
        }

        return back()->with('status', trans_choice(':found term to review in :units unit.|:found terms to review in :units units.', 1, ['found' => $found, 'units' => 1]));
    }

    public function packs(Request $request): View
    {
        $this->authorisePacks($request);

        return view('reparative.packs', ['packs' => GuidelinePack::where('institution_id', $request->user()->institution_id)->withCount('rules')->orderBy('name')->orderBy('version')->get()]);
    }

    public function importPack(Request $request): RedirectResponse
    {
        $this->authorisePacks($request);
        $request->validate(['file' => ['required_without:starter', 'file', 'max:2048'], 'starter' => ['nullable', 'boolean']]);
        try {
            $pack = $request->boolean('starter') ? $this->packs->importStarter($request->user())
                : $this->packs->import((string) $request->file('file')->get(), strtolower($request->file('file')->getClientOriginalExtension()) === 'csv' ? 'csv' : 'json', $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['reparative' => $e->getMessage()]);
        }

        return back()->with('status', __(':name :version added, with :n rules.', ['name' => $pack->name, 'version' => $pack->version, 'n' => $pack->rules()->count()]));
    }

    public function exportPack(Request $request, GuidelinePack $pack, string $format): Response
    {
        $this->authorisePack($request, $pack);
        $name = str($pack->name.' '.$pack->version)->slug();

        return $format === 'csv'
            ? response($this->packs->toCsv($pack), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"$name.csv\""])
            : response(json_encode($this->packs->toArray($pack), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200,
                ['Content-Type' => 'application/json', 'Content-Disposition' => "attachment; filename=\"$name.json\""]);
    }

    public function togglePack(Request $request, GuidelinePack $pack): RedirectResponse
    {
        $this->authorisePack($request, $pack);
        $pack->update(['is_active' => ! $pack->is_active]);

        return back()->with('status', $pack->is_active ? __('The pack is used by scans.') : __('The pack is no longer used by scans; its decisions stay.'));
    }

    /** @return array{0: Model} */
    private function authoriseFinding(Request $request, LanguageFinding $finding): array
    {
        $user = $request->user();
        abort_unless($finding->institution_id === $user->institution_id, 404);
        $subject = $finding->subject() ?? abort(404);
        abort_unless($user->may('update', $subject instanceof Agent ? 'authority' : 'description', $subject), 403);

        return [$subject];
    }

    private function authorisePacks(Request $request): void
    {
        abort_unless($request->user()->hasPermission(Vocab::permission('manage-institution')), 403);
    }

    private function authorisePack(Request $request, GuidelinePack $pack): void
    {
        $this->authorisePacks($request);
        abort_unless($pack->institution_id === $request->user()->institution_id, 404);
    }
}
