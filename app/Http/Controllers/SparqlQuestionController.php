<?php

// RelaRiC - questions in words written as SPARQL through the AI gateway, read and run only when the person chooses,
// the corrected queries kept for the institution as examples (openric/relaric#85).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Ai\AiUnavailable;
use App\Ai\SparqlQuestions;
use App\Audit\AuditLog;
use App\Federation\TripleStore;
use App\Models\AiInference;
use App\Models\SparqlExample;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

class SparqlQuestionController extends Controller
{
    public function __construct(private SparqlQuestions $questions) {}

    public function index(Request $request): View
    {
        return $this->page($request);
    }

    /** Write the question as a query; nothing is run. */
    public function ask(Request $request): View|RedirectResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:1000']]);
        try {
            $written = $this->questions->write($request->user()->institution, $request->user(), $data['question']);
        } catch (AiUnavailable|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['question' => $e->getMessage()]);
        }

        return $this->page($request, ['question' => $data['question'], 'query' => $written['query'], 'written' => $written['query'], 'inference' => $written['inference_id'],
            'runnable' => $written['runnable'], 'used' => $written['examples']]);
    }

    /** Run the query the person chose to run; a query they corrected is kept as the institution's example, unless they say not to. */
    public function run(Request $request): View
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:1000'], 'query' => ['required', 'string', 'max:20000'],
            'written' => ['nullable', 'string', 'max:20000'], 'inference' => ['nullable', 'uuid'], 'keep' => ['nullable', 'boolean']]);
        $user = $request->user();
        $kept = null;
        if ($data['keep'] ?? false) {
            $inference = isset($data['inference']) ? AiInference::where('institution_id', $user->institution_id)->whereKey($data['inference'])->value('id') : null;
            $kept = $this->questions->keep($user->institution, $user, $data['question'], $data['query'], $data['written'] ?? null, $inference);
        }
        try {
            $answer = $this->questions->run($data['query']);
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        }

        return $this->page($request, ['question' => $data['question'], 'query' => $data['query'], 'written' => $data['written'] ?? null, 'inference' => $data['inference'] ?? null,
            'answer' => $answer ?? null, 'error' => $error ?? null, 'kept' => $kept]);
    }

    public function forget(Request $request, SparqlExample $example): RedirectResponse
    {
        abort_unless($example->institution_id === $request->user()->institution_id, 404);
        DB::transaction(fn () => AuditLog::actingAs($request->user(), fn () => $example->delete()));

        return redirect()->route('sparql-questions.index')->with('status', __('The example is forgotten; later questions are no longer given it.'));
    }

    private function page(Request $request, array $with = []): View
    {
        $institutionId = $request->user()->institution_id;

        return view('sparql-questions.index', $with + ['refusal' => $this->questions->refusal($institutionId), 'store' => TripleStore::configured(),
            'examples' => SparqlExample::where('institution_id', $institutionId)->with('createdBy')->latest()->limit(100)->get()]);
    }
}
