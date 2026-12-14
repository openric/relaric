<?php

// OpenRiC Workspace - finding aids kept as evidence, and a lens result as an inventory (roadmap phase 28f, ADR 0028; OpenRiC CDKR-T11, acceptance tests A06 and A12). Everything here is made up.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\PublicationService;
use App\Description\RepositoryService;
use App\Discovery\Lens\LensDefinition;
use App\Discovery\Lens\Lenses;
use App\Ingest\ImportUndo;
use App\Models\Agent;
use App\Models\Import;
use App\Models\Instantiation;
use App\Models\Institution;
use App\Models\InventoryEdition;
use App\Models\InventoryReading;
use App\Models\RecordResource;
use App\Models\Relation;
use App\Models\Repository;
use App\Models\User;
use App\Relations\RelationService;
use App\Rights\Embargoes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SourceInventoryTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://archives.example.org';

    private Institution $institution;

    private Repository $holder;

    private User $editor;

    private string $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = sys_get_temp_dir().'/workspace-objects-'.bin2hex(random_bytes(6));
        config(['workspace.object_store' => $this->store]);
        $this->loadBundledVocabularies();
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => self::SITE]);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->editor = app(AccountService::class)->create($this->institution, 'Editor', 'editor@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->editor, 'editor');
        $this->holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->store);
        parent::tearDown();
    }

    private function ead(string $id = 'RA-INV-1', string $scope = 'Minutes of the council.', string $creator = 'Town Council', string $date = '1902/1950', string $level = 'series'): string
    {
        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <ead><eadheader><eadid>$id</eadid><filedesc><titlestmt><titleproper>Inventory $id</titleproper><author>A. Steyn</author></titlestmt><publicationstmt><publisher>Riverside Archives</publisher><date>1961</date></publicationstmt></filedesc></eadheader>
            <archdesc level="fonds"><did><unittitle>Riverside council records</unittitle><unitid>RC</unitid><origination><corpname>$creator</corpname></origination></did>
            <dsc><c01 level="$level"><did><unittitle>Minutes</unittitle><unitid>1</unitid><unitdate normal="$date">$date</unitdate></did><scopecontent><p>$scope</p></scopecontent></c01></dsc></archdesc></ead>
            XML;
    }

    private function upload(string $xml, array $fields = []): Import
    {
        $location = $this->actingAs($this->editor)->post('/imports', ['file' => UploadedFile::fake()->createWithContent('inventory.xml', $xml), 'format' => 'ead', 'repository' => $this->holder->id,
            'language' => 'en', 'source' => 'Riverside', 'create_terms' => '1', 'match_identifier' => '1', 'keep_inventory' => '1', ...$fields])->assertRedirect()->assertSessionHasNoErrors()->headers->get('Location');

        return Import::findOrFail(basename($location));
    }

    private function import(string $xml, array $fields = []): Import
    {
        $import = $this->upload($xml, $fields);
        $this->post("/imports/{$import->id}/commit")->assertRedirect();

        return $import->fresh();
    }

    private function unit(string $title): RecordResource
    {
        return RecordResource::whereNull('deleted_at')->get()->first(fn ($r) => $r->described('title', ['en']) === $title) ?? $this->fail("no unit $title");
    }

    private function scope(RecordResource $unit): ?string
    {
        return $unit->fresh()->described('scope-and-content', ['en']);
    }

    public function test_the_finding_aid_is_kept_as_a_record_that_describes_what_was_read_from_it(): void
    {
        $dry = $this->upload($this->ead());
        $this->assertSame([0, 0], [RecordResource::count(), InventoryEdition::count()], 'a dry run keeps nothing');
        $this->assertTrue(collect($dry->report['issues'])->contains('field', 'finding aid'));
        $import = $this->import($this->ead());
        $this->assertEquals(['created' => 2, 'updated' => 0, 'unchanged' => 0, 'rejected' => 0], $import->report['actions'], 'the finding aid is not one of its own units');
        $this->assertTrue($import->report['reconciliation']['holds']);
        $inventory = $this->unit('Inventory RA-INV-1');
        $this->assertSame('RA-INV-1', $inventory->identifier);
        $this->assertSame('A. Steyn. Riverside Archives, 1961', $inventory->described('note', ['en']));
        $edition = InventoryEdition::firstOrFail();
        $this->assertSame([hash('sha256', $this->ead()), $inventory->id], [$edition->sha256, $edition->record_resource_id]);
        $this->assertSame($edition->sha256, $edition->instantiation->files()->whereHas('use', fn ($q) => $q->where('notation', 'master'))->value('sha256'), 'its file is kept as it came');

        $of = fn (string $type) => Relation::whereHas('relationType', fn ($q) => $q->where('notation', $type))->get();
        $this->assertSame([$inventory->id, $this->unit('Riverside council records')->id], [$of('description')->sole()->source_id, $of('description')->sole()->target_id]);
        $this->assertSame($inventory->id, $of('documentary-form')->sole()->source_id, 'a finding aid, by a term of the vocabulary');
        $this->assertSame([$inventory->id], $of('creation')->sole()->evidence->pluck('record_resource_id')->all());
        $this->get(route('records.show', $this->unit('Minutes')))->assertOk()->assertSee('In the finding aids')->assertSee('Inventory RA-INV-1')->assertDontSee('something else than');
        $this->get(route('records.show', $inventory))->assertOk()->assertSee('Describes or described');
        // Published, the finding aid describes the unit and is the evidence of its creator; a draft is not named to the public.
        $publish = fn (...$entities) => array_map(fn ($e) => app(PublicationService::class)->apply($e, 'publish', null, false, $this->editor), $entities);
        $publish($this->holder, $unit = $this->unit('Riverside council records'), Agent::sole());
        // Each relation an import makes is proposed until a person accepts it, and not public before.
        Relation::all()->each(fn ($r) => app(RelationService::class)->review($r->assertions()->sole(), true, $this->editor));
        $read = fn (RecordResource $r) => str_replace('\\/', '/', $this->getJson(self::SITE.'/api/ric/v1/records/'.$r->id)->assertOk()->getContent());
        $this->assertStringNotContainsString($inventory->iri, $read($unit));
        $publish($inventory);
        $this->assertStringContainsString('rico:describesOrDescribed', $read($inventory));
        $this->assertStringContainsString($inventory->iri, $read($unit));
    }

    public function test_a12_the_same_finding_aid_again_makes_nothing_twice_and_a_newer_edition_corrects_it(): void
    {
        $this->import($this->ead());
        $count = fn () => [RecordResource::count(), Instantiation::count(), InventoryEdition::count(), InventoryReading::count(), Relation::count()];
        $before = $count();
        $again = $this->import($this->ead());
        $this->assertEquals(['created' => 0, 'updated' => 0, 'unchanged' => 2, 'rejected' => 0], $again->report['actions']);
        $this->assertSame($before, $count());

        $this->import($this->ead(scope: 'Minutes of the council and its committees.'));
        $this->assertSame(2, InventoryEdition::count(), 'another edition of the same finding aid');
        $this->assertSame(1, InventoryEdition::distinct()->count('record_resource_id'));
        $this->assertSame('Minutes of the council and its committees.', $this->scope($this->unit('Minutes')), 'it corrects what it said itself');
        $this->assertTrue(InventoryReading::where('value', 'Minutes of the council.')->exists(), 'what the first edition said is kept');
        $this->get(route('records.show', $this->unit('Minutes')))->assertOk()->assertDontSee('something else than');
    }

    public function test_a06_two_finding_aids_that_disagree_are_both_kept(): void
    {
        $this->import($this->ead());
        $minutes = $this->unit('Minutes');
        $second = $this->import($this->ead('RA-INV-2', 'Only the minutes of 1902.', 'Town Council', '1902/1910', 'file'));
        $this->assertSame(['Minutes of the council.', 'series', 1], [$this->scope($minutes), $minutes->fresh()->level->notation, $minutes->fresh()->dates->count()], 'the description is as it was');
        $this->assertTrue(collect($second->report['issues'])->contains(fn ($i) => $i['field'] === 'scope-and-content' && str_contains($i['problem'], 'kept beside')));
        // The creator they agree on is one relation, with both as its evidence.
        $creation = Relation::whereHas('relationType', fn ($q) => $q->where('notation', 'creation'))->sole();
        $this->assertEqualsCanonicalizing([$this->unit('Inventory RA-INV-1')->id, $this->unit('Inventory RA-INV-2')->id], $creation->evidence->pluck('record_resource_id')->all());

        $this->get(route('records.show', $minutes))->assertOk()->assertSee('something else than')->assertSee('Only the minutes of 1902.')->assertSee('1902/1910');
        $reading = InventoryReading::where('value', 'Only the minutes of 1902.')->sole();
        $this->post(route('records.take-reading', [$this->unit('Riverside council records'), $reading]))->assertNotFound();
        $this->post(route('records.take-reading', [$minutes, $reading]))->assertRedirect(route('records.show', $minutes));
        $this->assertSame('Only the minutes of 1902.', $this->scope($minutes));
        $this->get(route('records.show', $minutes))->assertOk()->assertSee('Minutes of the council.');
        // What a person wrote is not replaced either.
        $this->post(route('records.update', $minutes), ['language' => 'en', 'level' => $minutes->level->iri, 'identifier' => '1', 'values' => ['title' => 'Minutes', 'scope-and-content' => 'Checked on the shelf.']])->assertSessionHasNoErrors();
        $this->import($this->ead(scope: 'A third wording.'));
        $this->assertSame('Checked on the shelf.', $this->scope($minutes));
    }

    public function test_a_reader_who_may_not_read_the_finding_aid_is_not_told_what_it_says(): void
    {
        $this->import($this->ead());
        $this->import($this->ead('RA-INV-2', 'Only the minutes of 1902.'));
        $minutes = $this->unit('Minutes');
        $hidden = $this->unit('Inventory RA-INV-2');
        app(Embargoes::class)->impose($hidden, ['type' => 'full', 'reason' => 'privacy', 'starts_on' => now()->subDay()->toDateString()], false, $this->editor);
        $reader = app(AccountService::class)->create($this->institution, 'Reader', 'reader@example.org', 'correct horse battery staple');
        foreach ([$minutes, $this->unit('Riverside council records')] as $unit) {
            app(PublicationService::class)->apply($unit, 'publish', null, false, $this->editor);
        }
        $this->actingAs($reader)->get(route('records.show', $minutes))->assertOk()->assertDontSee('Only the minutes of 1902.')->assertDontSee('Inventory RA-INV-2');
        $this->post(route('records.take-reading', [$minutes, InventoryReading::where('value', 'Only the minutes of 1902.')->sole()]))->assertForbidden();
    }

    public function test_an_import_undone_takes_its_finding_aid_with_it_and_one_without_the_choice_is_as_before(): void
    {
        $first = $this->import($this->ead());
        app(ImportUndo::class)->run($first, $this->editor);
        $this->assertSame([0, 0, 0], [RecordResource::whereNull('deleted_at')->count(), InventoryEdition::count(), InventoryReading::count()]);
        $plain = $this->import($this->ead(), ['keep_inventory' => '0']);
        $this->assertSame(2, $plain->report['actions']['created']);
        $this->assertSame(0, InventoryEdition::count());
        $this->import($this->ead('RA-INV-2', 'Other words.'), ['keep_inventory' => '0']);
        $this->assertSame('Other words.', $this->scope($this->unit('Minutes')));
    }

    public function test_a_lens_result_is_read_and_printed_as_an_inventory(): void
    {
        $this->import($this->ead());
        $fonds = $this->unit('Riverside council records');
        $lens = app(Lenses::class)->save($this->editor, ['schemaVersion' => '1', 'title' => 'What the council kept', 'purpose' => '', 'seeds' => [$fonds->iri],
            'predicates' => [LensDefinition::iri('rico:isOrWasIncludedIn'), LensDefinition::iri('rico:hasCreator')], 'direction' => 'both', 'depth' => 1, 'assertionKinds' => ['documented'],
            'reviewStatuses' => ['accepted', 'unreviewed']], 'research');
        $run = app(Lenses::class)->run($lens, $this->editor);
        $page = $this->get(route('lenses.result', [$run, 'as' => 'inventory']))->assertOk()->assertSee('It is not how the archive is arranged')->assertSee('Minutes')->assertSee('RA RC/1')
            ->assertSee($run->result->sha256)->assertSee('not a unit of description');
        $this->assertMatchesRegularExpression('~Minutes</a></th>.*Riverside council records</td></tr>~s', $page->getContent());
        $this->assertSame(1, $lens->executions()->count(), 'showing it another way runs nothing');
        $this->assertSame(0, RecordResource::whereHas('level', fn ($q) => $q->where('notation', 'item'))->count() - 1, 'and registers no record');
    }
}
