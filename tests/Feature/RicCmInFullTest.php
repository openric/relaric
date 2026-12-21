<?php

// RelaRiC - the attributes and relations RiC-CM 1.0.1 names that RelaRiC did not offer: a letter with its sender,
// addressee, author and reply; a carrier's extent, authenticity and representation type; a mechanism's technical
// characteristics; an activity's date of occurrence; and which records and rules each may be said of.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\ActivityService;
use App\Description\AgentService;
use App\Description\DateService;
use App\Description\InstantiationService;
use App\Description\PlaceService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Description\RuleService;
use App\Models\Institution;
use App\Relations\EntityKinds;
use App\Relations\RelationService;
use App\Vocabulary\ConceptService;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class RicCmInFullTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    public function test_the_rest_of_ric_cm_1_0_1_is_recorded_shown_and_exported(): void
    {
        $this->loadBundledVocabularies();
        foreach (['role-type', 'rule-type'] as $fixture) {
            app(SkosImporter::class)->import(file_get_contents(base_path("tests/Fixtures/$fixture.ttl")));
        }
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($institution);
        $admin = app(AccountService::class)->create($institution, 'Admin', 'admin@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($admin, 'administrator');
        $records = app(RecordService::class);
        $relations = app(RelationService::class);
        $agents = app(AgentService::class);
        $holder = app(RepositoryService::class)->create($institution, 'Riverside Archives', 'en', 'RA');
        $series = $records->create($institution, self::LEVEL.'series', 'Letters', 'en', null, $holder, 'A');
        $letter = $records->create($institution, self::LEVEL.'item', 'Letter about the bridge', 'en', $series, null, '1');
        $answer = $records->create($institution, self::LEVEL.'item', 'Answer about the bridge', 'en', $series, null, '2');
        $sender = $agents->create($institution, 'person', 'Botha, Anna', 'en');
        $family = $agents->create($institution, 'family', 'Botha family', 'en');
        $camera = $agents->create($institution, 'mechanism', 'Reading room scanner', 'en');
        $activity = app(ActivityService::class)->create($institution, 'Building of the bridge', 'en');
        $river = app(PlaceService::class)->create($institution, 'Riverside', 'en');
        $hill = app(PlaceService::class)->create($institution, 'Hillside', 'en');
        $copy = app(InstantiationService::class)->create($letter, 'The paper letter', 'en', 'paper', 'online');
        $concepts = app(ConceptService::class);
        $concept = fn (string $kind, string $label) => $concepts->create($concepts->createScheme($institution, $kind, $label.'s', 'en'), ['label' => $label, 'language' => 'en']);

        // A letter.
        foreach (['sender' => $sender, 'addressee' => $holder, 'authorship' => $sender, 'reply' => $answer] as $type => $other) {
            $relations->create($letter, $type, $other, [], $admin);
        }
        $records->describe($letter, ['authenticity-note' => 'Signed; the hand is known.', 'integrity-note' => 'The second leaf is lost.'], 'en');
        app(InstantiationService::class)->describe($copy, ['instantiation-carrier-extent' => '2 leaves', 'instantiation-authenticity' => 'The original.'], 'en');
        $relations->create($copy, 'representation-type', $concept('representation-type', 'Text'), [], $admin);
        $relations->create($family, 'family-type', $concept('family-type', 'Clan'), [], $admin);
        $agents->describe($camera, ['agent-technical-characteristics' => '600 dpi, flatbed'], 'en');
        $relations->create($river, 'adjacency', $hill, [], $admin);
        $relations->create($river, 'jurisdiction', $holder, [], $admin);
        app(DateService::class)->add($activity, ['property' => 'occurrence', 'normalized' => '1902-05'], $admin);

        // RiC-O 1.1 gives an author to a record, not to a record set; a mandate type to a mandate, not to any rule.
        $series->load('level.labels');
        $this->assertFalse(EntityKinds::matches($series, 'record:Record'));
        $rule = app(RuleService::class)->create($institution, 'House rules', 'en');
        foreach ([[$series, 'authorship', $sender], [$sender, 'family-type', $sender], [$rule, 'mandate-type', $concept('mandate-type', 'Act')]] as [$from, $type, $to]) {
            try {
                $relations->create($from, $type, $to, [], $admin);
                $this->fail("$type was accepted");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $offered = fn ($entity) => array_column($relations->options($entity), 'type');
        $this->assertContains('authorship', $offered($letter));
        $this->assertNotContains('authorship', $offered($series));
        $this->assertSame([$answer->id], $relations->candidates($admin, ['record:Record|RecordPart'], 'bridge', $letter)->pluck('id')->all());
        $this->assertTrue($relations->candidates($admin, ['record:Record|RecordPart'], 'Letters')->isEmpty(), 'a series is no record');

        // The pages.
        $this->actingAs($admin)->get(route('records.show', $letter))->assertOk()->assertSee('Was sent by')->assertSee('Was answered by')->assertSee('The second leaf is lost.');
        $this->actingAs($admin)->get(route('instantiations.show', $copy))->assertOk()->assertSee('Representation type')->assertSee('2 leaves');
        $this->actingAs($admin)->get(route('agents.show', $family))->assertOk()->assertSee('Family type');
        $this->actingAs($admin)->get(route('places.show', $river))->assertOk()->assertSee('Neighbouring and overlapping places')->assertSee('Hillside');
        $this->actingAs($admin)->get(route('activities.show', $activity))->assertOk()->assertSee('Date of occurrence');
        $this->actingAs($admin)->get(route('agents.edit', $camera))->assertOk()->assertSee('agent-technical-characteristics');
        $this->actingAs($admin)->get(route('agents.edit', $sender))->assertOk()->assertDontSee('agent-technical-characteristics');

        // The export.
        foreach ([$holder, $series, $letter, $answer, $sender, $family, $camera, $activity, $river, $hill, $copy] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $admin);
        }
        $iris = fn ($v) => array_column(isset($v['@id']) ? [$v] : (array) $v, '@id');
        $doc = $this->getJson(route('api.record', $letter->id))->assertOk()->json();
        $this->assertSame([[$sender->iri], [$holder->iri], [$sender->iri], [$answer->iri]],
            [$iris($doc['rico:hasSender']), $iris($doc['rico:hasAddressee']), $iris($doc['rico:hasAuthor']), $iris($doc['rico:hasReply'])]);
        $this->assertStringContainsString('the hand is known', json_encode($doc['rico:authenticityNote']));
        $this->assertStringContainsString('second leaf', json_encode($doc['rico:integrityNote']));
        $this->assertSame([$letter->iri], $iris($this->getJson(route('api.record', $answer->id))->json('rico:isReplyTo')));
        $carrier = $this->getJson(route('api.instantiation', $copy->id))->assertOk()->json();
        $this->assertStringContainsString('2 leaves', json_encode($carrier['rico:carrierExtent']));
        $this->assertCount(1, $iris($carrier['rico:hasRepresentationType']));
        $this->assertStringContainsString('flatbed', json_encode($this->getJson(route('api.agent', $camera->id))->assertOk()->json('rico:technicalCharacteristics')));
        $place = $this->getJson(route('api.place', $hill->id))->assertOk()->json();
        $this->assertSame([$river->iri], $iris($place['rico:isOrWasAdjacentTo']), 'said from both sides');
        $event = $this->getJson(route('api.activity', $activity->id))->assertOk()->json();
        $this->assertSame($event['rico:isAssociatedWithDate'], $event['rico:occurredAtDate']);
    }
}
