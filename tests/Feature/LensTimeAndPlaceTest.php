<?php

// OpenRiC Workspace - a lens limited to a period or a place, and its result as a timeline and a map (roadmap phase 28g, ADR 0029; OpenRiC CDKR Document 02, section 3.1 and acceptance test A15). Everything here is made up.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\AgentService;
use App\Description\DateService;
use App\Description\PlaceService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Discovery\Lens\LensDefinition;
use App\Discovery\Lens\LensError;
use App\Discovery\Lens\Lenses;
use App\Discovery\Lens\LensReader;
use App\Discovery\Lens\Period;
use App\Discovery\Lens\Traversal;
use App\Models\Institution;
use App\Models\LensEdition;
use App\Models\LensRevision;
use App\Models\User;
use App\Relations\RelationService;
use App\Support\Vocab;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LensTimeAndPlaceTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $editor;

    /** @var array<string, Model> */
    private array $e = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        $i = $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($i);
        $this->editor = app(AccountService::class)->create($i, 'Editor', 'editor@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->editor, 'editor');
        [$records, $agents, $places, $dates, $relations] = [app(RecordService::class), app(AgentService::class), app(PlaceService::class), app(DateService::class), app(RelationService::class)];
        $holder = app(RepositoryService::class)->create($i, 'Riverside Archives', 'en', 'RA');
        $e = ['holder' => $holder, 'fonds' => $records->create($i, Vocab::BASE.'level-of-description/fonds', 'Riverside Town Council', 'en', null, $holder, 'RTC')];
        foreach (['war' => '1914/1918', 'late' => '1917/1930', 'peace' => '1920/1930', 'circa' => '1916~', 'undated' => null] as $name => $date) {
            $e[$name] = $records->create($i, Vocab::BASE.'level-of-description/series', "Minutes $name", 'en', $e['fonds'], null, $name);
            $date && $dates->add($e[$name], ['property' => 'creation', 'normalized' => $date]);
        }
        $e['clerk'] = $agents->create($i, 'person', 'Anna Steyn', 'en');
        $dates->add($e['clerk'], ['property' => 'birth', 'normalized' => '1880']);
        $e['district'] = $places->create($i, 'Riverside District', 'en');
        $e['farm'] = $places->create($i, 'Doornkloof', 'en', $e['district']);
        $places->updateFacts($e['farm'], null, '-25.75', '28.2', null, $this->editor);
        $e['town'] = $places->create($i, 'Hillside', 'en');
        $relations->create($e['war'], 'creation', $e['clerk'], ['from' => '1914', 'to' => '1916'], $this->editor);
        $relations->create($e['peace'], 'creation', $e['clerk'], [], $this->editor);
        $relations->create($e['farm'], 'place', $e['war'], [], $this->editor);
        $relations->create($e['town'], 'place', $e['peace'], [], $this->editor);
        $relations->create($e['district'], 'place', $e['circa'], [], $this->editor);
        foreach ($e as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
        $this->e = $e;
    }

    private function definition(array $change = []): array
    {
        $scoped = isset($change['temporal']) || isset($change['spatial']);

        return $change + ['schemaVersion' => $scoped ? '2' : '1', 'title' => 'Minutes of the war', 'purpose' => '', 'seeds' => [$this->e['fonds']->iri], 'predicates' => [LensDefinition::INCLUDED_IN],
            'direction' => 'in', 'depth' => 1, 'entityTypes' => [LensDefinition::RICO.'RecordResource'], 'assertionKinds' => ['documented'], 'reviewStatuses' => ['accepted']];
    }

    private function when(array $change = []): array
    {
        return ['temporal' => $change + ['role' => 'creation', 'mode' => 'overlap', 'unknown' => 'leave-out', 'from' => '1914', 'to' => '1918']];
    }

    private function where(array $change = []): array
    {
        return ['spatial' => $change + ['places' => [$this->e['district']->iri], 'within' => true, 'roles' => array_keys(LensDefinition::placeRoles($this->institution->id)), 'unknown' => 'leave-out']];
    }

    private function follow(array $change, ?User $user = null): Traversal
    {
        return (new Traversal(new LensReader($this->institution, $user), ['nodes' => 1000, 'edges' => 5000, 'seconds' => 30]))->run(LensDefinition::parse($this->definition($change), $this->institution));
    }

    /** @return list<string> the fixture's names of what was selected, or of what was kept as context */
    private function names(Traversal $t, bool $selected = true): array
    {
        $names = array_map(fn ($n) => array_search($n['entity']->iri, array_map(fn ($e) => $e->iri, $this->e), true), array_filter($t->nodes, fn ($n) => $n['selected'] === $selected));
        sort($names);

        return array_values($names);
    }

    public function test_a_condition_is_checked_and_needs_version_two(): void
    {
        $refused = function (array $definition): string {
            try {
                LensDefinition::parse($definition, $this->institution);
            } catch (LensError $e) {
                return $e->getMessage();
            }
            $this->fail('accepted '.json_encode($definition));
        };
        $this->assertStringContainsString('temporal', $refused(['schemaVersion' => '1'] + $this->definition($this->when())), 'what reads only version 1 does not drop the condition');
        $refused(['schemaVersion' => '2'] + $this->definition());
        foreach ([['role' => 'filing'], ['mode' => 'near'], ['unknown' => 'guess'], ['from' => '1914-02-30'], ['from' => '1920'], ['from' => '14'], ['extra' => 1]] as $change) {
            $refused($this->definition($this->when($change)));
        }
        foreach ([['places' => []], ['roles' => [LensDefinition::iri('rico:hasCreator')]], ['unknown' => 'guess'], ['radius' => 5]] as $change) {
            $refused($this->definition($this->where($change)));
        }
        $this->assertSame('2', LensDefinition::parse($this->definition($this->when()), $this->institution)->data['schemaVersion']);
    }

    public function test_a_date_that_does_not_settle_it_is_not_known(): void
    {
        $born = $this->e['clerk'];
        $asks = fn (array $c) => new Period($c + ['role' => 'existence', 'mode' => 'overlap', 'unknown' => 'keep']);
        $this->assertFalse($asks(['to' => '1870'])->holds($born), 'before the birth');
        $this->assertNull($asks(['from' => '1950', 'to' => '1960'])->holds($born), 'the death is not recorded');
        $this->assertTrue($asks(['from' => '1870', 'to' => '1890'])->holds($born));
        $this->assertNull($asks(['from' => '1870', 'to' => '1960', 'mode' => 'containment'])->holds($born));
        app(DateService::class)->add($born, ['property' => 'death', 'normalized' => '1945']);
        $born = $born->fresh();
        $this->assertFalse($asks(['from' => '1950', 'to' => '1960'])->holds($born));
        $this->assertTrue($asks(['from' => '1910', 'to' => '1911'])->holds($born));
        $this->assertTrue($asks(['from' => '1870', 'to' => '1960', 'mode' => 'containment'])->holds($born));
        $this->assertFalse($asks([])->concerns($this->e['war']), 'a record is not asked when it lived');
    }

    public function test_a_lens_selects_by_period_and_says_what_it_could_not_tell(): void
    {
        $this->assertSame(['circa', 'fonds', 'late', 'undated', 'war'], $this->names($kept = $this->follow($this->when(['unknown' => 'keep']))));
        $this->assertSame(['temporal' => ['policy' => 'keep', 'count' => 2]], $kept->unknown, 'the undated minutes and the fonds');
        $this->assertSame(['circa', 'late', 'war'], $this->names($out = $this->follow($this->when())));
        $this->assertSame(['fonds'], $this->names($out, false), 'the way to them');
        $this->assertSame(2, $out->unknown['temporal']['count']);
        $this->assertSame(['circa', 'war'], $this->names($this->follow($this->when(['mode' => 'containment']))));
        $this->assertSame([], $this->follow([])->unknown);

        // The years a relation held: outside them it is not followed, and an arrangement has none.
        $held = ['seeds' => [$this->e['clerk']->iri], 'predicates' => [LensDefinition::iri('rico:hasCreator'), LensDefinition::INCLUDED_IN], 'direction' => 'both'];
        $this->assertSame(['war'], $this->names($this->follow($held + $this->when(['role' => 'assertion-validity', 'from' => '1915', 'to' => '1915']))));
        $this->assertSame(['peace', 'war'], $this->names($this->follow($held + $this->when(['role' => 'assertion-validity', 'unknown' => 'keep']))));
        $this->assertSame([], $this->names($this->follow($held + $this->when(['role' => 'assertion-validity', 'from' => '1925', 'to' => '1926']))));
    }

    public function test_a_lens_selects_by_place_and_keeps_the_reason(): void
    {
        $here = $this->follow($this->where());
        $this->assertSame(['circa', 'war'], $this->names($here));
        $this->assertSame(['district', 'farm', 'fonds'], $this->names($here, false), 'the places it was selected for');
        $this->assertSame(['policy' => 'leave-out', 'count' => 3], $here->unknown['spatial'], 'the fonds, and the minutes related to no place');
        $this->assertSame(['circa'], $this->names($this->follow($this->where(['within' => false]))));
        $this->assertSame(['circa', 'fonds', 'late', 'undated', 'war'], $this->names($this->follow($this->where(['unknown' => 'keep']))), 'those of another place are not unknown');
        $this->assertSame(['war'], $this->names($this->follow($this->where() + $this->when(['mode' => 'containment', 'to' => '1918', 'from' => '1914']) + ['seeds' => [$this->e['war']->iri], 'depth' => 0])));

        // A relation the reader is not shown decides nothing, and its place is not hinted at.
        $relation = app(RelationService::class)->create($this->e['farm'], 'place', $this->e['late'], [], null, ['origin' => 'import', 'label' => 'A list']);
        $this->assertSame(['circa', 'war'], $this->names($this->follow($this->where())));
        app(RelationService::class)->review($relation->assertions()->sole(), true, $this->editor);
        $this->assertSame(['circa', 'late', 'war'], $this->names($this->follow($this->where())));
    }

    public function test_a15_a_result_is_a_timeline_and_a_map_that_say_what_they_could_not_place(): void
    {
        $follow = ['predicates' => [LensDefinition::INCLUDED_IN, LensDefinition::iri('rico:hasCreator'), ...array_keys(LensDefinition::placeRoles($this->institution->id))], 'direction' => 'both', 'depth' => 2, 'entityTypes' => []];
        $lens = app(Lenses::class)->save($this->editor, $this->definition($follow), 'research');
        $run = app(Lenses::class)->run($lens, $this->editor);
        $time = $this->actingAs($this->editor)->get(route('lenses.result', [$run, 'as' => 'timeline']))->assertOk()
            ->assertSeeInOrder(['1880', 'Anna Steyn', '1914/1918', 'Minutes war'])->assertSee('1916~')->assertSee('not certain')->assertSee('entities have no date recorded');
        $this->assertStringNotContainsString('Minutes undated</a></th>', $time->getContent(), 'no date is invented for it');
        $map = $this->get(route('lenses.result', [$run, 'as' => 'map']))->assertOk()->assertSee('-25.75, 28.2')->assertSee('none recorded, so not on the map')->assertSee('related to no place in this result')
            ->assertSee('Doornkloof - is associated with - Minutes war');
        $this->assertDoesNotMatchRegularExpression('~<td>0(\.0+)?, 0~', $map->getContent(), 'no coordinates are not zero coordinates');
        $this->assertSame(1, $lens->executions()->count(), 'showing it another way runs nothing');

        // A result without a place says so.
        $bare = app(Lenses::class)->run(app(Lenses::class)->save($this->editor, $this->definition(), 'research'), $this->editor);
        $this->get(route('lenses.result', [$bare, 'as' => 'map']))->assertOk()->assertSee('This result has no places.')->assertDontSee('leaflet');
    }

    public function test_a_period_and_a_place_are_set_on_the_form_and_said_on_the_result(): void
    {
        $form = ['title' => 'War minutes of the district', 'purpose' => 'research', 'seeds' => [$this->e['fonds']->iri], 'predicates' => [LensDefinition::INCLUDED_IN], 'direction' => 'in', 'depth' => 1,
            'kinds' => ['documented'], 'statuses' => ['accepted'], 'types' => [LensDefinition::RICO.'RecordResource'], 'do' => 'run'];
        $found = $this->actingAs($this->editor)->from('/lenses/new')->followingRedirects()->post(route('lenses.store'), ['do' => 'find-place', 'find_place' => 'Riverside'] + $form);
        $found->assertOk()->assertSee('value="'.$this->e['district']->iri.'"', false);
        $this->from('/lenses/new')->post(route('lenses.store'), $form + ['date_role' => 'creation', 'date_mode' => 'overlap', 'date_unknown' => 'keep'])->assertSessionHasErrors('date_from');
        $this->post(route('lenses.store'), $form + ['places' => [$this->e['district']->iri]])->assertSessionHasErrors('place_roles');
        $this->post(route('lenses.store'), $form + ['date_role' => 'creation', 'date_from' => '1914', 'date_to' => '1918', 'date_mode' => 'overlap', 'date_unknown' => 'leave-out', 'places' => [$this->e['district']->iri],
            'place_within' => '1', 'place_roles' => array_keys(LensDefinition::placeRoles($this->institution->id)), 'place_unknown' => 'leave-out'])->assertSessionHasNoErrors()->assertRedirect();
        $kept = LensRevision::latest('created_at')->firstOrFail();
        $this->assertSame(['2', '1914', true], [$kept->definition['schemaVersion'], $kept->definition['temporal']['from'], $kept->definition['spatial']['within']]);
        $run = $kept->lens->executions()->sole();
        $this->assertSame('leave-out', $run->result->manifest['unknown']['temporal']['policy']);
        $this->get(route('lenses.result', $run))->assertOk()->assertSee('from 1914 to 1918')->assertSee('Riverside District')->assertSee('were left out, because');
        // Frozen to be cited, it still says its period and its place.
        $this->post(route('lenses.freeze', $run), ['title' => 'War minutes of the district', 'creator' => 'Steyn, Anna', 'sharing' => 'private'])->assertSessionHasNoErrors();
        $this->get(route('lenses.cited', LensEdition::sole()))->assertOk()->assertSee('from 1914 to 1918')->assertSee('Riverside District');
        $this->get(route('lenses.edit', $kept->lens))->assertOk()->assertSee('value="1914"', false)->assertSee('Riverside District');
        // Left empty, both, it is the lens it always was.
        $this->post(route('lenses.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame('1', LensRevision::latest('created_at')->latest('id')->firstOrFail()->definition['schemaVersion']);
    }
}
