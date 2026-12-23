<?php

// RelaRiC - lens results frozen to be cited (roadmap phase 28h, ADR 0027): what a frozen result keeps, what outlives what, who may read it, how it is cited, withdrawn and put in a replication pack. The tests named A.. are the acceptance tests of OpenRiC CDKR Document 02, section 11. Everything here is made up.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\AgentService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Discovery\Lens\Editions;
use App\Discovery\Lens\LensDefinition;
use App\Discovery\Lens\Lenses;
use App\Discovery\Lens\LensRdf;
use App\Models\Agent;
use App\Models\Institution;
use App\Models\LensDefinition as Lens;
use App\Models\LensEdition;
use App\Models\RecordResource;
use App\Models\Repository;
use App\Models\User;
use App\Relations\RelationService;
use App\Research\ProjectReasoning;
use App\Research\Projects;
use App\Research\ReplicationPack;
use App\Rights\Embargoes;
use App\Support\Vocab;
use App\Vocabulary\SkosImporter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class LensEditionTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://archives.example.org';

    private Institution $institution;

    private User $editor;

    private User $reader;

    private Agent $council;

    private Repository $holder;

    private RecordResource $minutes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => self::SITE]);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->editor = $this->account('Editor', 'editor');
        $this->reader = $this->account('Reader', null);
        $this->holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $this->minutes = app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/series', 'Council minutes', 'en', null, $this->holder, '1');
        $this->council = app(AgentService::class)->create($this->institution, 'corporate-body', 'Town Council', 'en');
        app(RelationService::class)->create($this->minutes, 'creation', $this->council, [], $this->editor);
        app(PublicationService::class)->apply($this->minutes, 'publish', null, false, $this->editor);
        app(PublicationService::class)->apply($this->council, 'publish', null, false, $this->editor);
    }

    private function account(string $name, ?string $role): User
    {
        $user = app(AccountService::class)->create($this->institution, $name, strtolower($name).'@archives.example.org', 'correct horse battery staple');
        if ($role) {
            app(AccountService::class)->grantTemplateRole($user, $role);
        }

        return $user;
    }

    private function lens(string $sharing = 'private'): Lens
    {
        $lens = app(Lenses::class)->save($this->editor, ['schemaVersion' => '1', 'title' => 'The council and its records', 'purpose' => '', 'seeds' => [$this->council->iri],
            'predicates' => [LensDefinition::iri('rico:hasCreator')], 'direction' => 'both', 'depth' => 1, 'assertionKinds' => ['documented'], 'reviewStatuses' => ['accepted']], 'research');
        app(Lenses::class)->share($this->editor, $lens, $sharing);

        return $lens->refresh();
    }

    private function frozen(string $sharing = 'private', ?Lens $lens = null): LensEdition
    {
        return app(Editions::class)->freeze($this->editor, app(Lenses::class)->run($lens ?? $this->lens(), $this->editor), 'Records of the council', 'Steyn, Anna', $sharing);
    }

    private function embargo(): void
    {
        app(Embargoes::class)->impose($this->minutes, ['type' => 'full', 'reason' => 'copyright', 'starts_on' => now()->subDay()->toDateString()], false, $this->editor);
    }

    private function unchangeable(callable $work, string $says): void
    {
        try {
            DB::transaction($work);
            $this->fail('the database lets a frozen result change');
        } catch (QueryException $e) {
            $this->assertStringContainsString($says, $e->getMessage());
        }
    }

    public function test_a09_a10_a_frozen_result_outlives_its_lens_its_runs_and_its_maker(): void
    {
        $lens = $this->lens();
        $run = app(Lenses::class)->run($lens, $this->editor);
        $this->actingAs($this->editor)->get(route('lenses.result', $run))->assertOk()->assertSee('Freeze this result to cite it');
        $this->post(route('lenses.freeze', $run), ['title' => 'Records of the council', 'creator' => 'Steyn, Anna', 'sharing' => 'institution'])->assertRedirect();
        $edition = LensEdition::firstOrFail();
        $this->assertSame(self::SITE.'/lens-result/'.$edition->id, $edition->iri);
        $this->assertSame($run->result->sha256, $edition->sha256);
        // What it names is not copied: it holds IRIs.
        $this->assertStringNotContainsString('Council minutes', (string) DB::table('lens_editions')->value('manifest'));

        $letter = app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/series', 'Letters received', 'en', null, $this->holder, '2');
        app(RelationService::class)->create($letter, 'creation', $this->council, [], $this->editor);
        $this->assertContains($letter->iri, app(Lenses::class)->run($lens, $this->editor)->result->manifest['selected']);
        app(Lenses::class)->delete($this->editor, $lens);
        $edition->refresh();
        $this->assertNull($edition->lens_definition_id);
        $page = $this->get(route('lenses.cited', $edition))->assertOk()->assertSee('Council minutes')->assertDontSee('Letters received')->assertSee('It was complete when it was run')->assertSee('matches the result kept')
            ->assertSee('The catalogue as it stood is not kept')->assertSee('Steyn, A. ('.now()->format('Y').')');
        $this->assertStringContainsString($edition->iri, $page->getContent());
        $this->get(route('lenses.cited', [$edition, 'as' => 'table']))->assertOk()->assertSee('Council minutes');
        $this->assertSame($edition->sha256, hash('sha256', $this->get(route('lenses.cited.manifest', $edition))->assertOk()->getContent()));
        $this->get(str_replace(self::SITE, '', $edition->iri))->assertRedirect(route('lenses.cited', $edition))->assertStatus(303);

        $this->unchangeable(fn () => DB::table('lens_editions')->update(['title' => 'Another']), 'does not change; freeze another');
        $this->unchangeable(fn () => DB::table('lens_editions')->update(['sha256' => str_repeat('0', 64)]), 'does not change; freeze another');
        DB::table('lens_editions')->update(['user_id' => null]);
        $this->actingAs($this->reader)->get(route('lenses.cited', $edition))->assertOk()->assertSee('Steyn, Anna');
    }

    public function test_a11_a_frozen_result_gives_nobody_a_right_to_read(): void
    {
        $edition = $this->frozen('public');
        $address = self::SITE.'/discover/lenses/cited/'.$edition->id;
        $this->get($address)->assertOk()->assertSee('Council minutes')->assertSee($edition->iri)->assertDontSee('Withdraw the result');
        $this->get(self::SITE.'/discover/lenses')->assertOk()->assertSee('Records of the council');
        $this->embargo();
        $this->get($address)->assertStatus(409)->assertDontSee('Council minutes')->assertDontSee($this->minutes->iri)->assertSee('none of it is shown');
        $this->get($address.'/manifest.json')->assertStatus(409)->assertDontSee($this->minutes->iri);
        // Its citation names its maker and its address, nothing in it.
        $this->assertStringNotContainsString($this->minutes->id, $this->get($address.'/citation?format=ris')->assertOk()->getContent());
        $this->assertSame($edition->sha256, $edition->refresh()->sha256);
        // And one that names what the public may not read is not offered to the public.
        $hidden = $this->frozen();
        $this->actingAs($this->editor)->post(route('lenses.cited.share', $hidden), ['sharing' => 'public'])->assertSessionHasErrors('lens');
        $this->assertSame('private', $hidden->refresh()->sharing->notation);
        $run = app(Lenses::class)->run($this->lens(), $this->editor);
        $this->post(route('lenses.freeze', $run), ['title' => 'T', 'creator' => 'C', 'sharing' => 'public'])->assertSessionHasErrors('lens');
        $this->assertSame(2, LensEdition::count());
    }

    public function test_a19_a_withdrawn_result_says_only_that_when_and_why(): void
    {
        $edition = $this->frozen('public');
        $address = self::SITE.'/discover/lenses/cited/'.$edition->id;
        $this->get($address)->assertOk()->assertHeader('Cache-Control', 'no-cache, private');
        $this->get($address.'/manifest.json')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->editor);
        $this->post(route('lenses.cited.destroy', $edition))->assertSessionHasErrors('lens');
        $this->post(route('lenses.cited.share', $edition), ['sharing' => 'private'])->assertSessionHasErrors('lens');
        $this->post(route('lenses.cited.withdraw', $edition), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('lenses.cited.withdraw', $edition), ['reason' => 'A relation in it was wrong.'])->assertRedirect();
        foreach ([$address, route('lenses.cited', $edition)] as $page) {
            $this->get($page)->assertStatus(410)->assertSee('A relation in it was wrong.')->assertSee($edition->iri)->assertDontSee('Records of the council')->assertDontSee('Council minutes');
            $this->get($page.'/manifest.json')->assertStatus(410);
            $this->get($page.'/citation')->assertStatus(410);
        }
        $this->get(self::SITE.'/discover/lenses')->assertOk()->assertDontSee('Records of the council');
        $this->get(route('lenses.index'))->assertOk()->assertDontSee('Records of the council');
        $this->post(route('lenses.cited.withdraw', $edition), ['reason' => 'Again'])->assertSessionHasErrors('lens');
        $this->unchangeable(fn () => DB::table('lens_editions')->update(['withdrawn_at' => null, 'withdrawn_reason' => null]), 'stays withdrawn');
    }

    public function test_only_its_keeper_changes_it_and_only_those_it_is_shown_to_see_it(): void
    {
        $edition = $this->frozen();
        $this->get(self::SITE.'/discover/lenses/cited/'.$edition->id)->assertNotFound();
        $this->actingAs($this->reader)->get(route('lenses.cited', $edition))->assertNotFound();
        $this->get(route('lenses.cited.citation', $edition))->assertNotFound();
        $this->get(route('lenses.index'))->assertDontSee('Records of the council');
        app(Editions::class)->share($this->editor, $edition, 'institution');
        $this->get(route('lenses.cited', $edition))->assertOk()->assertDontSee('Withdraw the result');
        foreach (['share' => ['sharing' => 'institution'], 'withdraw' => ['reason' => 'No'], 'destroy' => []] as $do => $with) {
            $this->post(route("lenses.cited.$do", $edition), $with)->assertForbidden();
        }
        // A run is frozen only by who ran it, and for the public only by who may publish.
        $run = app(Lenses::class)->run($this->lens('institution'), $this->editor);
        $this->post(route('lenses.freeze', $run), ['title' => 'T', 'creator' => 'C', 'sharing' => 'private'])->assertNotFound();
        $own = app(Lenses::class)->run($run->lens, $this->reader);
        $this->post(route('lenses.freeze', $own), ['title' => 'T', 'creator' => 'C', 'sharing' => 'public'])->assertSessionHasErrors('lens');
        $this->post(route('lenses.freeze', $own), ['title' => 'Mine', 'creator' => 'C', 'sharing' => 'private'])->assertSessionHasNoErrors();
        $mine = LensEdition::where('title', 'Mine')->firstOrFail();
        $this->post(route('lenses.cited.destroy', $mine))->assertRedirect(route('lenses.index'));
        $this->assertNull(LensEdition::find($mine->id));
    }

    public function test_what_the_public_sees_is_frozen_as_the_public_sees_it(): void
    {
        $draft = app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/series', 'A draft series', 'en', null, $this->holder, '3');
        app(RelationService::class)->create($draft, 'creation', $this->council, [], $this->editor);
        $lens = $this->lens('public');
        $this->actingAs($this->editor)->get(route('lenses.show', $lens))->assertOk()->assertSee('What the public sees now');
        $this->post(route('lenses.freeze-public', $lens), ['title' => 'For everyone', 'creator' => 'Riverside Archives'])->assertSessionHasNoErrors();
        $edition = LensEdition::firstOrFail();
        $this->assertSame('public', $edition->sharing->notation);
        $this->assertNotContains($draft->iri, $edition->manifest['selected']);
        $this->assertContains($this->minutes->iri, $edition->manifest['selected']);
        $this->post(route('lenses.freeze-public', $this->lens()), ['title' => 'T', 'creator' => 'C'])->assertNotFound();
    }

    public function test_it_is_cited_by_its_maker_its_title_and_its_address(): void
    {
        $edition = $this->frozen('public');
        foreach (Editions::FORMATS as $format) {
            $text = $this->get(self::SITE.'/discover/lenses/cited/'.$edition->id.'/citation?format='.$format)->assertOk()->getContent();
            foreach (['Steyn', 'Records of the council', $edition->iri] as $said) {
                $this->assertStringContainsString($said, $text, $format);
            }
        }
        $this->get(self::SITE.'/discover/lenses/cited/'.$edition->id.'/citation?format=word')->assertNotFound();
    }

    public function test_a_replication_pack_takes_the_frozen_results_its_analysis_names(): void
    {
        $edition = $this->frozen('institution');
        $project = app(Projects::class)->create($this->editor, ['title' => 'The council']);
        $gone = self::SITE.'/lens-result/00000000-0000-7000-8000-000000000000';
        app(ProjectReasoning::class)->saveResult($this->editor, $project, ['title' => 'Who wrote what', 'source_data_ref' => "See {$edition->iri}, and $gone."]);
        $pack = app(ReplicationPack::class)->assemble($this->editor, $project);
        $this->assertSame($edition->sha256, hash('sha256', $pack['files']["lens-result-{$edition->id}.json"]));
        $said = json_decode($pack['files']['lens-results.json'], true)[0];
        $this->assertSame([$edition->iri, 'manifest-only', $edition->sha256], [$said['identifier'], $said['replayLevel'], $said['sha256']]);
        $this->assertStringContainsString("lens-result-{$edition->id}.json", $pack['files']['ro-crate-metadata.json']);
        $this->assertCount(1, array_filter($pack['omitted'], fn ($o) => str_contains($o, $gone)));
        app(Editions::class)->withdraw($this->editor, $edition, 'Wrong');
        $pack = app(ReplicationPack::class)->assemble($this->editor, $project);
        $this->assertArrayNotHasKey('lens-results.json', $pack['files']);
        $this->assertCount(1, array_filter($pack['omitted'], fn ($o) => str_contains($o, $edition->iri)));
    }

    /** Roadmap 28h: the result as Linked Data in the lens terms of specification v0.64.0, built from its manifest. */
    public function test_a_frozen_result_is_exported_in_the_lens_terms_of_the_specification(): void
    {
        $edition = $this->frozen('public');
        $url = self::SITE.'/discover/lenses/cited/'.$edition->id.'/export';
        $graph = collect($this->get($url)->assertOk()->assertHeader('Content-Type', 'application/ld+json')->json('@graph'));
        $lens = $graph->firstWhere('@type', 'openricx:Lens');
        $run = $graph->firstWhere('@type', 'openricx:LensExecution');
        $result = $graph->firstWhere('@type', 'openricx:LensResult');
        $this->assertSame([$edition->lens->iri, $lens['@id'], $edition->iri], [$edition->manifest['definition']['id'], $run['prov:used']['@id'], $result['@id']]);
        $this->assertSame($run['@id'], $result['prov:wasGeneratedBy']['@id']);
        $this->assertSame('1', $run['openricx:lensRevision']['@value']);
        $this->assertContains(['@id' => $this->minutes->iri], $result['openricx:selects']);
        $this->assertSame(['Records of the council', 'Steyn, Anna'], [$result['dcterms:title'], $result['dcterms:creator']]);
        // A version 1 definition has no published grammar, so none is named; selection is never membership of a record set.
        $this->assertArrayNotHasKey('openricx:definitionGrammar', $lens);
        $this->assertStringNotContainsString('rico:includesOrIncluded', $this->get($url)->getContent());
        // Each statement followed is reported, not asserted, with where it comes from and where people stand on it.
        $statement = $graph->firstWhere('@type', 'rdf:Statement');
        $this->assertSame([LensDefinition::iri('rico:hasCreator'), 'https://openric.org/vocab/lens-assertion-kind/documented', 'https://openric.org/vocab/lens-review-status/accepted'],
            [$statement['rdf:predicate']['@id'], $statement['openricx:assertionKind']['@id'], $statement['openricx:reviewStatus']['@id']]);
        $this->assertStringContainsString('/relation/', $statement['prov:wasDerivedFrom']['@id']);
        $this->assertStringContainsString('openricx:LensResult', $this->get($url.'?format=ttl')->assertOk()->assertHeader('Content-Type', 'text/turtle; charset=utf-8')->getContent());
        $this->assertStringContainsString('LensResult', $this->get($url.'?format=rdf')->assertOk()->getContent());
        $this->get($url.'?format=csv')->assertNotFound();
        // A version 2 definition names the grammar the specification publishes.
        $scoped = $edition->readBy(null);
        $scoped->revision->definition = ['schemaVersion' => LensDefinition::VERSION_SCOPED] + $scoped->revision->definition;
        $this->assertSame('https://openric.org/schemas/lens-definition-2.schema.json', LensRdf::document($scoped, $edition, $url)['@graph'][0]['openricx:definitionGrammar']['@id']);

        // Under the same rights as the result: not to the public once it is private, and a withdrawn one is gone.
        $mine = $this->frozen();
        $this->get(self::SITE.'/discover/lenses/cited/'.$mine->id.'/export')->assertNotFound();
        $this->actingAs($this->editor)->get(route('lenses.cited.export', $mine))->assertOk();
        $this->get(route('lenses.export', app(Lenses::class)->run($this->lens(), $this->editor)))->assertOk()->assertJsonPath('@graph.2.@type', 'openricx:LensResult');
        $this->actingAs($this->reader)->get(route('lenses.cited.export', $mine))->assertNotFound();
        $this->actingAs($this->editor)->post(route('lenses.cited.withdraw', $edition), ['reason' => 'Wrong lens.']);
        auth()->logout();
        $this->get($url)->assertStatus(410);

        // It conforms to the pinned OpenRiC shapes, as every other export does (ShaclGateTest).
        $validator = (string) (getenv('PYSHACL') ?: 'pyshacl');
        if (! Process::run([$validator, '--version'])->successful()) {
            getenv('SHACL_REQUIRED') ? $this->fail("pySHACL ($validator) is not installed, and CI requires it") : $this->markTestSkipped("pySHACL ($validator) is not installed");
        }
        $data = tempnam(sys_get_temp_dir(), 'shacl').'.jsonld';
        file_put_contents($data, json_encode(LensRdf::document($edition->readBy(null), $edition, $url)));
        foreach (['openric', 'always-on', 'core-discovery', 'export-only'] as $shapes) {
            $result = Process::run([$validator, '--allow-warnings', '-s', base_path("tests/Fixtures/openric-0.64.0/shapes/$shapes.shacl.ttl"), '-df', 'json-ld', '-sf', 'turtle', $data]);
            $this->assertTrue($result->successful(), "the lens export conforms to $shapes.shacl.ttl:\n".mb_substr($result->output().$result->errorOutput(), 0, 3000));
        }
    }

    /** Roadmap 28i: a lens definition imported from JSON is checked like a new lens and carries no rights. */
    public function test_a_lens_definition_is_imported_from_json_and_carries_no_rights(): void
    {
        $lens = $this->lens('public');
        $json = $this->actingAs($this->editor)->get(route('lenses.definition', $lens))->assertOk()->getContent();
        $upload = fn (string $content) => $this->actingAs($this->reader)->post(route('lenses.import'), ['file' => UploadedFile::fake()->createWithContent('lens.json', $content), 'purpose' => 'research']);

        // From this catalogue: opened in the form, filled in, nothing saved yet.
        $count = Lens::count();
        $upload($json)->assertOk()->assertSee('The council and its records')->assertSee('Read from lens.json')->assertSee(route('lenses.store'), false)->assertDontSee('another catalogue');
        $this->assertSame($count, Lens::count());

        // From another catalogue: its starting points are left out and named, and its keeper, identifier and sharing never come.
        $foreign = json_decode($json, true);
        $foreign['catalogues'] = ['https://elsewhere.example.org'];
        $foreign['seeds'] = ['https://elsewhere.example.org/agent/0198f0c2-0000-7000-8000-000000000001', $this->council->iri];
        $upload(json_encode($foreign))->assertOk()->assertSee('It was made for another catalogue: https://elsewhere.example.org.')
            ->assertSee('1 of its 2 starting points and 0 of its places are not in this catalogue')->assertDontSee('elsewhere.example.org/agent/', false);

        // Not a lens, or not a valid one: refused with the reason.
        $this->from(route('lenses.index'));
        $upload('[1, 2]')->assertRedirect(route('lenses.index'))->assertSessionHasErrors(['file' => 'The file is not a lens definition in JSON.']);
        $upload(json_encode(['schemaVersion' => '1', 'title' => 'x', 'colour' => 'red']))->assertSessionHasErrors(['file' => 'A lens has no field colour.']);
        $this->get(route('lenses.index'))->assertSee('Import a lens definition');
    }
}
