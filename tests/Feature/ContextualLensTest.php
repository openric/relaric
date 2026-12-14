<?php

// OpenRiC Workspace - contextual lenses (roadmap phase 28, ADR 0026): what a definition may say, what a run follows, what
// is kept, who may run one and see its result, and how it is shown. The tests named A.. are the acceptance tests of OpenRiC
// CDKR Document 02, section 11. Every record, person and body here is made up.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\ActivityService;
use App\Description\AgentService;
use App\Description\DateService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Discovery\Lens\LensDefinition;
use App\Discovery\Lens\LensError;
use App\Discovery\Lens\Lenses;
use App\Discovery\Lens\LensReader;
use App\Discovery\Lens\Traversal;
use App\Http\Controllers\LensController;
use App\Models\Activity;
use App\Models\Concept;
use App\Models\Institution;
use App\Models\LensDefinition as Lens;
use App\Models\LensExecution;
use App\Models\Relation;
use App\Models\User;
use App\Relations\RelationService;
use App\Rights\Embargoes;
use App\Support\Vocab;
use App\Vocabulary\SkosImporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ContextualLensTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://archives.example.org';

    private Institution $institution;

    private User $editor;

    private User $reader;

    /** @var array<string, Model> */
    private array $e = [];

    /** @var array<string, Relation> */
    private array $r = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        foreach (['role-type', 'rule-type', 'activity-type'] as $fixture) {
            app(SkosImporter::class)->import(file_get_contents(base_path("tests/Fixtures/$fixture.ttl")));
        }
        $this->institution = $this->install('Riverside Archives', self::SITE);
        $this->editor = $this->account($this->institution, 'Editor', 'editor');
        $this->reader = $this->account($this->institution, 'Reader', null);

        $records = app(RecordService::class);
        $agents = app(AgentService::class);
        $relations = app(RelationService::class);
        $i = $this->institution;
        $e = ['holder' => app(RepositoryService::class)->create($i, 'Riverside Archives', 'en', 'RA')];
        $e['fonds'] = $records->create($i, Vocab::BASE.'level-of-description/fonds', 'Riverside Town Council', 'en', null, $e['holder'], 'RTC');
        $e['minutes'] = $records->create($i, Vocab::BASE.'level-of-description/series', 'Council minutes', 'en', $e['fonds'], null, '1');
        $e['letters'] = $records->create($i, Vocab::BASE.'level-of-description/series', 'Letters received', 'en', $e['fonds'], null, '2');
        $e['council'] = $agents->create($i, 'corporate-body', 'Town Council', 'en');
        $e['clerk'] = $agents->create($i, 'person', 'Anna Steyn', 'en');
        $e['mayor'] = $agents->create($i, 'person', 'Jacob Maree', 'en');
        $e['meetings'] = app(ActivityService::class)->create($i, 'Council meetings', 'en', Concept::where('iri', Activity::TYPES.'production')->value('id'));
        app(DateService::class)->add($e['meetings'], ['property' => 'associated', 'normalized' => '1910/1950']);
        $this->r = [
            'minutes-council' => $relations->create($e['minutes'], 'creation', $e['council'], ['source_of_information' => 'Minute book 1, p. 3', 'language' => 'en'], $this->editor),
            'letters-clerk' => $relations->create($e['letters'], 'creation', $e['clerk'], [], $this->editor),
            'clerk-mayor' => $relations->create($e['clerk'], 'knowing', $e['mayor'], [], $this->editor),
            'meetings-council' => $relations->create($e['meetings'], 'performance', $e['council'], [], $this->editor),
            // A cycle: the meetings resulted in the minutes the council created.
            'meetings-minutes' => $relations->create($e['meetings'], 'result', $e['minutes'], [], $this->editor),
        ];
        foreach ($e as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
        $this->e = $e;
    }

    private function install(string $name, string $iri): Institution
    {
        $institution = Institution::create(['name' => $name, 'base_iri' => $iri]);
        app(RoleService::class)->seedDefaults($institution);

        return $institution;
    }

    private function account(Institution $institution, string $name, ?string $role): User
    {
        $user = app(AccountService::class)->create($institution, $name, strtolower($name).'@'.parse_url($institution->base_iri, PHP_URL_HOST), 'correct horse battery staple');
        if ($role) {
            app(AccountService::class)->grantTemplateRole($user, $role);
        }

        return $user;
    }

    private function definition(array $change = []): array
    {
        return $change + ['schemaVersion' => '1', 'title' => 'The council and its records', 'purpose' => '', 'seeds' => [$this->e['council']->iri],
            'predicates' => array_map(LensDefinition::iri(...), ['rico:hasCreator', 'rico:isOrWasPerformedBy', 'rico:resultsOrResultedIn']),
            'direction' => 'both', 'depth' => 2, 'assertionKinds' => ['documented'], 'reviewStatuses' => ['accepted', 'disputed']];
    }

    private function follow(array $change = [], ?User $user = null, array $limits = []): Traversal
    {
        $limits += ['nodes' => 1000, 'edges' => 5000, 'seconds' => 30];

        return (new Traversal(new LensReader($this->institution, $user), $limits))->run(LensDefinition::parse($this->definition($change), $this->institution));
    }

    /** @return list<string> the fixture's names for what was reached, sorted */
    private function names(array $iris): array
    {
        $names = array_flip(array_map(fn ($e) => $e->getAttribute('iri'), $this->e));
        $found = array_map(fn ($iri) => $names[$iri] ?? $iri, $iris);
        sort($found);

        return $found;
    }

    private function refused(string $reason, callable $work): LensError
    {
        try {
            $work();
        } catch (LensError $e) {
            $this->assertSame($reason, $e->reason, $e->getMessage());

            return $e;
        }
        $this->fail("refused as $reason");
    }

    private function embargo(string $entity): void
    {
        app(Embargoes::class)->impose($this->e[$entity], ['type' => 'full', 'reason' => 'copyright', 'starts_on' => now()->subDay()->toDateString()], false, $this->editor);
    }

    // 28b: the grammar.

    public function test_a_definition_is_checked_and_nothing_in_it_is_ignored(): void
    {
        $this->assertSame(2, LensDefinition::parse($this->definition(), $this->institution)->data['depth']);
        // The four negative fixtures of Document 02, then a relation and a type nobody has (A13).
        foreach ([['depth' => 4], ['predicates' => []], ['seeds' => ['not an IRI']], ['query' => 'SELECT * WHERE { ?s ?p ?o }'],
            ['predicates' => [LensDefinition::RICO.'isBestFriendOf']], ['entityTypes' => [LensDefinition::RICO.'Dragon']], ['assertionKinds' => ['guessed']],
            ['direction' => 'sideways'], ['schemaVersion' => '2'], ['title' => '  '], ['limits' => ['nodes' => 100000]], ['seeds' => ['file:///etc/passwd']]] as $change) {
            $this->refused(LensError::INVALID, fn () => LensDefinition::parse($this->definition($change), $this->institution));
        }
        $this->refused(LensError::UNSUPPORTED, fn () => LensDefinition::parse($this->definition(['predicates' => [LensDefinition::RICO.'hasOrHadActivityOfType']]), $this->institution));
        $this->refused(LensError::UNSUPPORTED, fn () => LensDefinition::parse($this->definition(['catalogues' => ['https://elsewhere.example.org']]), $this->institution));
        // What says who made it is never taken from what is sent.
        $this->assertArrayNotHasKey('creator', LensDefinition::parse($this->definition(['creator' => 'Somebody else']), $this->institution)->data);
    }

    public function test_every_relation_a_preset_follows_is_one_the_workspace_has(): void
    {
        $known = LensDefinition::predicates($this->institution->id);
        foreach (LensController::PRESETS as $name => $preset) {
            $this->assertTrue(Concept::where('iri', Vocab::BASE.'lens-purpose/'.$name)->exists(), $name);
            foreach ($preset['predicates'] as $term) {
                $this->assertArrayHasKey(LensDefinition::iri($term), $known, "$name follows $term");
            }
        }
    }

    // 28c: running.

    public function test_a02_several_starting_points_and_a_cycle_end_and_give_the_same_result_each_time(): void
    {
        $seeds = ['seeds' => [$this->e['minutes']->iri, $this->e['council']->iri], 'depth' => 3];
        $first = $this->follow($seeds, $this->editor);
        $this->assertSame(['council', 'meetings', 'minutes'], $this->names(array_keys($first->nodes)));
        $this->assertCount(3, $first->edges, 'each relation once, though it is met from both ends');
        $again = $this->follow(['seeds' => array_reverse($seeds['seeds'])] + $seeds, $this->editor);
        $this->assertSame([array_keys($first->nodes), $first->edges], [array_keys($again->nodes), $again->edges]);
        $this->assertNull($first->stopped);
    }

    public function test_direction_depth_and_types_do_what_they_say(): void
    {
        $this->assertSame(['council'], $this->names(array_keys($this->follow(['depth' => 0])->nodes)));
        $this->assertSame(['council'], $this->names(array_keys($this->follow(['direction' => 'out'])->nodes)), 'the council is the object of every relation');
        $this->assertSame(['council', 'meetings', 'minutes'], $this->names(array_keys($this->follow(['direction' => 'in', 'depth' => 1])->nodes)));

        // The mayor is reached only through the clerk, who is no record: kept as context, and the letters selected.
        $lens = $this->follow(['seeds' => [$this->e['mayor']->iri], 'predicates' => array_map(LensDefinition::iri(...), ['rico:knows', 'rico:hasCreator']), 'entityTypes' => [LensDefinition::RICO.'RecordResource']]);
        $this->assertSame(['letters'], $this->names(array_keys(array_filter($lens->nodes, fn ($n) => $n['selected']))));
        $this->assertSame(['clerk', 'mayor'], $this->names(array_keys(array_filter($lens->nodes, fn ($n) => ! $n['selected']))));

        // An arrangement, from the top down, with what holds it.
        $tree = $this->follow(['seeds' => [$this->e['fonds']->iri], 'predicates' => [LensDefinition::INCLUDED_IN], 'direction' => 'in', 'depth' => 3]);
        $this->assertSame(['fonds', 'letters', 'minutes'], $this->names(array_keys($tree->nodes)));
        $this->assertSame(['holder', 'minutes'], array_values(array_intersect($this->names(array_keys($this->follow(['seeds' => [$this->e['minutes']->iri],
            'predicates' => [LensDefinition::INCLUDED_IN, LensDefinition::HELD_BY], 'direction' => 'out'])->nodes)), ['holder', 'minutes'])));
    }

    public function test_a03_what_may_not_be_read_is_never_walked_through_or_hinted_at(): void
    {
        $seeds = ['seeds' => [$this->e['letters']->iri], 'predicates' => [LensDefinition::INCLUDED_IN, LensDefinition::iri('rico:hasCreator')], 'depth' => 3];
        $this->assertContains('council', $this->names(array_keys($this->follow($seeds)->nodes)));
        // The minutes stand between the fonds and the council.
        $this->embargo('minutes');
        foreach ([null, $this->reader] as $who) {
            $lens = $this->follow($seeds, $who);
            $this->assertSame(['clerk', 'fonds', 'letters'], $this->names(array_keys($lens->nodes)));
            $this->assertNull($lens->stopped, 'nothing says anything was left out');
            $this->assertStringNotContainsString($this->e['minutes']->id, json_encode($lens->edges));
        }
        $this->assertContains('council', $this->names(array_keys($this->follow($seeds, $this->editor)->nodes)), 'who may change the record still reads it');
        $this->assertSame([], $this->follow(['seeds' => [$this->e['minutes']->iri]], $this->reader)->nodes, 'nor is it a starting point');
    }

    public function test_a04_a_relation_not_yet_accepted_shows_only_to_who_may_change_its_ends(): void
    {
        $proposed = app(RelationService::class)->create($this->e['fonds'], 'subject', $this->e['mayor'], [], $this->editor, ['origin' => 'model', 'label' => 'Test model', 'confidence' => 0.7]);
        $lens = ['seeds' => [$this->e['fonds']->iri], 'predicates' => [LensDefinition::iri('rico:hasOrHadSubject')], 'assertionKinds' => ['documented', 'inferred'], 'reviewStatuses' => ['accepted', 'unreviewed']];
        $this->assertSame(['fonds'], $this->names(array_keys($this->follow($lens)->nodes)));
        $this->assertSame(['fonds'], $this->names(array_keys($this->follow($lens, $this->reader)->nodes)));
        $seen = $this->follow($lens, $this->editor);
        $this->assertSame([['inferred', 'unreviewed']], array_map(fn ($e) => [$e['kind'], $e['status']], array_values($seen->edges)));

        // Accepted, it shows to all who count inferred relations; but not once the evidence it rests on is closed to them.
        app(RelationService::class)->review($proposed->assertions()->first(), true, $this->editor);
        app(RelationService::class)->addEvidence($proposed, $this->e['letters'], $this->editor);
        $this->assertSame(['fonds', 'mayor'], $this->names(array_keys($this->follow($lens, $this->reader)->nodes)));
        $this->assertSame(['fonds'], $this->names(array_keys($this->follow(['assertionKinds' => ['documented']] + $lens, $this->reader)->nodes)));
        $this->embargo('letters');
        $this->assertSame(['fonds'], $this->names(array_keys($this->follow($lens, $this->reader)->nodes)));
    }

    public function test_a06_a_disputed_relation_keeps_its_status_and_its_kind_apart(): void
    {
        app(RelationService::class)->assert($this->r['minutes-council'], $this->editor, false, 'The clerk wrote them', 'en');
        $edges = collect($this->follow()->edges);
        $this->assertSame(['documented', 'disputed'], [$edges[$this->r['minutes-council']->iri]['kind'], $edges[$this->r['minutes-council']->iri]['status']]);
        $this->assertArrayNotHasKey($this->r['minutes-council']->iri, $this->follow(['reviewStatuses' => ['accepted']])->edges);
    }

    public function test_a07_a_limit_reached_is_said_and_no_relation_hangs_loose(): void
    {
        foreach ([['nodes' => 2, 'stopped' => 'nodes'], ['edges' => 1, 'stopped' => 'edges'], ['seconds' => 0, 'stopped' => 'seconds']] as $limit) {
            $lens = $this->follow([], null, array_diff_key($limit, ['stopped' => 1]));
            $this->assertSame($limit['stopped'], $lens->stopped);
            foreach ($lens->edges as $edge) {
                $this->assertArrayHasKey($edge['subject'], $lens->nodes);
                $this->assertArrayHasKey($edge['object'], $lens->nodes);
            }
        }
        $this->assertLessThanOrEqual(2, count($this->follow([], null, ['nodes' => 2])->nodes));
        // An institution may ask for less than the ceiling, never more.
        $this->institution->update(['lens_limits' => ['nodes' => 50, 'edges' => 9999]]);
        $this->assertSame(['nodes' => 20, 'edges' => 5000, 'seconds' => 30], LensDefinition::parse($this->definition(['limits' => ['nodes' => 20]]), $this->institution)->limits($this->institution, false));
        $this->assertSame(['nodes' => 50, 'edges' => 1000, 'seconds' => 10], LensDefinition::parse($this->definition(), $this->institution)->limits($this->institution, true));
    }

    public function test_an_administrator_lowers_the_limits(): void
    {
        $admin = $this->account($this->institution, 'Admin', 'administrator');
        $this->actingAs($admin)->get(route('settings.edit'))->assertOk()->assertSee('lens_limits[nodes]', false);
        $this->post(route('settings.update'), ['name' => 'Riverside Archives', 'lens_limits' => ['nodes' => '5000']])->assertSessionHasErrors('lens_limits.nodes');
        $this->post(route('settings.update'), ['name' => 'Riverside Archives', 'lens_limits' => ['nodes' => '50', 'edges' => '']])->assertSessionHasNoErrors();
        $this->assertSame(['nodes' => 50], $this->institution->refresh()->lens_limits);
        $this->post(route('settings.update'), ['name' => 'Riverside Archives'])->assertSessionHasNoErrors();
        $this->assertSame(['nodes' => 50], $this->institution->refresh()->lens_limits, 'a form without the fields leaves them');
    }

    // 28d: keeping.

    private function lens(array $change = [], string $sharing = 'private'): Lens
    {
        $lens = app(Lenses::class)->save($this->editor, $this->definition($change), 'research');
        if ($sharing !== 'private') {
            app(Lenses::class)->share($this->editor, $lens, $sharing);
        }

        return $lens->refresh();
    }

    public function test_a01_a_lens_writes_nothing_to_the_catalogue(): void
    {
        $rows = fn () => collect(['record_resources', 'agents', 'activities', 'relations', 'relation_assertions', 'names', 'record_memberships'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
        $before = $rows();
        $one = app(Lenses::class)->run($this->lens(), $this->editor);
        $two = app(Lenses::class)->run($this->lens(['seeds' => [$this->e['minutes']->iri]]), $this->editor);
        $this->assertSame($before, $rows());
        $this->assertContains($this->e['council']->iri, $one->result->manifest['selected']);
        $this->assertContains($this->e['council']->iri, $two->result->manifest['selected'], 'the same entity, by the same IRI, in both');
    }

    public function test_a05_a_shared_lens_shows_each_reader_only_what_they_may_read(): void
    {
        $lens = $this->lens(['seeds' => [$this->e['council']->iri, $this->e['letters']->iri]], 'institution');
        $this->embargo('minutes');
        $this->embargo('letters');
        $mine = app(Lenses::class)->run($lens, $this->editor);
        $theirs = app(Lenses::class)->run($lens, $this->reader);
        $this->assertSame(['clerk', 'council', 'letters', 'meetings', 'minutes'], $this->names($mine->result->manifest['selected']));
        $this->assertSame(['council', 'meetings'], $this->names($theirs->result->manifest['selected']));
        $this->assertSame('succeeded', $theirs->status->notation);
        $page = $this->actingAs($this->reader)->get(route('lenses.result', $theirs))->assertOk()->assertSee('Complete within what you may read');
        foreach (['Council minutes', 'Letters received', $this->e['minutes']->iri, $this->e['letters']->iri] as $hidden) {
            $page->assertDontSee($hidden, false);
            $this->get(route('lenses.show', $lens))->assertOk()->assertDontSee($hidden, false);
        }
        // A result is its reader's alone, and another institution sees neither.
        $this->get(route('lenses.result', $mine))->assertNotFound();
        $this->get(route('lenses.manifest', $mine))->assertNotFound();
        $this->get(route('lenses.definition', $lens))->assertForbidden();
        $other = $this->account($this->install('Hilltop Archives', 'https://hilltop.example.org'), 'Other', 'administrator');
        $this->actingAs($other)->get(route('lenses.show', $lens))->assertNotFound();
        $this->post(route('lenses.run', $lens))->assertNotFound();
        $this->get(route('lenses.result', $mine))->assertNotFound();
        $this->assertSame([], (new LensReader($other->institution, $other))->byIri([$this->e['council']->iri]));
    }

    public function test_a09_a10_a_run_after_a_change_is_another_and_the_first_stays_as_it_was(): void
    {
        $lens = $this->lens();
        $first = app(Lenses::class)->run($lens, $this->editor);
        $kept = $first->result->sha256;
        app(RelationService::class)->create($this->e['letters'], 'creation', $this->e['council'], [], $this->editor);
        $second = app(Lenses::class)->run($lens, $this->editor);
        $this->assertNotSame($first->id, $second->id);
        $this->assertCount(count($first->result->manifest['selected']) + 2, $second->result->manifest['selected'], 'the letters, and the clerk who wrote them');
        $this->assertSame($kept, $first->refresh()->result->sha256);
        $this->assertTrue($first->result->intact());
        $this->assertSame('manifest-only', $first->result->manifest['replayLevel']);
        $this->actingAs($this->editor)->get(route('lenses.result', $first))->assertOk()->assertSee('The catalogue as it stood is not kept');
        $manifest = $this->get(route('lenses.manifest', $first))->assertOk()->getContent();
        $this->assertSame($kept, hash('sha256', $manifest), 'what is downloaded is what the checksum is over');
        try {
            DB::transaction(fn () => DB::table('lens_results')->where('id', $first->result->id)->update(['sha256' => str_repeat('0', 64)]));
            $this->fail('a result kept does not change');
        } catch (QueryException $e) {
            $this->assertStringContainsString('does not change once kept', $e->getMessage());
        }
    }

    public function test_a11_a_result_is_not_shown_once_what_it_names_may_not_be_read(): void
    {
        $lens = $this->lens([], 'institution');
        $run = app(Lenses::class)->run($lens, $this->reader);
        $this->actingAs($this->reader)->get(route('lenses.result', $run))->assertOk()->assertSee('Council minutes');
        $this->embargo('minutes');
        $this->get(route('lenses.result', $run))->assertStatus(409)->assertDontSee('Council minutes')->assertSee('Run the lens again');
        $this->get(route('lenses.manifest', $run))->assertStatus(409);
        // Nor once the lens itself is taken back.
        $again = app(Lenses::class)->run($lens, $this->reader);
        app(Lenses::class)->share($this->editor, $lens, 'private');
        $this->get(route('lenses.result', $again))->assertNotFound();
    }

    public function test_a17_a_change_made_from_an_older_revision_is_refused(): void
    {
        $lens = $this->lens();
        app(Lenses::class)->save($this->editor, $this->definition(['depth' => 1]), 'research', $lens, 1);
        $this->refused(LensError::CONFLICT, fn () => app(Lenses::class)->save($this->editor, $this->definition(['depth' => 3]), 'research', $lens, 1));
        $lens->refresh();
        $this->assertSame([2, 1], [$lens->current_revision, $lens->current()->definition['depth']]);
        $this->assertSame(2, $lens->revisions()->firstWhere('number', 1)->definition['depth'], 'the first revision is still what it was');
    }

    public function test_a_starting_point_and_a_lens_are_only_those_one_may_use(): void
    {
        $this->embargo('minutes');
        $this->refused(LensError::NOT_AVAILABLE, fn () => app(Lenses::class)->save($this->reader, $this->definition(['seeds' => [$this->e['minutes']->iri]]), 'research'));
        $lens = $this->lens([], 'institution');
        $this->refused(LensError::NOT_AVAILABLE, fn () => app(Lenses::class)->save($this->reader, $this->definition(), 'research', $lens, 1));
        $own = app(Lenses::class)->save($this->reader, $this->definition(), 'research');
        $this->refused(LensError::NOT_AVAILABLE, fn () => app(Lenses::class)->share($this->reader, $own, 'public'));
    }

    public function test_a_large_run_waits_for_a_worker_and_may_be_cancelled(): void
    {
        // It may gather 1,000 and finds three: it does not wait.
        Queue::fake();
        $this->assertSame('succeeded', app(Lenses::class)->run($this->lens(), $this->editor)->status->notation);
        Queue::assertNothingPushed();
        config(['workspace.lenses.queued_above' => 1]);
        $waits = app(Lenses::class)->run($this->lens(), $this->editor);
        $this->actingAs($this->editor)->get(route('lenses.result', $waits))->assertOk()->assertSee('The lens waits for its turn.');
        $this->post(route('lenses.cancel', $waits))->assertRedirect();
        $this->assertSame('cancelled', app(Lenses::class)->execute($waits->refresh())->status->notation, 'no worker runs it after that');
        $this->assertNull($waits->refresh()->result);
        $later = app(Lenses::class)->run($this->lens(), $this->editor);
        $this->assertSame('succeeded', app(Lenses::class)->execute($later)->status->notation, 'the worker runs it within its full limits');
        $this->assertCount(3, $later->refresh()->result->manifest['selected']);
    }

    // 28e: on the screen.

    public function test_a_lens_is_made_from_a_preset_run_and_shown_both_ways(): void
    {
        $this->actingAs($this->editor)->get(route('lenses.index'))->assertOk()->assertSee('Governance')->assertSee(route('lenses.create', ['preset' => 'governance']));
        $form = $this->get(route('lenses.create', ['preset' => 'governance', 'seed' => [$this->e['council']->iri]]))->assertOk()->assertSee('Town Council')->assertSee('rico:isOrWasPerformedBy');
        $this->assertMatchesRegularExpression('~value="'.preg_quote(LensDefinition::RICO.'isOrWasPerformedBy').'"[^>]*checked~', $form->getContent());

        // Finding a starting point keeps what was filled in.
        $input = ['title' => 'The council', 'purpose' => 'governance', 'predicates' => [LensDefinition::RICO.'isOrWasPerformedBy', LensDefinition::RICO.'hasCreator'], 'direction' => 'both', 'depth' => 1,
            'kinds' => ['documented'], 'statuses' => ['accepted']];
        $this->from(route('lenses.create'))->followingRedirects()->post(route('lenses.store'), ['do' => 'find', 'find' => 'council'] + $input)->assertOk()->assertSee('value="The council"', false)->assertSee('Town Council (corporate body)');
        $this->assertSame(0, Lens::count());
        $this->from(route('lenses.create'))->post(route('lenses.store'), ['do' => 'run'] + $input)->assertSessionHasErrors('seeds');

        $this->post(route('lenses.store'), ['do' => 'run', 'seeds' => [$this->e['council']->iri]] + $input)->assertRedirect();
        $run = LensExecution::sole();
        $graph = $this->get(route('lenses.result', $run))->assertOk()->assertSee('id="graph-canvas"', false)->assertSee('Council meetings');
        // A08: the table is the same result, and neither page ran the lens again.
        $table = $this->get(route('lenses.result', [$run, 'as' => 'table']))->assertOk()->assertSee('<caption', false)->assertSee('Council meetings')->assertSee('Minute book 1, p. 3')
            ->assertSee('scope="row"', false)->assertSee(route('agents.show', $this->e['council']));
        foreach ([$graph, $table] as $page) {
            $page->assertSee($run->result->manifest['id'])->assertSee($run->result->sha256);
        }
        $this->assertSame(1, LensExecution::count());

        $lens = Lens::sole();
        $this->get(route('lenses.edit', $lens))->assertOk()->assertSee('value="The council"', false);
        $this->post(route('lenses.update', $lens), ['do' => 'save', 'revision' => 1, 'seeds' => [$this->e['council']->iri], 'depth' => 2] + $input)->assertRedirect(route('lenses.show', $lens));
        $this->get(route('lenses.show', $lens))->assertOk()->assertSee('revision 1');
        $json = $this->get(route('lenses.definition', $lens))->assertOk()->json();
        $this->assertSame(2, $json['revision']);
        LensDefinition::parse(json_decode(json_encode($json), true), $this->institution);
        $this->get($lens->iri)->assertRedirect(route('lenses.show', $lens));
        $this->post(route('lenses.destroy', $lens))->assertRedirect(route('lenses.index'));
        $this->assertSame([0, 0], [Lens::count(), LensExecution::count()]);
    }

    public function test_a_partial_result_and_a_models_marks_are_said_on_the_page(): void
    {
        $proposed = app(RelationService::class)->create($this->e['fonds'], 'subject', $this->e['mayor'], [], $this->editor, ['origin' => 'model', 'label' => 'Test model', 'confidence' => 0.7]);
        app(RelationService::class)->review($proposed->assertions()->first(), true, $this->editor);
        $lens = $this->lens(['seeds' => [$this->e['fonds']->iri], 'predicates' => [LensDefinition::iri('rico:hasOrHadSubject')], 'assertionKinds' => ['documented', 'inferred']]);
        $this->actingAs($this->editor)->get(route('lenses.result', [app(Lenses::class)->run($lens, $this->editor), 'as' => 'table']))->assertOk()->assertSee('Asserted by a model: Test model')
            ->assertSee('0.70')->assertSee('Accepted by a person')->assertSee('openricx:humanConfirmed');
        $small = app(Lenses::class)->run($this->lens(['limits' => ['nodes' => 2]]), $this->editor);
        $this->assertSame('partial', $small->status->notation);
        $this->get(route('lenses.result', $small))->assertOk()->assertSee('This result is partial.')->assertDontSee('Complete within what you may read');
    }

    public function test_the_public_runs_only_public_lenses_and_over_what_is_published(): void
    {
        $private = $this->lens([], 'institution');
        $lens = $this->lens(['title' => 'Who made the minutes'], 'public');
        $this->get(self::SITE.'/discover/lenses')->assertOk()->assertSee('Who made the minutes')->assertDontSee($private->title);
        $this->get(self::SITE.'/discover/lenses/'.$private->id)->assertNotFound();
        $this->get(self::SITE.'/discover/lenses/'.$lens->id.'?as=table')->assertOk()->assertSee('Council minutes')->assertSee(route('discover.record', $this->e['minutes']->id));
        $this->get(self::SITE.'/discover/lenses/'.$lens->id)->assertOk();
        $this->assertSame(1, LensExecution::where('is_public', true)->count(), 'a second look does not run it again');

        // Withheld since: the next look runs it again and leaves it out.
        $this->embargo('minutes');
        $this->get(self::SITE.'/discover/lenses/'.$lens->id.'?as=table')->assertOk()->assertDontSee('Council minutes')->assertDontSee($this->e['minutes']->id)->assertSee('Council meetings');
        $this->assertSame(2, LensExecution::where('is_public', true)->count());

        config(['workspace.modules' => '']);
        $this->get(self::SITE.'/discover/lenses')->assertNotFound();
        $this->actingAs($this->editor)->get(route('lenses.index'))->assertNotFound();
    }

    public function test_the_catalogue_leads_to_the_public_lenses_and_a_search_finds_them_by_title(): void
    {
        $this->lens(['title' => 'Minutes nobody outside may see'], 'institution');
        $this->get(self::SITE.'/discover')->assertOk()->assertDontSee('Contextual lenses (CDKR)');
        $lens = $this->lens(['title' => 'Who made the Café minutes'], 'public');
        $shown = route('discover.lenses.show', $lens);
        $this->get(self::SITE.'/discover')->assertOk()->assertSee('Contextual lenses (CDKR)')->assertSee(route('discover.lenses'));
        // Every word, without regard to case or accents, and of the public's lenses alone, whoever is looking.
        $this->get(self::SITE.'/discover?q=cafe+MINUTES')->assertOk()->assertSee($shown);
        $this->actingAs($this->editor)->get(self::SITE.'/discover?q=minutes')->assertOk()->assertSee($shown)->assertDontSee('Minutes nobody outside may see');
        foreach (['q=minutes+harbour', 'q=minutes&kind=records', 'q=minutes&match=pattern', 'q=minutes&page=2'] as $other) {
            $this->get(self::SITE.'/discover?'.$other)->assertOk()->assertDontSee($shown);
        }
        config(['workspace.modules' => '']);
        $this->get(self::SITE.'/discover?q=minutes')->assertOk()->assertDontSee($shown);
        $this->get(self::SITE.'/discover')->assertOk()->assertDontSee('Contextual lenses (CDKR)');
    }

    public function test_the_record_and_its_graph_offer_a_lens_to_start_from(): void
    {
        $this->get(self::SITE.'/discover/graph/records/'.$this->e['fonds']->id)->assertOk()->assertDontSee('Make a lens from here');
        $this->actingAs($this->editor)->get(self::SITE.'/discover/graph/records/'.$this->e['fonds']->id)->assertOk()->assertSee(route('lenses.create', ['seed' => [$this->e['fonds']->iri]]));
        $this->get(self::SITE.'/discover/records/'.$this->e['fonds']->id.'/explorer')->assertOk()->assertSee('Make a lens from here');
    }
}
