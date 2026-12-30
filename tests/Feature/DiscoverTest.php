<?php

// RelaRiC - the public catalogue and its graph (WS-009; the V0.1 demonstration steps 9 and 10).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\ActivityService;
use App\Description\AgentService;
use App\Description\DateService;
use App\Description\IdentifierService;
use App\Description\InstantiationService;
use App\Description\PlaceService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Discovery\Shapes;
use App\Models\Activity;
use App\Models\Agent;
use App\Models\Concept;
use App\Models\Instantiation;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use App\Relations\RelationService;
use App\Vocabulary\ConceptService;
use App\Vocabulary\SkosImporter;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Imagick;
use ImagickPixel;
use Tests\TestCase;

class DiscoverTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private string $store;

    private RecordResource $fonds;

    private RecordResource $item;

    private RecordResource $closed;

    private Agent $clerk;

    private Activity $wedding;

    private Instantiation $scan;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = sys_get_temp_dir().'/workspace-objects-'.bin2hex(random_bytes(6));
        config(['workspace.object_store' => $this->store]);
        $this->loadBundledVocabularies();
        foreach (['role-type', 'activity-type'] as $fixture) {
            app(SkosImporter::class)->import(file_get_contents(base_path("tests/Fixtures/$fixture.ttl")));
        }
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($institution);
        $this->editor = app(AccountService::class)->create($institution, 'Editor', 'editor@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->editor, 'editor');
        $records = app(RecordService::class);
        $relations = app(RelationService::class);
        $holder = app(RepositoryService::class)->create($institution, 'Riverside Archives', 'en', 'RA');
        $this->fonds = $records->create($institution, self::LEVEL.'fonds', 'Riverside Parish Council records', 'en', null, $holder, 'RPC');
        $this->item = $records->create($institution, self::LEVEL.'item', 'Letter of 3 May 1902', 'en', $this->fonds, null, '1');
        $records->describe($this->item, ['scope-and-content' => 'Names the witness at the marriage.'], 'en');
        $this->closed = $records->create($institution, self::LEVEL.'item', 'Closed personnel file', 'en', $this->fonds, null, '2');
        $this->clerk = app(AgentService::class)->create($institution, 'person', 'Botha, Jan (parish clerk)', 'en');
        $this->wedding = app(ActivityService::class)->create($institution, 'Marriage of Johanna Engelbrecht and Pieter de Wet', 'en',
            Concept::where('iri', Activity::TYPES.'production')->value('id'));
        $relations->create($this->wedding, 'participation', $this->clerk, ['role' => 'witness'], $this->editor);
        // Published, a production names its date and what it resulted in (Provenance & Event, roadmap phase 24).
        app(DateService::class)->add($this->wedding, ['property' => 'associated', 'normalized' => '1902-05-03']);
        $relations->create($this->wedding, 'result', $this->item, [], $this->editor);
        $relations->create($this->item, 'documentation', $this->wedding, [], $this->editor);
        $relations->create($this->item, 'creation', $this->clerk, [], $this->editor);
        $place = app(PlaceService::class)->create($institution, 'Riverside', 'en');
        $relations->create($place, 'place', $this->wedding, [], $this->editor);
        $concepts = app(ConceptService::class);
        $relations->create($this->item, 'subject', $concepts->create($concepts->schemeOfKind($institution, 'subject'), ['label' => 'Marriages', 'language' => 'en']), [], $this->editor);
        $image = new Imagick;
        $image->newImage(800, 600, new ImagickPixel('#d8c9a3'));
        $image->setImageFormat('png');
        $path = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($path, $image->getImageBlob());
        $this->scan = app(InstantiationService::class)->upload($this->item, $path, 'letter.png', 'en', 'Scan of the letter');

        $publication = app(PublicationService::class);
        foreach ([$holder, $this->fonds, $this->item, $this->clerk, $this->wedding, $place] as $entity) {
            $publication->apply($entity, 'publish', null, false, $this->editor);
        }
        // Published, then changed: the change is a draft.
        $records->describe($this->item, ['archivists-note' => 'Draft note, not yet reviewed.'], 'en');
    }

    protected function tearDown(): void
    {
        if (is_dir($this->store)) {
            exec('rm -rf '.escapeshellarg($this->store));
        }
        parent::tearDown();
    }

    public function test_step_9_only_what_is_published_appears_and_drafts_never(): void
    {
        $this->get('/')->assertRedirect(route('discover.home'));
        $this->get('/discover')->assertOk()->assertSee('Riverside Parish Council records')->assertSee('2 archival descriptions')->assertDontSee('Closed personnel file');
        $this->get('/discover?q=letter')->assertOk()->assertSee('Letter of 3 May 1902')->assertDontSee('Closed personnel');
        $this->get('/discover?q=closed')->assertSee('No results found.');
        $this->get('/discover?q=botha&kind=agents')->assertSee('Botha, Jan (parish clerk)');
        $this->get("/discover/records/{$this->closed->id}")->assertNotFound();
        $this->get("/discover/graph/records/{$this->closed->id}")->assertNotFound();

        $page = $this->get("/discover/records/{$this->item->id}")->assertOk();
        $page->assertSee('Names the witness at the marriage.')->assertDontSee('Draft note, not yet reviewed.')->assertSee('Botha, Jan (parish clerk)')
            ->assertSee('Marriages')->assertSee('Documents')->assertSee('rico:scopeAndContent')->assertSee('Scan of the letter');
        $this->assertStringNotContainsString('Closed personnel file', $this->get("/discover/records/{$this->fonds->id}")->getContent());
        // The title comes first, then the image, then the description (phase 26), on the public page and on the staff page.
        $page->assertSeeInOrder(['<h1', route('discover.file', $this->scan->file('reference')), 'About these records'], false);
        $this->actingAs($this->editor)->get(route('records.show', $this->item))->assertOk()
            ->assertSeeInOrder(['<h1', 'aria-label="Digital copies"', route('files.show', $this->scan->file('reference')), 'aria-label="Summary"'], false);
        auth()->logout();

        // The reference copy reaches the public; the master does not (the Public role has no read-master).
        $this->get(route('discover.file', $this->scan->file('reference')))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('discover.file', $this->scan->file('master')))->assertNotFound();
        app(InstantiationService::class)->updateFacts($this->scan, 'digital-file', 'withdrawn');
        $this->get(route('discover.file', $this->scan->file('reference')))->assertNotFound();
    }

    public function test_a_record_shows_who_created_it_apart_from_who_accumulated_it_as_ric_has_them(): void
    {
        $collector = app(AgentService::class)->create(Institution::sole(), 'person', 'Naidoo, Priya', 'en');
        app(RelationService::class)->create($this->item, 'accumulation', $collector, [], $this->editor);
        app(PublicationService::class)->apply($collector, 'publish', null, false, $this->editor);

        $this->get(route('discover.record', $this->item->id))->assertOk()->assertDontSee('Creator(s)')
            ->assertSeeInOrder(['Creation and accumulation', 'Was accumulated by', 'Naidoo, Priya', 'rico:AccumulationRelation', 'Was created by', 'Botha, Jan (parish clerk)', 'rico:CreationRelation'], false);
    }

    public function test_a_long_value_starts_shortened_with_more_to_show_all_of_it_and_a_short_one_does_not(): void
    {
        $long = "Technical Metadata:\n\n".implode("\n", array_map(fn ($i) => "Tag $i: value $i", range(1, 20)))."\nThe last line.";
        app(RecordService::class)->describe($this->fonds, ['physical-characteristics' => $long], 'en');
        app(PublicationService::class)->apply($this->fonds, 'publish', null, false, $this->editor);

        foreach ([$this->get("/discover/records/{$this->fonds->id}"), $this->actingAs($this->editor)->get(route('records.show', $this->fonds))] as $page) {
            $page->assertOk()->assertSee('class="long"', false)->assertSee('The last line.')->assertSee('<span class="long-more">more</span>', false);
            // A details element inside a p is moved out of it by the browser, and "more" then does nothing.
            $this->assertDoesNotMatchRegularExpression('~<p[^>]*class="long"~', $page->getContent());
        }
        auth()->logout();
        $this->get("/discover/records/{$this->item->id}")->assertSee('Names the witness at the marriage.')->assertDontSee('class="long"', false);
    }

    public function test_the_home_page_shows_the_introduction_the_collections_carousel_and_the_credits(): void
    {
        $institution = Institution::find($this->fonds->institution_id);
        $institution->update(['catalogue_introduction' => "Records of the parish council.\n\nSee https://example.org/about for more. <script>alert(1)</script>",
            'catalogue_credits' => 'Place names: Example Gazetteer, version 2 (2026), https://example.org/gazetteer']);
        app(RecordService::class)->create($institution, self::LEVEL.'fonds', 'Unpublished vestry minutes', 'en', null, $this->fonds->repository, 'VM');

        $page = $this->get('/discover')->assertOk()
            ->assertSee('Records of the parish council.')->assertSee('<a href="https://example.org/about">https://example.org/about</a>', false)
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false)
            ->assertSee('<h2 id="credits">Credits</h2>', false)->assertSee('<a href="https://example.org/gazetteer">', false)
            ->assertSee('aria-roledescription="carousel"', false)->assertSee('class="carousel-pause" aria-pressed="false"', false);
        // The fonds is shown with the picture of the letter inside it, and how much it holds; a draft never is.
        preg_match('~<section class="collections-carousel".*?</section>~s', $page->getContent(), $carousel);
        $this->assertStringContainsString('Riverside Parish Council records', $carousel[0]);
        $this->assertStringContainsString(route('discover.file', $this->scan->file('thumbnail')), $carousel[0]);
        $this->assertStringContainsString('1 unit inside', $carousel[0]);
        $this->assertStringNotContainsString('Unpublished vestry minutes', $page->getContent());

        $institution->update(['catalogue_introduction' => null, 'catalogue_credits' => null]);
        $this->get('/discover')->assertDontSee('id="credits"', false)->assertDontSee('class="catalogue-lede"', false);
    }

    public function test_the_hierarchy_tree_stands_beside_a_record_with_only_what_the_reader_may_see(): void
    {
        // Heratio's sidebar treeview: the units above, the current one marked, its children or its neighbours.
        $page = $this->get("/discover/records/{$this->item->id}")->assertOk()->getContent();
        preg_match('~<nav class="tree" aria-label="Hierarchy">.*?</nav>~s', $page, $tree);
        $this->assertStringContainsString('href="'.route('discover.record', $this->fonds->id).'"', $tree[0]);
        $this->assertStringContainsString('<strong aria-current="page">Letter of 3 May 1902</strong>', $tree[0]);
        $this->assertStringNotContainsString('Closed personnel file', $tree[0], 'a draft is not in the public tree');
        $this->assertStringContainsString('<details class="tree-panel" open>', $tree[0], 'the panel opens and closes, open to start');

        $fonds = $this->get("/discover/records/{$this->fonds->id}")->getContent();
        preg_match('~<nav class="tree" aria-label="Hierarchy">.*?</nav>~s', $fonds, $tree);
        $this->assertStringContainsString('Letter of 3 May 1902', $tree[0]);
        $this->assertStringNotContainsString('Closed personnel file', $tree[0]);
        $this->get("/discover/records/{$this->fonds->id}/tree")->assertOk()->assertJsonPath('items.0.title', 'Letter of 3 May 1902')->assertJsonCount(1, 'items')->assertJsonPath('more', false);
        $this->get("/discover/records/{$this->closed->id}/tree")->assertNotFound();

        // Signed in, the closed file is there.
        $this->actingAs($this->editor)->get("/records/{$this->fonds->id}")->assertSee('<nav class="tree" aria-label="Hierarchy">', false)->assertSee('Closed personnel file');
        $this->actingAs($this->editor)->get("/records/{$this->fonds->id}/tree-branch")->assertOk()->assertJsonCount(2, 'items');
    }

    public function test_identifiers_show_in_the_public_catalogue_with_web_addresses_as_links(): void
    {
        app(IdentifierService::class)->add($this->clerk, ['type' => 'other', 'value' => 'https://rdf.archives-nationales.culture.gouv.fr/agent/000001'], $this->editor);
        $this->get("/discover/agents/{$this->clerk->id}")->assertOk()->assertSee('<h2 id="identifiers-heading">', false)
            ->assertSee('<a href="https://rdf.archives-nationales.culture.gouv.fr/agent/000001" rel="noopener">', false);
    }

    public function test_a_unit_with_no_picture_of_its_own_shows_the_pictures_of_the_units_inside_it(): void
    {
        // Heratio's imageflow: the fonds has no file, the letter inside it has the scan.
        $page = $this->get("/discover/records/{$this->fonds->id}")->assertOk()->assertSee('aria-label="Pictures of the units inside"', false)->getContent();
        preg_match('~<section aria-label="Pictures of the units inside".*?</section>~s', $page, $strip);
        $this->assertStringContainsString(route('discover.record', $this->item->id), $strip[0]);
        $this->assertStringContainsString(route('discover.file', $this->scan->file('thumbnail')), $strip[0]);
        $this->assertStringNotContainsString('Closed personnel file', $strip[0]);
        // The letter shows its own scan, and no strip.
        $this->get("/discover/records/{$this->item->id}")->assertDontSee('aria-label="Pictures of the units inside"', false);
        // The same strip on the staff page.
        $this->actingAs($this->editor)->get("/records/{$this->fonds->id}")->assertSee('aria-label="Pictures of the units inside"', false)->assertSee(route('records.show', $this->item), false);
        // "View children as compound?" No: no strip, on either page.
        $this->actingAs($this->editor)->get("/records/{$this->fonds->id}/edit")->assertSee('View children as compound?');
        $this->actingAs($this->editor)->post("/records/{$this->fonds->id}", ['language' => 'en', 'level' => $this->fonds->level->iri, 'identifier' => $this->fonds->identifier,
            'values' => ['title' => $this->fonds->described('title', ['en'])], 'display_as_compound' => '0'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse($this->fonds->fresh()->display_as_compound);
        $this->actingAs($this->editor)->get("/records/{$this->fonds->id}")->assertDontSee('aria-label="Pictures of the units inside"', false);
        auth()->logout();
        $this->get("/discover/records/{$this->fonds->id}")->assertDontSee('aria-label="Pictures of the units inside"', false);
    }

    public function test_a_repository_lists_the_published_units_it_holds_at_the_top_and_no_draft(): void
    {
        $repository = $this->fonds->repository;
        app(RecordService::class)->create($repository->institution, self::LEVEL.'fonds', 'Unpublished vestry minutes', 'en', null, $repository, 'VM');

        $this->get("/discover/repositories/{$repository->id}")->assertOk()
            ->assertSee('Holdings (1)')->assertSee('rico:isOrWasHolderOf')
            ->assertSee('href="'.route('discover.record', $this->fonds->id).'"', false)->assertSee('Riverside Parish Council records')
            ->assertDontSee('Unpublished vestry minutes')->assertDontSee('Closed personnel file')->assertDontSee('Letter of 3 May 1902');
    }

    /** After-the-freeze item 19: a graph of one's own, filled by finding and adding through the OpenRiC API. */
    public function test_a_reader_builds_a_graph_of_their_own(): void
    {
        $this->get(route('discover.graph.canvas'))->assertOk()->assertSee('Build a graph')->assertSee('Find a person, organisation, title or repository')
            ->assertSee('Clear graph')->assertSee('View in finding aid')->assertSee(str_replace('/', '\/', route('api.autocomplete')), false)->assertSee(str_replace('/', '\/', route('api.graph')), false)
            ->assertSee('"openric:nodes":[]', false);
        $this->get("/discover/graph/records/{$this->item->id}")->assertOk()->assertSee(route('discover.graph.canvas'), false);
        $this->get(route('discover.ways-in'))->assertOk()->assertSee(route('discover.graph.canvas'), false);
        // A record set's finding aid is its list of what is inside it.
        $this->assertStringContainsString('<h2 id="inside">', $this->get(route('discover.record', $this->fonds->id))->assertOk()->getContent());
    }

    public function test_step_10_the_graph_reaches_the_clerk_and_the_marriage_and_every_node_opens_its_page(): void
    {
        $this->get(route('discover.record', $this->item->id))->assertOk()
            ->assertSeeInOrder(['<h1 class="title"', 'href="'.route('discover.graph', ['records', $this->item->id]).'" class="button-secondary"', '<div class="record-boxes">'], false);
        $response = $this->get("/discover/graph/records/{$this->item->id}?depth=2")->assertOk();
        $html = $response->getContent();
        foreach (['Botha, Jan (parish clerk)', 'Marriage of Johanna Engelbrecht and Pieter de Wet', 'Riverside Parish Council records', 'Riverside'] as $name) {
            $this->assertTrue(str_contains($html, $name), "$name is in the graph");
        }
        $this->assertStringNotContainsString('Closed personnel file', $html);
        $response->assertSee('documents')->assertSee('has or had as a participant');
        // The light on the relations can be stopped (WCAG 2.2.2).
        $response->assertSee('js/graph-alive.js', false)->assertSee('data-act="still"', false);

        $document = new DOMDocument;
        @$document->loadHTML($html);
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query('//svg[@role="group"][@aria-labelledby="graph-title graph-desc"]')->length);
        // Invariant 5: every node is a RiC-O 1.1 or OpenRiC extension class.
        $classes = ['rico' => array_flip(file(resource_path('ontologies/rico-1.1.terms'), FILE_IGNORE_NEW_LINES)), 'openricx' => array_flip(file(resource_path('ontologies/openricx-ext.terms'), FILE_IGNORE_NEW_LINES))];
        $nodes = $xpath->query('//h3[.="Entities"]/following-sibling::ul[1]/li');
        $this->assertGreaterThanOrEqual(6, $nodes->length);
        foreach ($nodes as $li) {
            preg_match('/\b(rico|openricx):(\w+)/', $li->textContent, $m);
            $this->assertArrayHasKey($m[2] ?? '', $classes[$m[1] ?? 'rico'] ?? [], 'a node class from RiC-O or the extension: '.$li->textContent);
        }
        // Invariant 7, for people: every node with a page opens its own description.
        $links = collect(iterator_to_array($xpath->query('//svg//a/@href')))->map->value->unique();
        $this->assertGreaterThanOrEqual(5, $links->count());
        foreach ($links as $url) {
            $this->get($url)->assertOk();
        }
        $this->get("/discover/activities/{$this->wedding->id}")->assertOk()->assertSee('Botha, Jan (parish clerk)')->assertSee('as Witness');
        $this->get("/discover/agents/{$this->clerk->id}")->assertOk()->assertSee('Takes or took part in');

        // The same graph as an openric:Subgraph for the 2D and 3D viewer, served from the Workspace itself.
        $data = json_decode($xpath->query('//script[@id="graph-data"]')->item(0)->textContent, true);
        $this->assertSame('openric:Subgraph', $data['@type']);
        $this->assertCount(count($data['openric:nodes']), collect($data['openric:nodes'])->pluck('id')->unique());
        $this->assertContains($this->item->iri, collect($data['openric:nodes'])->pluck('id'));
        $this->assertSame([], collect($data['openric:nodes'])->filter(fn ($n) => $n['type'] === '')->pluck('label')->all());
        $this->assertTrue(collect($data['openric:edges'])->every(fn ($e) => in_array($e['source'], collect($data['openric:nodes'])->pluck('id')->all(), true)));
        $this->assertStringContainsString(asset('vendor/graph/openric-viewer.umd.js'), $html);
        foreach (['cytoscape.min.js', 'openric-viewer.umd.js', 'three.min.js', 'three-spritetext.min.js', '3d-force-graph.min.js'] as $file) {
            $this->assertFileExists(public_path('vendor/graph/'.$file));
        }
    }

    public function test_one_step_out_the_graph_draws_the_records_that_share_its_creator_or_date_as_jikn_anri_does(): void
    {
        // A second published letter by the same clerk on the same day, and the closed file by him too, which stays out.
        $records = app(RecordService::class);
        $other = $records->create(Institution::find($this->fonds->institution_id), self::LEVEL.'item', 'Letter of the same day', 'en', $this->fonds, null, '3');
        foreach ([$this->item, $other] as $letter) {
            app(DateService::class)->add($letter, ['property' => 'associated', 'normalized' => '1902-05-03']);
        }
        app(RelationService::class)->create($other, 'creation', $this->clerk, [], $this->editor);
        app(RelationService::class)->create($this->closed, 'creation', $this->clerk, [], $this->editor);
        app(PublicationService::class)->apply($other, 'publish', null, false, $this->editor);

        $html = $this->get(route('discover.graph', ['records', $this->item->id]))->assertOk()
            ->assertSee('Records that share its context')->assertSee('Letter of the same day')->assertSee('Shares: Botha, Jan (parish clerk)')
            ->assertSee('Zoom in')->assertSee('Fit to screen')->assertSee('Full screen')->assertSee('shares a creator, holder, place or date')
            ->assertSee('role="menu"', false)->assertSee('Expand')->assertSee('Centre here')->assertSee(json_encode(route('api.graph')), false)
            ->assertDontSee('Closed personnel file')->getContent();
        $document = new DOMDocument;
        @$document->loadHTML($html);
        $xpath = new DOMXPath($document);
        $data = json_decode($xpath->query('//script[@id="graph-data"]')->item(0)->textContent, true);
        $nodes = collect($data['openric:nodes'])->keyBy('id');
        // The date is a node of its own, on a named line from the letter; the other letter is reached through the clerk and the date, dashed.
        $date = $nodes->firstWhere('type', 'rico:DateRange');
        $this->assertNotNull($date);
        $this->assertStringContainsString('1902-05-03', $date['label']);
        $this->assertTrue(collect($data['openric:edges'])->contains(fn ($e) => $e['source'] === $this->item->iri && $e['target'] === $date['id'] && $e['predicate'] === 'rico:isAssociatedWithDate' && ! isset($e['style'])));
        $dashed = collect($data['openric:edges'])->where('style', 'dashed');
        $this->assertTrue($dashed->contains(fn ($e) => in_array($other->iri, [$e['source'], $e['target']], true)));
        $this->assertCount(1, $nodes->filter(fn ($n) => $n['id'] === $other->iri), 'drawn once, though it shares the clerk and the date');
        $this->assertTrue($nodes->every(fn ($n) => is_numeric($n['x'] ?? null) && is_numeric($n['y'] ?? null)), 'every node placed');
        // Staff reach the same graph from the record's own page, once it is published; a closed draft offers none.
        $graph = route('discover.graph', ['records', $this->item->id]);
        $this->actingAs($this->editor)->get(route('records.show', $this->item))->assertSee('See it in the relationship graph')->assertSee($graph, false);
        $this->actingAs($this->editor)->get(route('records.show', $this->closed))->assertDontSee('See it in the relationship graph');
        $this->assertSame($this->item->iri, $data['openric:nodes'][0]['id'], 'the letter first, drawn larger');
        // The picture without JavaScript: shapes, the dashed line and the named line to the date.
        $this->assertGreaterThan(0, $xpath->query('//svg[@role="group"]//polygon')->length);
        $this->assertGreaterThan(0, $xpath->query('//svg[@role="group"]//line[@stroke-dasharray]')->length);
        $this->assertGreaterThan(0, $xpath->query('//svg[@role="group"]//text[.="is associated with date"]')->length);
        // Its colours are the moving graph's, by RiC-O class (the graph drawing convention): the date green, and the key says so.
        $this->assertGreaterThan(0, $xpath->query('//svg[@role="group"]//polygon[@fill="#74b816"]')->length);
        $this->assertStringContainsString('(rico:DateRange)', $xpath->query('//div[@id="graph-picture"]')->item(0)->textContent);
        // Each node carries its class's icon, as in the moving graph (#49): the letter's file-text, in ink that stands out on its fill.
        $icons = $xpath->query('//svg[@role="group"]//svg[@viewbox="0 0 256 256"]');
        $this->assertGreaterThan(0, $icons->length, 'icons in the picture without JavaScript');
        $this->assertSame('#ffffff', Shapes::ink('#6f42c1'));
        $this->assertSame('#0f2328', Shapes::ink('#ffc107'));
        $this->assertSame('file-text', Shapes::iconName(['kind' => 'record', 'class' => 'rico:Record']));
        $this->assertSame('bank', Shapes::iconName(['kind' => 'repository', 'class' => 'rico:CorporateBody']));
        // Two steps out, and the API, keep the plain graph.
        $this->get(route('discover.graph', ['records', $this->item->id, 'depth' => 2]))->assertOk()->assertDontSee('Records that share its context');
    }

    public function test_persistent_iris_open_the_public_page_in_a_browser_and_the_json_ld_for_data(): void
    {
        $this->get($this->item->iri, ['Accept' => 'text/html'])->assertStatus(303)->assertRedirect(route('discover.record', $this->item->id));
        $this->get($this->wedding->iri, ['Accept' => 'text/html'])->assertRedirect(route('discover.activity', $this->wedding->id));
        $this->get($this->item->iri, ['Accept' => 'application/ld+json'])->assertRedirect(route('api.record', $this->item->id));
        $this->actingAs($this->editor)->get($this->item->iri, ['Accept' => 'text/html'])->assertRedirect(route('records.show', $this->item));
        $this->actingAs($this->editor)->get('/')->assertOk();
    }
}
