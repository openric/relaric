<?php

// RelaRiC - a relation written as a described relation or as its direct property (openric/relaric#82, an idea from
// FieldArchive): turning a described relation into its property warns first, naming each value the property cannot
// keep, and changes nothing until confirmed; confirmed, those values go, the assertions stay, and the RiC-O export
// writes the property and no rico:Relation node; turned back, it is a node again even with nothing said about it; a
// disputed relation is never made a property; and given a date again, a property becomes a described relation.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\AgentService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\Agent;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\Relation;
use App\Models\User;
use App\Relations\RelationService;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelationFormTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private User $editor;

    private RecordResource $fonds;

    private RecordResource $minutes;

    private Agent $clerk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://riverside.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->editor = app(AccountService::class)->create($this->institution, 'Editor', 'editor@riverside.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->editor, 'administrator');
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $this->fonds = app(RecordService::class)->create($this->institution, self::LEVEL.'fonds', 'Riverside Parish Council records', 'en', null, $holder, 'RPC');
        $this->minutes = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'Minutes of 3 May 1902', 'en', $this->fonds, null, '1');
        $this->clerk = app(AgentService::class)->create($this->institution, 'person', 'Botha, Maria', 'en');
        foreach ([$holder, $this->fonds, $this->minutes, $this->clerk] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
    }

    /** The relation node the record's RiC-O gives for the clerk, and whether the direct property names the clerk. */
    private function exported(): array
    {
        $json = $this->get(route('api.record', $this->fonds->id))->assertOk()->json();
        $node = collect($json['rico:thingIsSourceOfRelation'] ?? [])->firstWhere('rico:relationHasTarget.@id', $this->clerk->iri);
        $direct = collect($json['rico:hasCreator'] ?? [])->contains(fn ($c) => ($c['@id'] ?? null) === $this->clerk->iri);

        return [$node, $direct];
    }

    public function test_a_described_relation_becomes_its_direct_property_after_a_warning_and_back(): void
    {
        $relations = app(RelationService::class);
        $relation = $relations->create($this->fonds, 'creation', $this->clerk, ['from' => '1902', 'to' => '1910', 'certainty' => 'probable',
            'source_of_information' => 'Council minute book, folio 3', 'description' => 'Kept the minutes as clerk', 'language' => 'en'], $this->editor);
        $relations->addEvidence($relation, $this->minutes, $this->editor);
        $this->assertNotNull($this->exported()[0], 'a relation with dates, certainty and evidence is its own node');

        // The page offers the switch; asking for the property first lists what would go, and changes nothing.
        $this->actingAs($this->editor)->get(route('records.show', $this->fonds))->assertOk()->assertSee('Write it as its direct property')->assertSee('rico:hasCreator');
        $warning = $this->post(route('relations.form', ['records', $this->fonds->id, $relation]), ['form' => 'direct'])->assertOk();
        $warning->assertSee('Write it as its direct property?')->assertSee('its dates (1902, 1910)')->assertSee('its certainty (probable)')
            ->assertSee('its source of information')->assertSee('its description')->assertSee('1 unit of description given as its evidence');
        $this->assertSame(2, $relation->fresh()->dates()->count());
        $this->assertNull($relation->fresh()->form_id);

        // Confirmed: the values go, the assertion stays, and the export writes the property and no node.
        $this->post(route('relations.form', ['records', $this->fonds->id, $relation]), ['form' => 'direct', 'confirmed' => '1'])
            ->assertRedirect(route('records.show', $this->fonds))->assertSessionHas('status', 'It is written as its direct property now.');
        $relation = Relation::with('form')->find($relation->id);
        $this->assertSame('direct', $relation->form->notation);
        $this->assertSame([null, null, null], [$relation->certainty_id, $relation->source_of_information, $relation->description]);
        $this->assertSame(0, $relation->dates()->count());
        $this->assertSame(0, $relation->evidence()->count());
        $this->assertSame(1, $relation->assertions()->count());
        [$node, $direct] = $this->exported();
        $this->assertNull($node);
        $this->assertTrue($direct);

        // Back to a described relation: its own node again, with nothing more said about it yet.
        $this->post(route('relations.form', ['records', $this->fonds->id, $relation]), ['form' => 'described'])->assertSessionHas('status', 'It is written as a described relation now.');
        [$node, $direct] = $this->exported();
        $this->assertSame($relation->iri, $node['@id'] ?? null);
        $this->assertSame('rico:CreationRelation', $node['@type']);
        $this->assertTrue($direct);

        // A property given a date again becomes a described relation, so the date is not lost from the export.
        $relations->changeForm($relation->fresh(), 'direct', $this->editor);
        $this->post(route('relations.update', ['records', $this->fonds->id, $relation]), ['from' => '1905'])->assertSessionHasNoErrors();
        $this->assertSame('described', $relation->fresh()->form->notation);
        $this->assertNotNull($this->exported()[0]);
    }

    public function test_a_disputed_relation_is_never_made_a_property_and_one_with_nothing_said_needs_no_warning(): void
    {
        $relations = app(RelationService::class);
        $relation = $relations->create($this->fonds, 'creation', $this->clerk, [], $this->editor);
        $relations->assert($relation, $this->editor, false, 'The minutes are in another hand.', 'en');
        $this->actingAs($this->editor)->post(route('relations.form', ['records', $this->fonds->id, $relation]), ['form' => 'direct', 'confirmed' => '1'])
            ->assertSessionHasErrors('relations');
        $this->assertNull($relation->fresh()->form_id);

        $plain = $relations->create($this->minutes, 'creation', $this->clerk, [], $this->editor);
        $this->post(route('relations.form', ['records', $this->minutes->id, $plain]), ['form' => 'direct'])->assertRedirect(route('records.show', $this->minutes));
        $this->assertSame('direct', $plain->fresh()->form->notation);
        $this->post(route('relations.form', ['records', $this->minutes->id, $plain]), ['form' => 'sideways'])->assertSessionHasErrors('form');
    }
}
