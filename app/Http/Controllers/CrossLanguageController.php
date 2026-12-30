<?php

// RelaRiC - Read in your language on the staff page, and the coverage of translations (openric/relaric#61, after
// Heratio's CrossLanguageController, heratio#1852). The public's Read in is DiscoverController::readIn.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Ai\CrossLanguage;
use App\Ai\Gateway;
use App\Exchange\ExportView;
use App\Models\Proposal;
use App\Models\RecordResource;
use App\Relations\EntityKinds;
use App\Support\Vocab;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CrossLanguageController extends Controller
{
    public function __construct(private CrossLanguage $languages) {}

    public function readIn(Request $request, RecordResource $record): View
    {
        abort_unless($record->institution_id === $request->user()->institution_id && $record->deleted_at === null, 404);
        abort_unless($request->user()->may('read', 'description', $record) && EntityKinds::readable($request->user(), $record), 404);

        return view('records.read-in', ['record' => $record, 'title' => $record->described('title', Vocab::languages()) ?? '', 'public' => false,
            'result' => $this->languages->readIn($record, new ExportView($request->user(), $request->user()->may('view-draft', 'description', $record), null, $request->user()->institution), $this->target($request)),
            'review' => $request->user()->may('translate', 'description', $record) || $request->user()->may('update', 'description', $record)]);
    }

    /** The public's Read in: a published unit's main fields, as the public may read them, machine-translated, not stored. */
    public function publicReadIn(Request $request, string $id): View
    {
        $catalogue = $request->attributes->get('catalogue');
        $unit = $catalogue->find('records', $id) ?? abort(404);
        $target = $this->target($request);
        $refusal = app(Gateway::class)->refusal($catalogue->institution->id, 'translate');

        return view('records.read-in', ['record' => $unit, 'title' => $catalogue->view->label($unit), 'public' => true, 'review' => false,
            'result' => $refusal ? ['source' => null, 'target' => $target, 'fields' => [], 'problem' => $refusal] : $this->languages->readIn($unit, $catalogue->view, $target)]);
    }

    /** Which descriptions exist in which languages, and how many machine translations wait for review, per language. */
    public function coverage(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->mayAnywhere('translate', 'description') || $user->mayAnywhere('update', 'description'), 403);
        $described = collect(CrossLanguage::unitsByLanguage($user->institution_id));
        $waiting = Proposal::where(['institution_id' => $user->institution_id, 'origin_label' => 'ai-translate'])
            ->whereHas('status', fn ($q) => $q->where('iri', Vocab::ASSERTION_STATUSES.'proposed'))
            ->select('language', DB::raw('count(*) AS n'))->groupBy('language')->pluck('n', 'language')->map(fn ($n) => (int) $n);
        $accepted = Proposal::where(['institution_id' => $user->institution_id, 'origin_label' => 'ai-translate'])
            ->whereHas('status', fn ($q) => $q->where('iri', Vocab::ASSERTION_STATUSES.'accepted'))
            ->select('language', DB::raw('count(*) AS n'))->groupBy('language')->pluck('n', 'language')->map(fn ($n) => (int) $n);
        $languages = $described->keys()->merge($waiting->keys())->merge($accepted->keys())->unique()
            ->sortByDesc(fn ($l) => $described[$l] ?? 0)->values();

        return view('translations.coverage', ['languages' => $languages, 'described' => $described, 'waiting' => $waiting, 'accepted' => $accepted,
            'total' => RecordResource::where('institution_id', $user->institution_id)->whereNull('deleted_at')->count(),
            'targets' => (array) config('workspace.ai.translation_targets')]);
    }

    private function target(Request $request): string
    {
        $target = CrossLanguage::base((string) ($request->query('language') ?: app()->getLocale()));

        return preg_match('/^[a-z]{2,3}$/', $target) ? $target : CrossLanguage::base(app()->getLocale());
    }
}
