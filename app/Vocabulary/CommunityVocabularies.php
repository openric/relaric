<?php

// RelaRiC - community and Indigenous vocabularies (openric/relaric#63, twin of heratio#1854). A local vocabulary can
// belong to a community; its members and custodian see the labels and notes the community restricts to itself, and
// propose terms, labels, notes and mappings that a custodian or an archivist decides; a concept mapped to another with
// exactMatch or closeMatch leads to the same records, either way round.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// After Heratio's ahg-term-taxonomy CommunityVocabService and CommunityVocabGate, and ahg-display SubjectFilterExpansion.
// Changed: a restricted label is any concept label or alternative label carrying a condition RelaRiC's community-access-
// condition vocabulary puts under "Withheld from the public", the conditions a whole term already takes; who may see it is
// whoever may change vocabularies, or a member or the custodian of its vocabulary.

namespace App\Vocabulary;

use App\Audit\AuditLog;
use App\Description\Bcp47;
use App\Models\Agent;
use App\Models\Concept;
use App\Models\ConceptAltLabel;
use App\Models\ConceptLabel;
use App\Models\User;
use App\Models\Vocabulary;
use App\Models\VocabularyMember;
use App\Models\VocabularyProposal;
use App\Rights\CommunityProtocols;
use App\Support\Vocab;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CommunityVocabularies
{
    /** The match types that make two concepts lead to the same records. */
    public const EQUIVALENT = ['exact', 'close'];

    /** @var array<string, true>|null the conditions that withhold, worked out once */
    private static ?array $withholding = null;

    /** @var \WeakMap<object, array<string, array<string, bool>>>|null per request: account (or '' for none) => vocabulary => may see what it restricts */
    private static ?\WeakMap $sees = null;

    public static function forget(): void
    {
        self::$withholding = null;
        self::$sees = null;
    }

    /** @return array<string, true> */
    public static function withholding(): array
    {
        return self::$withholding ??= array_fill_keys(DB::table('concepts as c')->join('concepts as g', 'g.id', '=', 'c.broader_id')
            ->where('g.iri', CommunityProtocols::CONDITIONS.'withheld')->pluck('c.id')->all(), true);
    }

    /** May the account (the signed-in one when not given; none is the public) see what the vocabulary's community restricts? */
    public static function sees(?string $vocabularyId, ?User $user = null): bool
    {
        $user ??= auth()->user();
        if ($vocabularyId === null) {
            return true;
        }
        self::$sees ??= new \WeakMap;
        $request = app('request');
        $known = self::$sees[$request] ?? [];
        $key = (string) $user?->id;
        if (! isset($known[$key][$vocabularyId])) {
            $known[$key][$vocabularyId] = $user !== null && ($user->may('update', 'vocabulary')
                || DB::table('vocabularies')->where('id', $vocabularyId)->where('custodian_id', $user->id)->exists()
                || DB::table('vocabulary_members')->where(['vocabulary_id' => $vocabularyId, 'user_id' => $user->id])->exists());
            self::$sees[$request] = $known;
        }

        return $known[$key][$vocabularyId];
    }

    /** Is this label, alternative label or language's notes hidden from the account? */
    public static function hidden(object $label, ?string $vocabularyId, ?User $user = null): bool
    {
        $condition = $label->access_condition_id ?? null;

        return $condition !== null && isset(self::withholding()[$condition]) && ! self::sees($vocabularyId, $user);
    }

    /** May the account decide proposals and change the community and its members? An archivist who may change vocabularies, or the custodian. */
    public static function decides(Vocabulary $vocabulary, User $user): bool
    {
        return $user->institution_id === $vocabulary->institution_id
            && ($user->may('update', 'vocabulary') || $vocabulary->custodian_id === $user->id
                || $vocabulary->members()->where('user_id', $user->id)->whereHas('role', fn ($q) => $q->where('notation', 'custodian'))->exists());
    }

    /** May the account propose to the vocabulary? Its members and custodian, and anyone who decides. */
    public static function proposes(Vocabulary $vocabulary, User $user): bool
    {
        return $vocabulary->community_id !== null && $user->institution_id === $vocabulary->institution_id
            && (self::decides($vocabulary, $user) || $vocabulary->members()->where('user_id', $user->id)->exists());
    }

    /** The community, custodian, contact and languages of a local vocabulary; no community makes it an ordinary vocabulary again. */
    public function saveCommunity(Vocabulary $vocabulary, array $data, User $actor): Vocabulary
    {
        $vocabulary->institution_id === $actor->institution_id || throw new InvalidArgumentException('not this institution\'s vocabulary');
        $errors = [];
        $community = null;
        if (($id = trim((string) ($data['community'] ?? ''))) !== '') {
            $community = Agent::where('institution_id', $vocabulary->institution_id)->whereNull('deleted_at')->find($id);
            $community || $errors['community'] = __('Choose the community from the authority records.');
        }
        $custodian = null;
        if (($id = trim((string) ($data['custodian'] ?? ''))) !== '') {
            $custodian = User::where('institution_id', $vocabulary->institution_id)->find($id);
            $custodian || $errors['custodian'] = __('Choose the custodian from the accounts.');
        }
        $email = trim((string) ($data['contact_email'] ?? ''));
        $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) || $errors['contact_email'] = __('Give an email address, or leave it empty.');
        $languages = preg_split('/[\s,]+/', trim((string) ($data['community_languages'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($languages as $tag) {
            Bcp47::valid($tag) || $errors['community_languages'] = __(':tag is not a BCP 47 language tag.', ['tag' => $tag]);
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        AuditLog::actingAs($actor, fn () => $vocabulary->update(['community_id' => $community?->id, 'custodian_id' => $custodian?->id,
            'contact_name' => trim((string) ($data['contact_name'] ?? '')) ?: null, 'contact_email' => $email ?: null, 'community_languages' => implode(' ', $languages) ?: null]));
        self::forget();

        return $vocabulary->fresh();
    }

    public function setMember(Vocabulary $vocabulary, User $user, string $role, User $actor): VocabularyMember
    {
        $user->institution_id === $vocabulary->institution_id || throw ValidationException::withMessages(['user' => __('Choose an account of this institution.')]);
        $member = AuditLog::actingAs($actor, fn () => VocabularyMember::updateOrCreate(['vocabulary_id' => $vocabulary->id, 'user_id' => $user->id],
            ['role_id' => $this->concept('vocabulary-member-role', $role)->id]));
        self::forget();

        return $member;
    }

    public function removeMember(VocabularyMember $member, User $actor): void
    {
        AuditLog::actingAs($actor, fn () => $member->delete());
        self::forget();
    }

    /** Put a condition on a label in one language (with that language's notes), or on one alternative label; null or open removes it. */
    public function restrict(ConceptLabel|ConceptAltLabel $label, ?string $condition, User $actor): void
    {
        $id = $condition ? CommunityProtocols::condition($condition)->id : null;
        AuditLog::actingAs($actor, function () use ($label, $id) {
            $label->access_condition_id = $id;
            $label->save();
        });
    }

    /**
     * Propose to a community vocabulary. Kinds and their fields: term (label, language, scope_note), label (concept,
     * label, language), note (concept, language, scope_note), mapping (concept, match_type, target, target_label).
     */
    public function propose(Vocabulary $vocabulary, array $data, User $user): VocabularyProposal
    {
        self::proposes($vocabulary, $user) || throw ValidationException::withMessages(['proposal' => __('Only the community\'s members and custodian propose to its vocabulary.')]);
        $kind = (string) ($data['kind'] ?? '');
        $concept = null;
        if ($kind !== 'term') {
            $concept = $vocabulary->concepts()->find((string) ($data['concept'] ?? '')) ?? throw ValidationException::withMessages(['concept' => __('Choose the term of this vocabulary.')]);
        }
        $language = str_replace('_', '-', trim((string) ($data['language'] ?? '')));
        $text = fn (string $field) => trim((string) ($data[$field] ?? ''));
        $payload = match ($kind) {
            'term' => ['label' => $text('label'), 'language' => $language, 'scope_note' => $text('scope_note') ?: null],
            'label' => ['label' => $text('label'), 'language' => $language],
            'note' => ['language' => $language, 'scope_note' => $text('scope_note')],
            'mapping' => ['match_type' => $text('match_type'), 'target' => $text('target'), 'target_label' => $text('target_label') ?: null],
            default => throw ValidationException::withMessages(['kind' => __('Choose what you propose: a term, a label, a note or a mapping.')]),
        };
        $errors = [];
        if (in_array($kind, ['term', 'label'], true) && ($payload['label'] === '' || str_contains($payload['label'], "\n") || mb_strlen($payload['label']) > 500)) {
            $errors['label'] = __('A label is one line of at most 500 characters.');
        }
        if ($kind !== 'mapping' && ! Bcp47::valid($language)) {
            $errors['language'] = __('Give the language as a BCP 47 tag, such as zu, xh or af.');
        }
        if ($kind === 'note' && $payload['scope_note'] === '') {
            $errors['scope_note'] = __('Write the note.');
        }
        if ($kind === 'mapping') {
            in_array($payload['match_type'], ['exact', 'close', 'broad', 'narrow', 'related'], true) || $errors['match_type'] = __('Choose how the terms match.');
            preg_match('#^https?://\S+$#', $payload['target']) || $errors['target'] = __('Give the IRI of the other term, such as a standard heading.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return AuditLog::actingAs($user, fn () => VocabularyProposal::create(['institution_id' => $vocabulary->institution_id, 'vocabulary_id' => $vocabulary->id,
            'concept_id' => $concept?->id, 'kind_id' => $this->concept('vocabulary-proposal-kind', $kind)->id, 'status_id' => $this->concept('vocabulary-proposal-status', 'pending')->id,
            'payload' => $payload, 'proposed_by_id' => $user->id]));
    }

    /** Approve (the proposal is added to the vocabulary) or reject it (a reason is required); the decision is kept. */
    public function decide(VocabularyProposal $proposal, bool $approve, ?string $note, User $actor): VocabularyProposal
    {
        $vocabulary = $proposal->vocabulary;
        self::decides($vocabulary, $actor) || throw ValidationException::withMessages(['proposal' => __('Only the custodian or an archivist decides proposals.')]);
        $proposal->status->notation === 'pending' || throw ValidationException::withMessages(['proposal' => __('This proposal has been decided.')]);
        $note = trim((string) $note) ?: null;
        $approve || $note !== null || throw ValidationException::withMessages(['decision_note' => __('Say why the proposal is rejected.')]);

        return DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($proposal, $vocabulary, $approve, $note, $actor) {
            $result = null;
            if ($approve) {
                $result = $this->apply($proposal, $vocabulary, $actor);
            }
            $proposal->update(['status_id' => $this->concept('vocabulary-proposal-status', $approve ? 'approved' : 'rejected')->id,
                'decided_by_id' => $actor->id, 'decided_at' => now(), 'decision_note' => $note, 'result_concept_id' => $result?->id]);

            return $proposal->fresh();
        }));
    }

    /** The concepts that lead to the same records as this one: itself, and those mapped to it by exactMatch or closeMatch, either way. @return list<string> */
    public static function equivalents(string $conceptId): array
    {
        $types = DB::table('concepts')->whereIn('iri', array_map(fn ($t) => Vocab::MATCH_TYPES.$t, self::EQUIVALENT))->pluck('id');
        $iri = DB::table('concepts')->where('id', $conceptId)->value('iri');
        if ($iri === null) {
            return [$conceptId];
        }
        $outward = DB::table('concept_matches as m')->join('concepts as c', 'c.iri', '=', 'm.target_iri')->where('m.concept_id', $conceptId)->whereIn('m.match_type_id', $types)->pluck('c.id');
        $inward = DB::table('concept_matches')->where('target_iri', $iri)->whereIn('match_type_id', $types)->pluck('concept_id');

        return array_values(array_unique([$conceptId, ...$outward, ...$inward]));
    }

    private function apply(VocabularyProposal $proposal, Vocabulary $vocabulary, User $actor): ?Concept
    {
        $p = $proposal->payload;
        $concepts = app(ConceptService::class);
        $concept = $proposal->concept;
        switch ($proposal->kind->notation) {
            case 'term':
                return $concepts->create($vocabulary, ['label' => $p['label'], 'language' => $p['language'], 'scope_note' => $p['scope_note'] ?? null], $actor);
            case 'label':
                // A first label in the language is its preferred label; a further one an alternative label.
                $label = ConceptLabel::where(['concept_id' => $concept->id, 'language' => $p['language']])->first();
                $label ? ConceptAltLabel::firstOrCreate(['concept_id' => $concept->id, 'language' => $p['language'], 'label' => $p['label']])
                    : ConceptLabel::create(['concept_id' => $concept->id, 'language' => $p['language'], 'pref_label' => $p['label']]);
                break;
            case 'note':
                $label = ConceptLabel::where(['concept_id' => $concept->id, 'language' => $p['language']])->first()
                    ?? throw ValidationException::withMessages(['proposal' => __('The term has no label in :language yet: approve a label in that language first.', ['language' => $p['language']])]);
                $label->scope_note = $p['scope_note'];
                $label->save();
                break;
            case 'mapping':
                $concepts->addMatch($concept, $p['match_type'], $p['target'], $p['target_label'] ?? null, null, $actor);
                break;
        }

        return null;
    }

    private function concept(string $vocabulary, string $notation): Concept
    {
        return Concept::where('iri', Vocab::BASE.$vocabulary.'/'.$notation)->firstOrFail();
    }
}
