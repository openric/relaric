<?php

// RelaRiC - community and Indigenous vocabularies (openric/relaric#63), on the issue's acceptance criteria: a community
// term mapped to a standard heading finds the same records as the heading, both ways round; a label restricted under ICIP
// does not appear for the public or a non-member, on the public record page or in the SKOS export, while a member sees
// it; a member's proposed term exists only once approved, and the approval is recorded; a rejection needs a reason.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\AgentService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Discovery\Explore;
use App\Models\Concept;
use App\Models\ConceptLabel;
use App\Models\Institution;
use App\Models\User;
use App\Models\Vocabulary;
use App\Models\VocabularyProposal;
use App\Relations\RelationService;
use App\Search\Expansion;
use App\Search\SearchIndex;
use App\Vocabulary\CommunityVocabularies;
use App\Vocabulary\ConceptService;
use App\Vocabulary\LocalSkos;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommunityVocabularyTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private User $archivist;

    private User $member;

    private User $outsider;

    private Vocabulary $community;

    private Concept $umshado;

    private Concept $marriages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        foreach (['role-type', 'activity-type'] as $fixture) {
            app(SkosImporter::class)->import(file_get_contents(base_path("tests/Fixtures/$fixture.ttl")));
        }
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $accounts = app(AccountService::class);
        $this->archivist = $accounts->create($this->institution, 'Archivist', 'archivist@example.org', 'correct horse battery staple');
        $accounts->grantTemplateRole($this->archivist, 'administrator');
        $this->member = $accounts->create($this->institution, 'Nomsa Zulu', 'nomsa@example.org', 'correct horse battery staple');
        $this->outsider = $accounts->create($this->institution, 'Reader', 'reader@example.org', 'correct horse battery staple');
        $concepts = app(ConceptService::class);
        $this->marriages = $concepts->create($concepts->schemeOfKind($this->institution, 'subject'), ['label' => 'Marriages', 'language' => 'en']);
        $this->community = $concepts->createScheme($this->institution, 'subject', 'Izwi lomphakathi', 'zu', 'The community\'s own names for its ceremonies.', $this->archivist);
        $this->umshado = $concepts->create($this->community, ['label' => 'Umshado', 'language' => 'zu', 'scope_note' => 'A wedding and the negotiations before it.'], $this->archivist);
        ConceptLabel::create(['concept_id' => $this->umshado->id, 'language' => 'af', 'pref_label' => 'Huweliksfees']);
        $community = app(AgentService::class)->create($this->institution, 'corporate-body', 'Riverside Zulu community', 'en');
        app(CommunityVocabularies::class)->saveCommunity($this->community, ['community' => $community->id, 'contact_name' => 'Elders\' council', 'community_languages' => 'zu af'], $this->archivist);
        app(CommunityVocabularies::class)->setMember($this->community, $this->member, 'member', $this->archivist);
    }

    public function test_a_mapped_community_term_finds_the_records_of_the_heading_both_ways(): void
    {
        $records = app(RecordService::class);
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $fonds = $records->create($this->institution, self::LEVEL.'fonds', 'Parish registers', 'en', null, $holder, 'PR');
        $byHeading = $records->create($this->institution, self::LEVEL.'item', 'Register of marriages 1902', 'en', $fonds, null, '1');
        $byCommunity = $records->create($this->institution, self::LEVEL.'item', 'Lobola letters', 'en', $fonds, null, '2');
        app(RelationService::class)->create($byHeading, 'subject', $this->marriages, [], $this->archivist);
        app(RelationService::class)->create($byCommunity, 'subject', $this->umshado, [], $this->archivist);
        foreach ([$holder, $fonds, $byHeading, $byCommunity] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->archivist);
        }
        app(SearchIndex::class)->flush();
        $explore = new Explore($this->institution);
        $found = fn (Concept $c) => collect($explore->units('themes', $c->id)->items())->pluck('title')->sort()->values()->all();
        $this->assertSame(['Register of marriages 1902'], $found($this->marriages), 'unmapped, each term finds only its own');

        app(ConceptService::class)->addMatch($this->umshado, 'exact', $this->marriages->iri, 'Marriages', null, $this->archivist);
        $this->assertSame(['Lobola letters', 'Register of marriages 1902'], $found($this->marriages), 'the heading finds the community term\'s records');
        $this->assertSame(['Lobola letters', 'Register of marriages 1902'], $found($this->umshado), 'and the community term the heading\'s');
        $this->get(route('discover.ways-in.units', ['themes', $this->marriages->id]))->assertOk()->assertSee('Lobola letters')->assertSee('Register of marriages 1902');
        // A search for either name is widened with the other.
        $settings = (object) ['expansion_limit' => 5, 'expand_synonyms' => true, 'expand_with_model' => false];
        $this->assertContains('Marriages', app(Expansion::class)->terms($this->institution, 'umshado', $settings));
        $this->assertContains('Umshado', app(Expansion::class)->terms($this->institution, 'marriages', $settings));
    }

    public function test_a_restricted_label_shows_only_to_the_community(): void
    {
        $label = ConceptLabel::where(['concept_id' => $this->umshado->id, 'language' => 'zu'])->first();
        app(CommunityVocabularies::class)->restrict($label, 'restricted', $this->archivist);
        $skos = fn () => app(LocalSkos::class)->export($this->community->fresh(), 'turtle');

        // The public, and an account of the institution that is not of the community, see the open label only.
        $this->assertSame('Huweliksfees', $this->umshado->fresh()->anyLabel(['zu', 'en']));
        $this->actingAs($this->outsider);
        CommunityVocabularies::forget();
        $this->assertSame('Huweliksfees', $this->umshado->fresh()->anyLabel(['zu', 'en']));
        $this->assertStringNotContainsString('Umshado', $skos());
        $this->assertStringNotContainsString('negotiations', $skos(), 'the language\'s notes go with its label');
        $this->assertStringContainsString('Huweliksfees', $skos());
        $this->get(route('concepts.show', $this->umshado))->assertOk()->assertDontSee('Umshado')->assertSee('Huweliksfees');
        $this->assertNotContains('Umshado', app(Expansion::class)->synonyms($this->institution->id, 'huweliksfees'), 'nor offered as what was also searched');

        // A member, and the archivist, see it.
        foreach ([$this->member, $this->archivist] as $user) {
            $this->actingAs($user);
            CommunityVocabularies::forget();
            $this->assertSame('Umshado', $this->umshado->fresh()->anyLabel(['zu', 'en']));
            $this->assertStringContainsString('Umshado', $skos());
            $this->get(route('concepts.show', $this->umshado))->assertOk()->assertSee('Umshado');
        }
    }

    public function test_a_proposed_term_exists_only_once_approved_and_the_decision_is_kept(): void
    {
        $community = app(CommunityVocabularies::class);
        $this->actingAs($this->member)->post(route('vocabularies.proposals.store', $this->community), ['kind' => 'term', 'label' => 'Umemulo', 'language' => 'zu',
            'scope_note' => 'A coming-of-age ceremony.'])->assertRedirect();
        $proposal = VocabularyProposal::sole();
        $this->assertSame('pending', $proposal->status->notation);
        $this->assertFalse(ConceptLabel::where('pref_label', 'Umemulo')->exists(), 'not part of the vocabulary before approval');
        $this->actingAs($this->outsider)->post(route('vocabularies.proposals.store', $this->community), ['kind' => 'term', 'label' => 'Other', 'language' => 'en'])->assertForbidden();
        // The member may not decide; a rejection needs a reason.
        $this->actingAs($this->member)->post(route('vocabularies.proposals.decide', [$this->community, $proposal]), ['decision' => 'approve'])->assertForbidden();
        $this->assertThrows(fn () => $community->decide($proposal, false, null, $this->archivist), ValidationException::class, 'Say why');

        $community->decide($proposal, true, null, $this->archivist);
        $proposal->refresh();
        $this->assertSame(['approved', $this->archivist->id], [$proposal->status->notation, $proposal->decided_by_id]);
        $this->assertNotNull($proposal->decided_at);
        $this->assertSame('Umemulo', Concept::find($proposal->result_concept_id)->anyLabel(['zu']));
        $this->assertSame('A coming-of-age ceremony.', ConceptLabel::where(['concept_id' => $proposal->result_concept_id, 'language' => 'zu'])->value('scope_note'));
        $this->assertThrows(fn () => $community->decide($proposal->fresh(), true, null, $this->archivist), ValidationException::class, 'has been decided');

        // A label and a mapping, proposed and approved, and one rejected with its reason kept.
        $label = $community->propose($this->community, ['kind' => 'label', 'concept' => $this->umshado->id, 'label' => 'Ukushada', 'language' => 'zu'], $this->member);
        $mapping = $community->propose($this->community, ['kind' => 'mapping', 'concept' => $this->umshado->id, 'match_type' => 'exact', 'target' => $this->marriages->iri], $this->member);
        $rejected = $community->propose($this->community, ['kind' => 'note', 'concept' => $this->umshado->id, 'language' => 'zu', 'scope_note' => 'Not this.'], $this->member);
        $community->decide($label, true, null, $this->archivist);
        $community->decide($mapping, true, null, $this->archivist);
        $community->decide($rejected, false, 'The elders word it differently.', $this->archivist);
        $this->assertTrue($this->umshado->altLabels()->where('label', 'Ukushada')->exists());
        $this->assertTrue($this->umshado->matches()->where('target_iri', $this->marriages->iri)->exists());
        $this->assertSame(['rejected', 'The elders word it differently.'], [$rejected->fresh()->status->notation, $rejected->fresh()->decision_note]);
        $this->assertSame('A wedding and the negotiations before it.', ConceptLabel::where(['concept_id' => $this->umshado->id, 'language' => 'zu'])->value('scope_note'));
        // Everyone of the institution sees the decided proposals; the community page answers.
        $this->actingAs($this->outsider)->get(route('vocabularies.community', $this->community))->assertOk()->assertSee('The elders word it differently.')->assertSee('Riverside Zulu community');
    }
}
