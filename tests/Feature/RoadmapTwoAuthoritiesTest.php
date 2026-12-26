<?php

// RelaRiC - roadmap 2.0 #54 to #58: a file plan class made a function and the function's page; the accession's
// custodial history offered to its descriptions as proposals; the name a place had at a record's date, and a
// gazetteer match that is looked up again before it is kept; legislation of the jurisdiction packs as mandates, and
// an agent linked to its mandate; offers referred elsewhere or withdrawn, and the report of offers.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\AccessionService;
use App\Description\AgentService;
use App\Description\DateService;
use App\Description\NameService;
use App\Description\PlaceService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Description\RuleService;
use App\Models\Accession;
use App\Models\Concept;
use App\Models\FilePlanNode;
use App\Models\Institution;
use App\Models\Proposal;
use App\Models\Relation;
use App\Models\Repository;
use App\Models\Rule;
use App\Models\User;
use App\Retention\FilePlan;
use App\Support\Vocab;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoadmapTwoAuthoritiesTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private User $admin;

    private Repository $holder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/rule-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Admin', 'admin@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        $this->holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
    }

    public function test_a_file_plan_class_becomes_a_function_once_and_the_function_shows_its_class(): void
    {
        $node = app(FilePlanNode::class)->newQuery()->find(app(FilePlan::class)->save($this->admin, ['code' => '2/1', 'title' => 'Council minutes'])->id);
        $this->actingAs($this->admin)->post("/records-management/file-plan/{$node->id}/function")->assertSessionHasNoErrors();
        $node->refresh();
        $this->assertNotNull($node->activity_id);
        $this->assertSame('2/1', $node->activity->identifiers()->sole()->value);
        $this->actingAs($this->admin)->post("/records-management/file-plan/{$node->id}/function")->assertSessionHasErrors('function');
        $this->actingAs($this->admin)->get("/activities/{$node->activity_id}")->assertOk()->assertSee('In the file plan')->assertSee('2/1 Council minutes');
    }

    public function test_the_accession_offers_its_custodial_history_to_its_descriptions_and_offers_a_change_again(): void
    {
        $accessions = app(AccessionService::class);
        $accession = $accessions->create($this->institution, '2026-020', 'Papers of the Botha family', 'en', $this->admin);
        $accessions->describe($accession, ['accession-archival-history' => 'Kept by the family on the farm until 1990.'], 'en', $this->admin);
        $record = $accessions->createDescription($accession, self::LEVEL.'fonds', $this->holder, 'en', $this->admin);
        $waiting = Proposal::where('record_resource_id', $record->id)->get();
        $this->assertSame(['Kept by the family on the farm until 1990.'], $waiting->pluck('value')->all(), 'proposed, not written');
        $this->assertNull($record->described('archival-history', ['en']));

        $this->actingAs($this->admin)->post("/accessions/{$accession->id}/provenance")->assertSessionHas('status', fn ($s) => str_contains($s, 'Nothing new'));
        $accessions->describe($accession, ['accession-archival-history' => 'Kept by the family until 1990, then by a nephew.'], 'en', $this->admin);
        $this->assertSame(2, Proposal::where('record_resource_id', $record->id)->count(), 'a change is offered again');
    }

    public function test_the_name_in_use_at_the_records_date_and_a_gazetteer_match_that_is_no_longer_offered(): void
    {
        $place = app(PlaceService::class)->create($this->institution, 'Harare', 'en', null, $this->admin);
        app(NameService::class)->add($place, ['type' => 'colonial', 'value' => 'Salisbury', 'language' => 'en', 'used_from' => '1890', 'used_to' => '1982'], $this->admin);
        $record = app(RecordService::class)->create($this->institution, self::LEVEL.'file', 'Town council letters', 'en', null, $this->holder, null, $this->admin);
        app(DateService::class)->add($record, ['property' => 'creation', 'normalized' => '1950/1955']);
        $this->assertSame('Salisbury', $place->nameAt($record, 'Harare'));
        $later = app(RecordService::class)->create($this->institution, self::LEVEL.'file', 'Later letters', 'en', null, $this->holder, null, $this->admin);
        app(DateService::class)->add($later, ['property' => 'creation', 'normalized' => '2001']);
        $this->assertNull($place->nameAt($later, 'Harare'));

        $this->actingAs($this->admin)->get("/places/{$place->id}/gazetteer")->assertOk()->assertSee('No match was found');
        $this->actingAs($this->admin)->post("/places/{$place->id}/gazetteer", ['q' => 'Harare', 'uri' => 'https://sws.geonames.org/890299/'])->assertSessionHasErrors('gazetteer');
        $this->assertSame(0, $place->identifiers()->count(), 'nothing is kept that the lookup does not offer');
    }

    public function test_legislation_of_the_packs_becomes_mandates_once_and_an_agent_is_linked_to_its_mandate(): void
    {
        $this->institution->jurisdictionPacks()->attach(Concept::where('iri', Vocab::BASE.'jurisdiction-pack/narssa')->pluck('id'));
        $this->actingAs($this->admin)->post('/rules/legislation')->assertSessionHas('status', '3 acts added as mandates.');
        $this->assertSame(3, Rule::where('institution_id', $this->institution->id)->count());
        $this->assertSame(0, app(RuleService::class)->addLegislation($this->institution, $this->admin), 'an act already there is not made twice');
        $this->assertSame(3, Rule::where('institution_id', $this->institution->id)->count());
        $mandates = Rule::where('institution_id', $this->institution->id)->get();
        $this->assertTrue($mandates->every->isMandate());

        $agent = app(AgentService::class)->create($this->institution, 'corporate-body', 'National Archives of South Africa', 'en', null, $this->admin);
        $this->actingAs($this->admin)->post("/rules/mandate-for/{$agent->id}", ['rule' => $mandates->first()->id])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/rules/mandate-for/{$agent->id}", ['name' => 'Archives Regulations of 2002'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/rules/mandate-for/{$agent->id}", [])->assertSessionHasErrors('mandate');
        $this->assertSame(2, Relation::where(['source_table' => 'rules', 'target_table' => 'agents', 'target_id' => $agent->id])
            ->whereHas('relationType', fn ($q) => $q->where('iri', Vocab::BASE.'relation-type/mandate'))->count());
    }

    public function test_an_offer_referred_elsewhere_or_withdrawn_is_in_the_report_of_offers(): void
    {
        $accessions = app(AccessionService::class);
        $referred = $accessions->create($this->institution, '2026-030', 'Mine records', 'en', $this->admin);
        $withdrawn = $accessions->create($this->institution, '2026-031', 'Church registers', 'en', $this->admin);
        foreach (['submitted', 'under-review'] as $to) {
            $this->actingAs($this->admin)->post("/accessions/{$referred->id}/intake", ['to' => $to])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->admin)->post("/accessions/{$referred->id}/intake", ['to' => 'referred', 'text' => 'Outside our collecting policy'])->assertSessionHasErrors('accession');
        $this->actingAs($this->admin)->post("/accessions/{$referred->id}/intake", ['to' => 'referred', 'text' => 'Outside our collecting policy', 'referred_to' => 'Mining Heritage Archive'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/accessions/{$withdrawn->id}/intake", ['to' => 'withdrawn', 'text' => 'The parish kept them'])->assertSessionHasNoErrors();
        $this->assertSame(['referred', 'withdrawn'], [Accession::find($referred->id)->intakeStatus->notation, Accession::find($withdrawn->id)->intakeStatus->notation]);

        $this->actingAs($this->admin)->get('/accessions/offers')->assertOk()->assertSee('Mining Heritage Archive')->assertSee('The parish kept them');
        $this->actingAs($this->admin)->get('/accessions/offers?outcome=withdrawn')->assertOk()->assertDontSee('Mining Heritage Archive');
        $this->actingAs($this->admin)->get('/accessions/offers?reason=collecting')->assertOk()->assertDontSee('The parish kept them');
        $csv = $this->actingAs($this->admin)->get('/accessions/offers?format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Mining Heritage Archive', $csv);
    }
}
