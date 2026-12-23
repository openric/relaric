<?php

// RelaRiC - Dublin Core imported through the OpenRiC dcterms to RiC-O crosswalk (openric/relaric#29): oai_dc, qualified
// DC XML and a CSV of Dublin Core columns; each element read by its crosswalk statement or kept in the general note,
// and the report saying which; the file checked against its schema; and RelaRiC's own oai_dc read back.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\AgentService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Exchange\Import\DublinCoreReader;
use App\Models\Import;
use App\Models\Institution;
use App\Models\Name;
use App\Models\RecordResource;
use App\Models\Relation;
use App\Models\Repository;
use App\Models\User;
use App\Relations\RelationService;
use App\Support\Vocab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class DublinCoreImportTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://archives.example.org';

    private const OAI_DC = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><ListRecords><record><metadata>
        <oai_dc:dc xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/" xmlns:dc="http://purl.org/dc/elements/1.1/">
        <dc:title xml:lang="en">Minutes of the town council</dc:title><dc:creator>Riverside Town Council</dc:creator><dc:subject>Water supply</dc:subject>
        <dc:description>Minutes, 1902-1950.</dc:description><dc:date>1902/1950</dc:date><dc:identifier>RTC-1</dc:identifier><dc:identifier>https://elsewhere.example.org/x/1</dc:identifier>
        <dc:publisher>Riverside Archives</dc:publisher><dc:coverage>Riverside</dc:coverage><dc:rights>Open to all.</dc:rights><dc:type>Text</dc:type>
        </oai_dc:dc></metadata></record></ListRecords></OAI-PMH>
        XML;

    private Institution $institution;

    private Repository $holder;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => self::SITE]);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->editor = app(AccountService::class)->create($this->institution, 'Editor', 'editor@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->editor, 'editor');
        $this->holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
    }

    private function import(string $name, string $content, bool $commit = true): Import
    {
        $location = $this->actingAs($this->editor)->post('/imports', ['file' => UploadedFile::fake()->createWithContent($name, $content), 'format' => 'dublin-core', 'repository' => $this->holder->id,
            'language' => 'en', 'source' => 'Test', 'create_terms' => '1', 'default_level' => 'file', 'agent_type' => 'corporate-body'])->assertRedirect()->assertSessionHasNoErrors()->headers->get('Location');
        $import = Import::findOrFail(basename($location));
        if ($commit) {
            $this->post("/imports/{$import->id}/commit")->assertRedirect();
        }

        return $import->fresh();
    }

    private function unit(string $title): RecordResource
    {
        return RecordResource::where('institution_id', $this->institution->id)->whereIn('id', Name::where('subject_table', 'record_resources')->where('value', $title)->select('subject_id'))->firstOrFail();
    }

    public function test_the_pinned_crosswalk_is_the_one_the_specification_published(): void
    {
        $crosswalk = DublinCoreReader::crosswalk();
        $this->assertSame(43, count($crosswalk));
        $this->assertSame(49, array_sum(array_map('count', $crosswalk)));
        $this->assertSame([['match' => 'close', 'target' => 'rico:title']], $crosswalk['title']);
    }

    public function test_oai_dc_is_read_through_the_crosswalk_and_the_report_says_how(): void
    {
        $import = $this->import('records.xml', self::OAI_DC);
        $this->assertSame(['Dublin Core (oai_dc, OAI-PMH 2.0)'], $import->report['check']['standards']);
        $this->assertSame(0, $import->report['check']['total']);
        $unit = $this->unit('Minutes of the town council');
        $this->assertSame('file', $unit->level->notation);
        // A close match as it stands; a related one only where RelaRiC holds its target, and said to differ.
        $this->get(route('imports.show', $import))->assertOk()->assertSee('dcterms:creator skos:closeMatch rico:hasCreator')
            ->assertSee('dcterms:coverage skos:relatedMatch rico:hasOrHadSubject. It is a related match, not a close one')
            ->assertSee('RelaRiC holds none of what the crosswalk maps this term to (rico:hasPublisher)');
        $creator = Relation::where('source_id', $unit->id)->where('target_table', 'agents')->get()->map(fn ($r) => Name::where('subject_id', $r->target_id)->value('value'))->all();
        $this->assertContains('Riverside Town Council', $creator);
        $page = $this->get(route('records.show', $unit))->assertOk();
        // What RelaRiC holds no place for is kept, with its term, in the general note.
        $page->assertSee('dcterms:publisher: Riverside Archives')->assertSee('dcterms:type: Text')->assertSee('Minutes, 1902-1950.')->assertSee('Open to all.')->assertSee('RTC-1')->assertSee('Water supply');
    }

    public function test_qualified_dc_and_a_csv_of_dublin_core_columns(): void
    {
        $xml = '<records xmlns:dcterms="http://purl.org/dc/terms/"><record><dcterms:title>Letters</dcterms:title><dcterms:created>1931-05</dcterms:created>'
            .'<dcterms:spatial>Kingsford</dcterms:spatial><dcterms:extent>2 boxes</dcterms:extent><dcterms:provenance>Given by the family.</dcterms:provenance><dcterms:colour>red</dcterms:colour></record></records>';
        $import = $this->import('letters.xml', $xml);
        $this->assertSame('Dublin Core (DCMI qualified DC)', $import->report['check']['standards'][0]);
        $this->assertSame(1, $import->report['check']['total'], 'the made-up element breaks the schema');
        $this->get(route('records.show', $this->unit('Letters')))->assertOk()->assertSee('2 boxes')->assertSee('Given by the family.')->assertSee('Kingsford')->assertSee('dcterms:colour: red');

        $csv = "dc:title,dcterms:created,dc.subject,colour\nPhotographs,1950,Bridges|Roads,red\n";
        $import = $this->import('photographs.csv', $csv);
        $this->get(route('imports.show', $import))->assertSee('This column is not a Dublin Core term, so it was not read.');
        $this->get(route('records.show', $this->unit('Photographs')))->assertOk()->assertSee('Bridges')->assertSee('Roads');

        // Not Dublin Core at all: refused with the reason, and nothing written.
        $this->import('other.xml', '<nothing><here/></nothing>');
        $this->assertSame(2, RecordResource::where('institution_id', $this->institution->id)->count());
    }

    public function test_a_zip_of_dublin_core_files(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'dc');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        foreach (['Diaries', 'Ledgers'] as $title) {
            $zip->addFromString(strtolower($title).'.xml', '<oai_dc:dc xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/" xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>'.$title.'</dc:title><dc:identifier>'.$title.'-1</dc:identifier></oai_dc:dc>');
        }
        $zip->addFromString('readme.txt', 'not read');
        $zip->close();
        $import = $this->import('records.zip', (string) file_get_contents($path));
        unlink($path);
        $this->assertSame(0, $import->report['check']['total']);
        $this->get(route('records.show', $this->unit('Diaries')))->assertOk()->assertSee('Diaries-1');
        $this->get(route('records.show', $this->unit('Ledgers')))->assertOk()->assertSee('Ledgers-1');
        $this->get(route('imports.show', $import))->assertSee('diaries.xml, record 1');
    }

    public function test_relarics_own_oai_dc_is_read_back(): void
    {
        $records = app(RecordService::class);
        $unit = $records->create($this->institution, Vocab::BASE.'level-of-description/series', 'Council minutes', 'en', null, $this->holder, 'CM');
        $records->describe($unit, ['scope-and-content' => 'Minutes of meetings.'], 'en');
        $council = app(AgentService::class)->create($this->institution, 'corporate-body', 'Town Council', 'en');
        app(RelationService::class)->create($unit, 'creation', $council, [], $this->editor);
        foreach ([$this->holder, $unit, $council] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
        auth()->logout();
        $oai = $this->get(self::SITE.'/api/ric/v1/oai?verb=ListRecords&metadataPrefix=oai_dc')->assertOk()->getContent();

        $import = $this->import('own.xml', $oai);
        $this->assertSame(0, $import->report['check']['total'], 'RelaRiC writes valid oai_dc');
        $copies = RecordResource::where('institution_id', $this->institution->id)->whereIn('id', Name::where('subject_table', 'record_resources')->where('value', 'Council minutes')->select('subject_id'))->get();
        $this->assertCount(2, $copies);
        // dc:description is the crosswalk's general description, so scope and content comes back as the general note.
        $this->get(route('records.show', $copies->firstWhere('id', '!=', $unit->id)))->assertOk()->assertSee('Minutes of meetings.')->assertSee('Town Council');
    }
}
