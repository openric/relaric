<?php

// RelaRiC - the ISAD(G) fields of an Archivematica AIP METS filled in on the unit its DIP was kept with
// (openric/relaric#81): an empty field filled, a differing one kept by default, a level replaced, unknown subjects and
// places kept for review and never made; after a metadata reingest, the newest dmdSec read, a changed value updated and
// an emptied one cleared under the rules given for one run; nothing done with the sync switched off; and a term set aside.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Exchange\ExportView;
use App\Models\ArchivematicaPendingTerm;
use App\Models\ArchivematicaSettings;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use App\Preservation\Archivematica\DipIngest;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Imagick;
use ImagickPixel;
use Tests\TestCase;
use ZipArchive;

class ArchivematicaIsadSyncTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private const AIP = '7c1e9b02-6f3a-4c2d-9e51-0a8b3d4f5e62';

    private string $dir;

    private Institution $institution;

    private User $admin;

    private RecordResource $letter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/workspace-isad-'.bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);
        config(['workspace.object_store' => $this->dir.'/objects', 'workspace.modules' => 'archivematica']);
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Admin', 'admin@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $this->letter = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'Letter of 3 May 1902', 'en', null, $holder, 'L1');
        app(RecordService::class)->describe($this->letter, ['archival-history' => 'Kept by the town clerk.'], 'en');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
        parent::tearDown();
    }

    /** A CUSTOM dmdSec with isad_ elements, as Archivematica writes the isad.* columns of metadata.csv. */
    private function custom(string $id, array $columns, string $status = '', string $created = '2026-12-01T10:00:00'): string
    {
        $elements = '';
        foreach ($columns as $name => $values) {
            foreach ((array) $values as $value) {
                $elements .= "<$name>".htmlspecialchars($value)."</$name>";
            }
        }
        $status = $status !== '' ? " STATUS=\"$status\"" : '';
        // A metadata reingest nests xmlData in xmlData.
        $data = $status === ' STATUS="update"' ? "<xmlData><xmlData>$elements</xmlData></xmlData>" : "<xmlData>$elements</xmlData>";

        return "<dmdSec ID=\"$id\" CREATED=\"$created\"$status><mdWrap MDTYPE=\"OTHER\" OTHERMDTYPE=\"CUSTOM\">$data</mdWrap></dmdSec>";
    }

    private function mets(array $sections, string $ids): string
    {
        $aip = self::AIP;

        return '<?xml version="1.0" encoding="UTF-8"?><mets xmlns="http://www.loc.gov/METS/" xmlns:xlink="http://www.w3.org/1999/xlink" OBJID="'.$aip.'">'
            .'<dmdSec ID="dmdSec_1"><mdWrap MDTYPE="DC"><xmlData><dublincore xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Letter</dc:title></dublincore></xmlData></mdWrap></dmdSec>'
            .implode('', $sections)
            .'<fileSec><fileGrp USE="original"><file ID="file-1" MIMETYPE="image/png"><FLocat LOCTYPE="OTHER" OTHERLOCTYPE="SYSTEM" xlink:href="objects/letter.png"/></file></fileGrp></fileSec>'
            .'<structMap TYPE="physical"><div TYPE="Directory" LABEL="letter-'.$aip.'"><div TYPE="Directory" LABEL="objects" DMDID="dmdSec_1 '.$ids.'">'
            .'<div TYPE="Item" LABEL="letter.png"><fptr FILEID="file-1"/></div></div></div></structMap></mets>';
    }

    private function dip(string $mets): string
    {
        $image = new Imagick;
        $image->newImage(40, 30, new ImagickPixel('#406080'));
        $image->setImageFormat('png');
        $zip = new ZipArchive;
        $path = $this->dir.'/dip-'.bin2hex(random_bytes(4)).'.zip';
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('dip/METS.'.self::AIP.'.xml', $mets);
        $zip->addFromString('dip/objects/letter.png', $image->getImageBlob());
        $zip->close();

        return $path;
    }

    private function value(string $notation): ?string
    {
        return (new ExportView($this->admin, true, 'en', $this->institution))->valueIn($this->letter->fresh(), $notation, 'en');
    }

    public function test_a_dip_fills_the_isad_fields_and_keeps_unknown_terms_for_review_and_a_reingest_updates_and_clears(): void
    {
        $first = $this->custom('dmdSec_2', ['isad_scopeandcontent' => 'Asks for the bridge to be mended.', 'isad_archivalhistory' => 'From the parish chest.',
            'isad_levelofdescription' => 'File', 'isad_subjectaccesspoints' => ['Bridges|Parish councils'], 'isad_placeaccesspoints' => 'Atlantis']);
        $link = app(DipIngest::class)->fromArchive($this->dip($this->mets([$first], 'dmdSec_2')), $this->letter, null, $this->admin);
        $this->assertSame('linked', $link->status->notation);

        // Filled where RelaRiC was empty; a differing value kept, as the default rule says; the level replaced.
        $this->assertSame('Asks for the bridge to be mended.', $this->value('scope-and-content'));
        $this->assertSame('Kept by the town clerk.', $this->value('archival-history'));
        $this->assertSame(self::LEVEL.'file', $this->letter->fresh()->level->iri);
        $report = $link->fresh()->isad_report;
        $this->assertSame(['scopeAndContent'], $report['filled']);
        $this->assertSame(['archivalHistory'], $report['kept']);
        // Nothing made: the subjects and the place wait for review.
        $this->assertEqualsCanonicalizing(['Bridges', 'Parish councils', 'Atlantis'], ArchivematicaPendingTerm::pluck('value')->all());

        // A metadata reingest: the newest dmdSec is read; under the rules given for one run a changed value is updated,
        // and the scope and content, which the new dmdSec no longer has, is cleared.
        $update = $this->custom('dmdSec_3', ['isad_archivalhistory' => 'From the parish chest, given in 1950.'], 'update', '2026-12-20T10:00:00');
        $reingest = $this->mets([str_replace('CREATED=', 'STATUS="superseded" CREATED=', $first), $update], 'dmdSec_2 dmdSec_3');
        file_put_contents($file = $this->dir.'/METS.xml', $reingest);
        $this->artisan('relaric:archivematica:isad-sync', ['link' => self::AIP, '--mets' => $file, '--on-different' => 'update', '--on-emptied' => 'clear'])->assertSuccessful();
        $this->assertSame('From the parish chest, given in 1950.', $this->value('archival-history'));
        $this->assertNull($this->value('scope-and-content'));
        $this->artisan('relaric:archivematica:isad-sync', ['link' => self::AIP, '--on-different' => 'replace'])->assertExitCode(2);

        // The screen lists the terms; one set aside leaves the list.
        $this->actingAs($this->admin)->get(route('archivematica.index'))->assertOk()->assertSee('Terms from Archivematica to review')->assertSee('Atlantis');
        $term = ArchivematicaPendingTerm::where('value', 'Atlantis')->first();
        $this->actingAs($this->admin)->post(route('archivematica.pending.resolve', $term))->assertRedirect();
        $this->assertNotNull($term->fresh()->resolved_at);
        $this->actingAs($this->admin)->get(route('archivematica.index'))->assertDontSee('Atlantis');
    }

    public function test_with_the_sync_switched_off_a_dip_brings_its_files_and_nothing_else(): void
    {
        ArchivematicaSettings::current()->update(['isad_sync' => false]);
        $mets = $this->mets([$this->custom('dmdSec_2', ['isad_scopeandcontent' => 'Asks for the bridge to be mended.'])], 'dmdSec_2');
        $link = app(DipIngest::class)->fromArchive($this->dip($mets), $this->letter, null, $this->admin);
        $this->assertSame(1, $link->files_taken);
        $this->assertNull($link->isad_report);
        $this->assertNull($this->value('scope-and-content'));
    }
}
