<?php

// RelaRiC - each import kept apart as a source, re-importable whole, with the source of each statement shown
// (openric/relaric#83, an idea from FieldArchive): what an import writes is recorded as from its source and shown as a
// badge on the record page, marked once changed here; the sources page lists each source; a source kept read-only
// refuses an edit here with the reason but not its own import; imported again whole from a new export, with the choices
// of its latest import, it updates what it made and lists the entries the new export no longer has; and nothing of it is
// offered while the module is off.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\NameService;
use App\Description\RepositoryService;
use App\Exchange\Sources\SourceReadOnly;
use App\Exchange\Sources\Sources;
use App\Models\Import;
use App\Models\ImportSource;
use App\Models\Institution;
use App\Models\Name;
use App\Models\RecordResource;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportSourcesTest extends TestCase
{
    use RefreshDatabase;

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
        Sources::flush();
    }

    private function csv(array $rows): string
    {
        $out = fopen('php://memory', 'r+');
        foreach ([['legacyId', 'parentId', 'identifier', 'title', 'levelOfDescription', 'scopeAndContent'], ...$rows] as $row) {
            fputcsv($out, $row, escape: '');
        }
        rewind($out);

        return stream_get_contents($out);
    }

    private function commit(string $location): Import
    {
        $import = Import::findOrFail(basename($location));
        $this->actingAs($this->editor)->post(route('imports.commit', $import))->assertRedirect(route('imports.show', $import));

        return $import->fresh();
    }

    private function unit(string $title): RecordResource
    {
        return RecordResource::findOrFail(Name::where(['subject_table' => 'record_resources', 'value' => $title])->value('subject_id'));
    }

    private function title(RecordResource $unit): Name
    {
        return Name::where(['subject_table' => 'record_resources', 'subject_id' => $unit->id])->whereHas('nameType', fn ($q) => $q->where('notation', 'authorised'))->firstOrFail();
    }

    public function test_an_import_is_a_source_of_its_own_shown_on_each_statement_kept_read_only_and_imported_again_whole(): void
    {
        $file = $this->csv([['1', '', 'CM', 'Council minutes', 'File', 'Minutes of the council.'], ['2', '', 'RR', 'Rates register', 'File', '']]);
        $location = $this->actingAs($this->editor)->post(route('imports.store'), ['file' => UploadedFile::fake()->createWithContent('catalogue.csv', $file), 'format' => 'csv',
            'repository' => $this->holder->id, 'language' => 'en', 'source' => 'Old catalogue'])->assertSessionHasNoErrors()->headers->get('Location');
        $this->assertSame(0, DB::table('statement_sources')->count(), 'a dry run records nothing');
        $first = $this->commit($location);
        $minutes = $this->unit('Council minutes');
        $rates = $this->unit('Rates register');
        $this->assertGreaterThan(0, DB::table('statement_sources')->where(['source' => 'Old catalogue', 'import_id' => $first->id, 'subject_id' => $minutes->id])->count());

        // The record page shows each imported statement's source; the sources page lists the source.
        $this->get(route('records.show', $minutes))->assertOk()->assertSee('Source: Old catalogue');
        $this->get(route('sources.index'))->assertOk()->assertSee('Old catalogue');
        $source = ImportSource::where(['institution_id' => $this->institution->id, 'name' => 'Old catalogue'])->sole();
        $this->get(route('sources.show', $source))->assertOk()->assertSee('catalogue.csv');

        // Changed here, the statement keeps its source and says it was changed here.
        $this->post(route('names.update', ['records', $minutes->id, $this->title($minutes)]), ['type' => 'authorised', 'value' => 'Council minutes, 1902', 'language' => 'en'])
            ->assertRedirect(route('records.show', $minutes))->assertSessionHasNoErrors();
        $this->assertSame('Council minutes, 1902', $this->title($minutes)->value);
        $this->assertNotNull(DB::table('statement_sources')->where(['statement_table' => 'names', 'statement_id' => $this->title($minutes)->id])->value('changed_here_at'));
        $this->get(route('records.show', $minutes))->assertSee('changed here');

        // Kept read-only: an edit here is refused with the reason, through the screens and the services alike.
        $this->post(route('sources.update', $source), ['read_only' => '1'])->assertSessionHas('status');
        $this->assertTrue($source->fresh()->read_only);
        $this->from(route('records.show', $rates))->post(route('names.update', ['records', $rates->id, $this->title($rates)]), ['type' => 'authorised', 'value' => 'Rates', 'language' => 'en'])
            ->assertRedirect(route('records.show', $rates))->assertSessionHasErrors(['source' => 'This comes from Old catalogue, which is kept read-only here: change it in the other system and import the source again.']);
        $this->assertSame('Rates register', $this->title($rates)->value);
        $this->assertThrows(fn () => app(NameService::class)->update($this->title($rates), ['type' => 'authorised', 'value' => 'Rates', 'language' => 'en'], $this->editor), SourceReadOnly::class);

        // Imported again whole from a new export, with the choices of its latest import: the import itself may change it,
        // and the entry the new export no longer has is listed, not deleted.
        $again = $this->csv([['1', '', 'CM', 'Council minutes, 1902 to 1950', 'File', 'Minutes of the council.']]);
        $location = $this->post(route('sources.reimport', $source), ['file' => UploadedFile::fake()->createWithContent('catalogue-2027.csv', $again)])
            ->assertSessionHasNoErrors()->headers->get('Location');
        $second = $this->commit($location);
        $this->assertSame(['Old catalogue', 'csv', $this->holder->id], [$second->source, $second->format, $second->repository_id]);
        $this->assertSame('Council minutes, 1902 to 1950', $this->title($minutes)->value);
        $this->assertNull(DB::table('statement_sources')->where(['statement_table' => 'names', 'statement_id' => $this->title($minutes)->id])->value('changed_here_at'), 'written by the source again');
        $this->assertNull($rates->fresh()->deleted_at);
        $this->get(route('sources.show', $source))->assertOk()->assertSee('Not in its latest import')->assertSee('Rates register')->assertSee('catalogue-2027.csv');

        // No longer read-only, it may be edited here again.
        $this->post(route('sources.update', $source), ['read_only' => '0']);
        $this->post(route('names.update', ['records', $rates->id, $this->title($rates)]), ['type' => 'authorised', 'value' => 'Rates', 'language' => 'en'])->assertSessionHasNoErrors();
        $this->assertSame('Rates', $this->title($rates)->value);
    }

    public function test_nothing_of_it_is_offered_while_the_module_is_off(): void
    {
        config(['workspace.modules' => '']);
        $source = ImportSource::create(['institution_id' => $this->institution->id, 'name' => 'Old catalogue']);
        $this->actingAs($this->editor)->get(route('sources.index'))->assertNotFound();
        $this->get(route('sources.show', $source))->assertNotFound();
    }
}
