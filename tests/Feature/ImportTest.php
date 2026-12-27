<?php

// RelaRiC - import of units of description from CSV and EAD: dry run, report, import, repeat (WS-015).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\AgentService;
use App\Description\DateService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Exchange\Import\FileCheck;
use App\Models\Agent;
use App\Models\Concept;
use App\Models\Import;
use App\Models\Institution;
use App\Models\Place;
use App\Models\RecordResource;
use App\Models\Relation;
use App\Models\Repository;
use App\Models\User;
use App\Relations\RelationService;
use App\Support\Vocab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private Repository $holder;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->editor = app(AccountService::class)->create($this->institution, 'Editor', 'editor@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->editor, 'editor');
        $this->holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
    }

    private function upload(string $content, string $format, array $fields = [], string $name = 'file'): Import
    {
        $location = $this->actingAs($this->editor)->post('/imports', [
            'file' => UploadedFile::fake()->createWithContent($name.($format === 'csv' ? '.csv' : '.xml'), $content),
            'format' => $format, 'repository' => $this->holder->id, 'language' => 'en', ...$fields,
        ])->assertRedirect()->assertSessionHasNoErrors()->headers->get('Location');

        return Import::findOrFail(basename($location));
    }

    private function commit(Import $import): Import
    {
        $this->actingAs($this->editor)->post("/imports/{$import->id}/commit")->assertRedirect(route('imports.show', $import));

        return $import->fresh();
    }

    private function csv(array $rows): string
    {
        $out = fopen('php://memory', 'r+');
        foreach ($rows as $row) {
            fputcsv($out, $row, escape: '');
        }
        rewind($out);

        return stream_get_contents($out);
    }

    private const HEADER = ['legacyId', 'parentId', 'identifier', 'title', 'levelOfDescription', 'scopeAndContent', 'extentAndMedium', 'repository',
        'subjectAccessPoints', 'placeAccessPoints', 'nameAccessPoints', 'eventTypes', 'eventDates', 'eventStartDates', 'eventEndDates', 'eventActors',
        'eventActorHistories', 'digitalObjectPath', 'culture', 'myOwnColumn'];

    private function atomFile(string $scope = 'Minutes and correspondence.'): string
    {
        return $this->csv([self::HEADER,
            ['1', '', 'RPC', 'Riverside Parish Council records', 'Fonds', $scope, '3 boxes', 'Riverside Archives', 'Local government|Elections', 'Riverside',
                'Engelbrecht, Johanna', 'Creation', '1902 to 1950', '1902-01-01', '1950-12-31', 'Riverside Parish Council', 'Established in 1902.', 'files/a.tif', 'en', 'x'],
            ['1', '', '', 'Rekords van die Riverside-gemeenteraad', '', 'Notules en korrespondensie.', '', '', '', '', '', '', '', '', '', '', '', '', 'af', ''],
            ['2', '1', '1', 'Minutes', 'Series', '', '', '', '', '', '', '', '', '', '', '', '', '', 'en', ''],
            ['3', '2', '3', 'Minutes, 1902', 'Bundle', '', '', '', '', '', '', '', '', '', '', '', '', '', 'en', ''],
            ['4', '3', '1', 'Inside the bundle', 'Item', '', '', '', '', '', '', '', '', '', '', '', '', '', 'en', ''],
        ]);
    }

    public function test_a_csv_dry_run_writes_nothing_and_reports_every_field_it_cannot_take(): void
    {
        $import = $this->upload($this->atomFile(), 'csv', ['agent_type' => 'corporate-body', 'create_terms' => '1', 'source' => 'AtoM Riverside']);
        $this->assertSame(0, RecordResource::count(), 'a dry run writes nothing');
        $this->assertSame(0, Agent::count());
        $this->assertNull($import->committed_at);
        $this->assertEquals(['created' => 4, 'updated' => 0, 'unchanged' => 0, 'rejected' => 0], $import->report['actions']);
        $issues = collect($import->report['issues']);
        foreach (['myOwnColumn', 'digitalObjectPath', 'publicationStatus'] as $field) {
            $this->assertTrue($issues->contains('field', $field), "$field is reported");
        }
        $units = collect($import->report['units']);
        // A level the Workspace does not have becomes one of the institution's, as the import may make terms.
        $this->assertTrue($issues->contains(fn ($i) => $i['field'] === 'level' && $i['value'] === 'Bundle' && $i['kind'] === 'created'));
        $this->assertSame('created', $units->firstWhere('key', '4')['action']);
        $this->actingAs($this->editor)->get("/imports/{$import->id}")->assertOk()->assertSee('Dry run: nothing has been written.')
            ->assertSee('would be created')->assertSee('Import now')->assertSee('not a column of AtoM');
    }

    public function test_before_its_file_is_read_an_import_says_it_waits_and_shows_no_placeholder(): void
    {
        Queue::fake();
        $import = $this->upload($this->atomFile(), 'csv');
        $this->actingAs($this->editor)->get("/imports/{$import->id}")->assertOk()->assertSee('Waiting for a worker.')
            ->assertDontSee(':created')->assertDontSee(':rejected')->assertDontSee('Dry run: nothing has been written.');
    }

    public function test_a_csv_is_imported_with_translations_events_creators_and_access_points_and_imports_again_without_duplicates(): void
    {
        $import = $this->commit($this->upload($this->atomFile(), 'csv', ['agent_type' => 'corporate-body', 'create_terms' => '1', 'source' => 'AtoM Riverside']));
        $this->assertNotNull($import->committed_at);
        $this->assertTrue($import->report['reconciliation']['holds']);
        $fonds = RecordResource::whereNull('parent_id')->sole();
        $this->assertSame(['RPC', 'Riverside Parish Council records', 'Rekords van die Riverside-gemeenteraad', 'Notules en korrespondensie.', '3 boxes'],
            [$fonds->identifier, $fonds->described('title', ['en']), $fonds->described('title', ['af']), $fonds->described('scope-and-content', ['af']), $fonds->described('extent', ['en'])]);
        $this->assertSame('1902/1950', $fonds->dates()->sole()->normalized_value);
        $this->assertSame('1902 to 1950', $fonds->dates()->sole()->expressed);
        $council = Agent::whereHas('names', fn ($q) => $q->where('value', 'Riverside Parish Council'))->sole();
        $this->assertSame('corporate-body', $council->typeNotation());
        $this->assertSame('Established in 1902.', $council->described('agent-history', ['en']));
        $relations = app(RelationService::class)->of($fonds);
        $this->assertSame(['creation', 'place', 'subject', 'subject', 'subject'], $relations->map(fn ($r) => $r->relationType->notation)->sort()->values()->all());
        $this->assertTrue($relations->every(fn (Relation $r) => $r->standing() === 'proposed'), 'an import proposes its relations');
        $this->assertSame(1, Place::count());
        $this->assertSame('Minutes', RecordResource::where('parent_id', $fonds->id)->sole()->described('title', ['en']));

        // The same source again: nothing new; a changed value updates its unit only.
        $again = $this->commit($this->upload($this->atomFile(), 'csv', ['agent_type' => 'corporate-body', 'create_terms' => '1', 'source' => 'AtoM Riverside']));
        $this->assertEquals(['created' => 0, 'updated' => 0, 'unchanged' => 4, 'rejected' => 0], $again->report['actions']);
        $changed = $this->commit($this->upload($this->atomFile('Minutes, correspondence and accounts.'), 'csv', ['source' => 'AtoM Riverside']));
        $this->assertEquals(['created' => 0, 'updated' => 1, 'unchanged' => 3, 'rejected' => 0], $changed->report['actions']);
        $this->assertSame([4, 2, 5], [RecordResource::count(), Agent::count(), Relation::count()], 'the council and the name access point, created as the import was asked to');
        $this->assertSame('Minutes, correspondence and accounts.', $fonds->fresh()->described('scope-and-content', ['en']));
        $this->assertSame('draft', $fonds->fresh()->descriptionValues->first(fn ($v) => $v->value === 'Minutes, correspondence and accounts.')->state->notation);
    }

    public function test_a_finding_aid_the_workspace_exported_reads_back_unchanged_and_matches_by_iri(): void
    {
        $records = app(RecordService::class);
        $fonds = $records->create($this->institution, self::LEVEL.'fonds', 'Council records', 'en', null, $this->holder, 'C');
        $series = $records->create($this->institution, self::LEVEL.'series', 'Minutes', 'en', $fonds, null, '1');
        $part = $records->create($this->institution, self::LEVEL.'part', 'A part', 'en', $series, null, '2');
        $records->describe($fonds, ['scope-and-content' => "One.\n\nTwo.", 'rules-or-conventions' => 'ISAD(G)', 'archivists-note' => 'Described by A.'], 'en');
        app(DateService::class)->add($fonds, ['property' => 'creation', 'normalized' => '1900/1950-06', 'expressed' => 'c. 1900-1950', 'language' => 'en']);
        // Found in the rehearsal: a date with no written form is exported with its EDTF as text, which is not a new written form.
        app(DateService::class)->add($series, ['property' => 'creation', 'normalized' => '1902/1950-06']);
        $agent = app(AgentService::class)->create($this->institution, 'person', 'Doe, Jane', 'en');
        app(RelationService::class)->create($fonds, 'creation', $agent, [], $this->editor);
        app(RelationService::class)->create($series, 'associated-record', $part, [], $this->editor);
        $audit = $this->auditedChanges();

        foreach (['ead', 'ead3'] as $format) {
            $xml = $this->actingAs($this->editor)->get("/records/{$fonds->id}/export/$format?drafts=1")->getContent();
            $import = $this->commit($this->upload($xml, 'ead', [], $format));
            $this->assertEquals(['created' => 0, 'updated' => 0, 'unchanged' => 3, 'rejected' => 0], $import->report['actions'], "$format reads back unchanged");
            $this->assertSame([], collect($import->report['issues'])->where('kind', '!=', 'note')->values()->all(), "$format: every field read");
        }
        $this->assertSame([3, 1, 2], [RecordResource::count(), Agent::count(), Relation::count()]);
        $this->assertSame($audit, $this->auditedChanges(), 'nothing was written');

        $xml = str_replace('<p>Two.</p>', '<p>Two, changed.</p>', $this->actingAs($this->editor)->get("/records/{$fonds->id}/export/ead?drafts=1")->getContent());
        $this->assertEquals(['created' => 0, 'updated' => 1, 'unchanged' => 2, 'rejected' => 0], $this->commit($this->upload($xml, 'ead'))->report['actions']);
        $this->assertSame("One.\n\nTwo, changed.", $fonds->fresh()->described('scope-and-content', ['en']));
    }

    public function test_rico_files_imported_one_after_another_meet_by_their_iris(): void
    {
        // A round trip of another system's (or this one's) RiC-O, as after a demonstration reset (#65): the agents in one
        // file, the fonds in a second, the series in a third. Each import gives what it makes IRIs of its own, so the
        // later files find the earlier entities by the IRIs they were imported under, whatever each file is called.
        $rico = "@prefix rico: <https://www.ica.org/standards/RiC/ontology#> .\n";
        $society = '<https://other.example.org/agents/society> a rico:CorporateBody ; rico:name "Riverside Choral Society" .';
        $agents = $rico.$society."\n".'<https://other.example.org/agents/priya> a rico:Person ; rico:name "Naidoo, Priya" .';
        $fonds = $rico.'<https://other.example.org/units/fonds> a rico:RecordSet ; rico:hasRecordSetType <'.self::LEVEL.'fonds> ; rico:title "Riverside Choral Society records" ;'
            .' rico:hasCreator <https://other.example.org/agents/society> .'."\n".str_replace(' .', ' ; rico:history "Founded in 1948." .', $society);
        $series = $rico.'<https://other.example.org/units/programmes> a rico:RecordSet ; rico:hasRecordSetType <'.self::LEVEL.'series> ; rico:title "Concert programmes" ;'
            .' rico:isOrWasIncludedIn <https://other.example.org/units/fonds> .';

        $this->commit($this->upload($agents, 'ric-o', [], 'agents'));
        $this->commit($this->upload($fonds, 'ric-o', [], 'fonds'));
        $this->commit($this->upload($series, 'ric-o', [], 'series'));

        $this->assertSame(2, Agent::count(), 'the society is not made again by the fonds file');
        $made = RecordResource::all()->keyBy(fn ($u) => $u->described('title', ['en']));
        $this->assertTrue(Relation::where(['source_id' => $made['Riverside Choral Society records']->id, 'target_id' => Agent::whereIn('id', DB::table('import_keys')
            ->where('key', 'https://other.example.org/agents/society')->select('subject_id'))->value('id')])->exists(), 'the fonds has its creator');
        $this->assertSame($made['Riverside Choral Society records']->id, $made['Concert programmes']->parent_id, 'the series is inside the fonds');

        $again = $this->commit($this->upload($fonds, 'ric-o', [], 'fonds-copy'));
        $this->assertSame(0, $again->report['actions']['created'], 'the same file under another name makes nothing again');
        $this->assertSame([2, 2], [RecordResource::count(), Agent::count()]);
    }

    public function test_a_finding_aid_larger_than_a_part_is_checked_and_imported_whole_with_every_unit_in_its_parent(): void
    {
        // 1 + 3 series + 3 x 40 files = 124 units: seven parts of 20, files whose series is in an earlier part, a new
        // subject used in every part. The dry run checks each part inside its real parents and writes nothing.
        $series = '';
        foreach (range(1, 3) as $s) {
            $files = '';
            foreach (range(1, 40) as $f) {
                $files .= "<c02 level=\"file\" id=\"f$s-$f\"><did><unittitle>File $s.$f</unittitle><unitid>$s.$f</unitid></did><controlaccess><subject>Parish business</subject></controlaccess></c02>";
            }
            $series .= "<c01 level=\"series\" id=\"s$s\"><did><unittitle>Series $s</unittitle><unitid>$s</unitid></did>$files</c01>";
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?><ead><eadheader><eadid>BIG</eadid></eadheader><archdesc level="fonds"><did><unittitle>Big fonds</unittitle><unitid>BIG</unitid></did><dsc>'.$series.'</dsc></archdesc></ead>';

        // Savepoint locks held by this connection, sampled as the import runs: at most one per unit, not one per write.
        // Counted from before the import, since the test's own transaction already holds one for each vocabulary
        // loaded in setUp (about 270), which grew with every vocabulary added.
        $most = 0;
        $sampling = false;
        $before = (int) DB::selectOne("SELECT count(*) AS n FROM pg_locks WHERE pid = pg_backend_pid() AND locktype = 'transactionid'")->n;
        DB::listen(function () use (&$most, &$sampling) {
            if (! $sampling) {
                $sampling = true;
                $most = max($most, (int) DB::selectOne("SELECT count(*) AS n FROM pg_locks WHERE pid = pg_backend_pid() AND locktype = 'transactionid'")->n);
                $sampling = false;
            }
        });
        $import = $this->upload($xml, 'ead', ['create_terms' => '1']);
        $this->assertEquals(['created' => 124, 'updated' => 0, 'unchanged' => 0, 'rejected' => 0], $import->report['actions']);
        $this->assertSame(0, RecordResource::count(), 'a dry run writes nothing');
        $this->assertLessThanOrEqual(124, $most - $before, 'at most a lock per unit, not per write (each unit once took about 75)');
        $this->assertCount(1, collect($import->report['issues'])->where('kind', 'created')->where('value', 'Parish business'), 'the new subject is reported once');

        $import = $this->commit($import);
        $this->assertEquals(['created' => 124, 'updated' => 0, 'unchanged' => 0, 'rejected' => 0], $import->report['actions']);
        $top = RecordResource::whereNull('parent_id')->sole();
        $this->assertSame(3, $top->children()->count());
        foreach ($top->children as $child) {
            $this->assertSame(40, $child->children()->count(), 'every file is in its series');
        }
        $this->assertSame(1, Concept::whereHas('labels', fn ($q) => $q->where('pref_label', 'Parish business'))->count(), 'one subject, used by all');
    }

    public function test_an_archives_nationales_finding_aid_keeps_its_reference_code_spaced_dates_and_occupations(): void
    {
        // As the Archives nationales write it: the code only as a typed unitid, an interval with spaces around the slash, trades indexed as occupations, which become subjects.
        $xml = '<?xml version="1.0" encoding="UTF-8"?><ead><eadheader><eadid>FRAN_IR_X</eadid></eadheader><archdesc level="fonds"><did><unittitle>Minutes de l\'étude XII</unittitle>'
            .'<unitid type="cote-de-consultation">MC/ET/XII</unitid><unitdate normal="1570-01-01 / 1947-12-31">1570-1947</unitdate></did>'
            .'<controlaccess><occupation authfilenumber="d699msjnau1" source="FRAN_RI_010">serrurier</occupation></controlaccess></archdesc></ead>';
        $import = $this->commit($this->upload($xml, 'ead', ['create_terms' => '1']));
        $this->assertEquals(['created' => 1, 'updated' => 0, 'unchanged' => 0, 'rejected' => 0], $import->report['actions']);
        $unit = RecordResource::sole();
        $this->assertSame('MC/ET/XII', $unit->identifier);
        $this->assertSame(0, $unit->identifiers()->whereHas('identifierType', fn ($q) => $q->where('notation', 'other'))->count(), 'not kept twice');
        $this->assertSame('1570/1947', $unit->dates()->sole()->normalized_value, 'whole years, as the interval runs from 1 January to 31 December');
        $concept = Concept::whereHas('labels', fn ($q) => $q->where('pref_label', 'serrurier'))->sole();
        $this->assertSame('subject', $concept->vocabulary->kind->notation, 'occupation types are for people');
        $this->assertTrue(Relation::where(['source_id' => $unit->id, 'target_id' => $concept->id])->exists(), 'the unit is about the trade');
    }

    public function test_a_foreign_ead_2002_finding_aid_without_a_namespace(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <ead><eadheader><eadid>US-XX-1</eadid></eadheader>
            <archdesc level="collection"><did><unittitle>Smith family papers</unittitle><unitid>SFP</unitid>
              <unitdate normal="19020101/19501231" type="inclusive">1902-1950</unitdate><physdesc><extent>2 linear feet</extent></physdesc>
              <origination><famname>Smith family</famname></origination><dao href="x.jpg"/></did>
              <scopecontent><head>Scope</head><p>Letters.</p><p>Diaries.</p></scopecontent>
              <controlaccess><persname>Smith, John</persname><genreform>Diaries</genreform><geogname>Riverside</geogname></controlaccess>
              <dsc><c01 level="series" id="s1"><did><unittitle>Letters</unittitle></did>
                <c02 level="file"><did><unittitle>Letters, 1902</unittitle><container type="box">1</container></did></c02></c01></dsc>
            </archdesc></ead>
            XML;
        $import = $this->upload($xml, 'ead', ['create_terms' => '1']);
        $this->assertEquals(['created' => 3, 'updated' => 0, 'unchanged' => 0, 'rejected' => 0], $import->report['actions']);
        $issues = collect($import->report['issues']);
        $this->assertTrue($issues->contains(fn ($i) => $i['field'] === 'dao' && $i['kind'] === 'left-out'), 'dao is listed');
        $this->assertTrue($issues->contains(fn ($i) => $i['field'] === 'physicalObjectName' && $i['value'] === '1' && $i['kind'] === 'created'), 'the box becomes a container');
        $this->assertTrue($issues->contains(fn ($i) => $i['field'] === 'genre' && $i['value'] === 'Diaries' && $i['problem'] === 'a new documentary form type'));
        $this->commit($import);
        $top = RecordResource::whereNull('parent_id')->sole();
        $this->assertSame(['collection', 'SFP', '1902/1950', "Letters.\n\nDiaries.", '2 linear feet'],
            [$top->level->notation, $top->identifier, $top->dates()->sole()->normalized_value, $top->described('scope-and-content', ['en']), $top->described('extent', ['en'])]);
        $this->assertSame(['family', 'person'], Agent::all()->map->typeNotation()->sort()->values()->all(), 'EAD says which kind of agent a name is');
        $this->assertSame('Letters, 1902', RecordResource::where('parent_id', RecordResource::where('parent_id', $top->id)->sole()->id)->sole()->described('title', ['en']));
    }

    public function test_the_file_is_checked_against_its_own_standard_and_still_imports(): void
    {
        $ead = fn (string $root, string $extra) => '<?xml version="1.0" encoding="UTF-8"?>'."\n".$root.'<eadheader><eadid>X</eadid><filedesc><titlestmt><titleproper>T</titleproper></titlestmt></filedesc></eadheader>'
            ."\n".'<archdesc level="fonds"><did><unittitle>U</unittitle></did>'.$extra.'</archdesc></ead>';
        $dtd = '<!DOCTYPE ead PUBLIC "+//ISBN 1-931666-00-8//DTD ead.dtd (Encoded Archival Description (EAD) Version 2002)//EN" "http://lcweb2.loc.gov/xmlcommon/dtds/ead2002/ead.dtd">'."\n<ead>";

        // AtoM's form, without a namespace, and the schema's form.
        $import = $this->upload($ead($dtd, ''), 'ead');
        $this->assertSame([['EAD 2002 (DTD)'], 0], [$import->report['check']['standards'], $import->report['check']['total']]);
        $this->get("/imports/{$import->id}")->assertOk()->assertSee('The file is valid: no problems were found.');
        $import = $this->upload($ead($dtd, '<nonsense/>'), 'ead');
        $this->assertStringContainsString('nonsense', $import->report['check']['problems'][0]['message']);
        $this->assertSame(['line 4'], $import->report['check']['problems'][0]['places'], 'the lines are those of the file');
        $this->get("/imports/{$import->id}")->assertOk()->assertSee('Problems found: 2.')->assertSee('Import now');
        $import = $this->upload($ead('<ead xmlns="urn:isbn:1-931666-22-9">', '<nonsense/>'), 'ead');
        $this->assertSame([['EAD 2002'], 1], [$import->report['check']['standards'], $import->report['check']['total']]);
        $this->assertStringNotContainsString('urn:isbn', $import->report['check']['problems'][0]['message']);

        // A file on the server named by the upload is never read.
        $secret = tempnam(sys_get_temp_dir(), 'check');
        file_put_contents($secret, 'not-for-anyone');
        $import = $this->upload($ead('<!DOCTYPE ead [<!ENTITY y SYSTEM "file://'.$secret.'">]><ead>', '<odd><p>&y;</p></odd>'), 'ead');
        unlink($secret);
        $this->assertStringNotContainsString('not-for-anyone', json_encode($import->report));

        // Nor when comments hide its document type and its root: the file it names as its DTD is not opened.
        $dtd = tempnam(sys_get_temp_dir(), 'check');
        file_put_contents($dtd, '<!ELEMENT ead (only-the-named-file-says-this)>');
        foreach (['<!-- <!DOCTYPE a> <ead > -->', '<!-- <!DOCTYPE a> -->'] as $decoy) {
            foreach (['SYSTEM "file://'.$dtd.'"', '[<!ENTITY % p SYSTEM "file://'.$dtd.'"> %p;]'] as $named) {
                $check = app(FileCheck::class)->check('ead', "<?xml version=\"1.0\"?>\n$decoy\n<!DOCTYPE ead $named>\n<ead><eadheader/></ead>");
                $this->assertStringNotContainsString('only-the-named-file-says-this', json_encode($check));
            }
        }
        unlink($dtd);

        $import = $this->upload("legacyId,parentId,title,title\n1,,A,B\n2,9,C\n1,,D,E,F\n", 'csv');
        $this->assertSame(6, $import->report['check']['total']);
        $this->assertTrue(collect($import->report['check']['problems'])->contains(fn ($p) => $p['places'] === ['row 3 (9)']), 'the parent that is not in the file');

        // RiC-O is checked in the browser, from the file as the import reads it.
        $import = $this->upload('<urn:x> a <https://www.ica.org/standards/RiC/ontology#Record> .', 'ric-o');
        $this->assertNull($import->report['check']);
        $this->get("/imports/{$import->id}")->assertOk()->assertSee('openric-validator');
        $this->assertSame($import->content, $this->get("/imports/{$import->id}/file")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->getContent());
        foreach (['validate-worker.js', 'openric.shacl.ttl', 'ric-o-1.1-terms.json'] as $file) {
            $this->assertFileExists(public_path('vendor/openric-validator/0.64.0/'.$file));
        }
    }

    public function test_who_may_import_and_bad_files(): void
    {
        $reader = app(AccountService::class)->create($this->institution, 'Reader', 'reader@example.org', 'correct horse battery staple');
        $this->actingAs($reader)->get('/imports/new')->assertForbidden();
        $this->actingAs($this->editor)->get('/imports/new')->assertOk()->assertSee('Upload and make a dry run')
            ->assertSee('<option value="en" selected>English (en)</option>', false)->assertSee('<option value="bg" >Bulgarian (bg)</option>', false)->assertSee('.ttl');

        $this->actingAs($this->editor)->post('/imports', ['file' => UploadedFile::fake()->createWithContent('a.csv', "title\n\xE9t\xE9"), 'format' => 'csv',
            'repository' => $this->holder->id, 'language' => 'en'])->assertSessionHasErrors('file');
        $import = $this->upload('<html>not a finding aid</html>', 'ead');
        $this->assertSame('rejected', $import->report['issues'][0]['kind']);
        $this->assertTrue(json_decode((string) DB::table('audit_log')->where('action_id', Concept::where('iri', Vocab::action('refuse'))->value('id'))->where('subject_id', $import->id)->sole()->after, true)['import_report']['whole_file_refused']);
        $this->actingAs($this->editor)->get("/imports/{$import->id}")->assertOk()->assertDontSee('Import now');

        $other = Institution::create(['name' => 'Elsewhere', 'base_iri' => 'https://elsewhere.example.org']);
        app(RoleService::class)->seedDefaults($other);
        $stranger = app(AccountService::class)->create($other, 'Stranger', 'stranger@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($stranger, 'editor');
        $this->actingAs($stranger)->get("/imports/{$import->id}")->assertNotFound();
        $this->actingAs($stranger)->get("/imports/{$import->id}/file")->assertNotFound();
        $this->actingAs($stranger)->post("/imports/{$import->id}/commit")->assertNotFound();
    }
}
