<?php

// RelaRiC - a community vocabulary's community, members and proposals, and the conditions on single labels
// (openric/relaric#63, after Heratio's ahg-term-taxonomy CommunityVocabController, heratio#1854).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Concept;
use App\Models\ConceptAltLabel;
use App\Models\ConceptLabel;
use App\Models\User;
use App\Models\Vocabulary;
use App\Models\VocabularyMember;
use App\Models\VocabularyProposal;
use App\Support\Vocab;
use App\Vocabulary\CommunityVocabularies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CommunityVocabularyController extends Controller
{
    public function __construct(private CommunityVocabularies $community) {}

    public function show(Request $request, Vocabulary $vocabulary): View
    {
        $user = $this->own($request, $vocabulary);
        $decides = CommunityVocabularies::decides($vocabulary, $user);
        $proposals = VocabularyProposal::where('vocabulary_id', $vocabulary->id)->with('kind', 'status', 'concept.labels', 'proposedBy', 'decidedBy')
            // A pending proposal is seen by whoever decides and by whoever made it; decided ones by all who may see the vocabulary.
            ->when(! $decides, fn ($q) => $q->where(fn ($w) => $w->whereHas('status', fn ($s) => $s->where('notation', '!=', 'pending'))->orWhere('proposed_by_id', $user->id)))
            ->latest()->limit(200)->get();

        return view('vocabularies.community', ['vocabulary' => $vocabulary->load('community', 'custodian', 'members.user', 'members.role'), 'decides' => $decides,
            'manages' => $user->may('update', 'vocabulary'), 'proposes' => CommunityVocabularies::proposes($vocabulary, $user), 'proposals' => $proposals,
            'concepts' => $vocabulary->concepts()->whereNull('deprecated_at')->with('labels')->get()->sortBy(fn ($c) => mb_strtolower($c->anyLabel(Vocab::languages()))),
            'agents' => Agent::where('institution_id', $vocabulary->institution_id)->whereNull('deleted_at')->get()->sortBy(fn ($a) => mb_strtolower((string) $a->described('agent-authorised-name', Vocab::languages()))),
            'users' => User::where('institution_id', $vocabulary->institution_id)->whereNull('disabled_at')->orderBy('name')->get()]);
    }

    public function save(Request $request, Vocabulary $vocabulary): RedirectResponse
    {
        $user = $this->own($request, $vocabulary);
        abort_unless($user->may('update', 'vocabulary'), 403);
        $this->community->saveCommunity($vocabulary, $request->all(), $user);

        return back()->with('status', __('Community saved.'));
    }

    public function addMember(Request $request, Vocabulary $vocabulary): RedirectResponse
    {
        $user = $this->own($request, $vocabulary);
        abort_unless(CommunityVocabularies::decides($vocabulary, $user), 403);
        $request->validate(['user' => ['required', 'uuid'], 'role' => ['required', 'in:member,custodian']]);
        $this->community->setMember($vocabulary, User::where('institution_id', $vocabulary->institution_id)->findOrFail($request->input('user')), $request->input('role'), $user);

        return back()->with('status', __('Member saved.'));
    }

    public function removeMember(Request $request, Vocabulary $vocabulary, VocabularyMember $member): RedirectResponse
    {
        $user = $this->own($request, $vocabulary);
        abort_unless($member->vocabulary_id === $vocabulary->id, 404);
        abort_unless(CommunityVocabularies::decides($vocabulary, $user), 403);
        $this->community->removeMember($member, $user);

        return back()->with('status', __('Member removed.'));
    }

    public function propose(Request $request, Vocabulary $vocabulary): RedirectResponse
    {
        $user = $this->own($request, $vocabulary);
        abort_unless(CommunityVocabularies::proposes($vocabulary, $user), 403);
        $this->community->propose($vocabulary, $request->all(), $user);

        return back()->with('status', __('Proposal sent for review.'));
    }

    public function decide(Request $request, Vocabulary $vocabulary, VocabularyProposal $vocabularyProposal): RedirectResponse
    {
        $user = $this->own($request, $vocabulary);
        abort_unless($vocabularyProposal->vocabulary_id === $vocabulary->id, 404);
        abort_unless(CommunityVocabularies::decides($vocabulary, $user), 403);
        $this->community->decide($vocabularyProposal, $request->input('decision') === 'approve', $request->input('decision_note'), $user);

        return back()->with('status', __('Decision recorded.'));
    }

    /** A condition on the concept's label in one language (with that language's notes), or on one alternative label. */
    public function labelCondition(Request $request, Concept $concept): RedirectResponse
    {
        $vocabulary = $concept->vocabulary;
        $user = $this->own($request, $vocabulary);
        abort_unless(CommunityVocabularies::decides($vocabulary, $user), 403);
        $request->validate(['language' => ['nullable', 'string', 'max:35'], 'alt' => ['nullable', 'uuid'], 'condition' => ['nullable', 'string', 'max:50']]);
        $label = $request->filled('alt') ? ConceptAltLabel::where('concept_id', $concept->id)->findOrFail($request->input('alt'))
            : ConceptLabel::where(['concept_id' => $concept->id, 'language' => (string) $request->input('language')])->firstOrFail();
        $condition = (string) $request->input('condition');
        $this->community->restrict($label, $condition === '' || $condition === 'open' ? null : $condition, $user);

        return back()->with('status', __('Condition saved.'));
    }

    private function own(Request $request, Vocabulary $vocabulary): User
    {
        $user = $request->user();
        abort_unless($vocabulary->institution_id !== null && $vocabulary->institution_id === $user->institution_id, 404);

        return $user;
    }
}
