<?php

// OpenRiC Workspace - the institution's own fields and form templates (roadmap phase 22b): definitions checked, values
// checked by type, shown to the public only where marked, searched where marked, kept in versions, exported and read
// back in the CSV, and a form template that applies inside a collection and describes through it.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\CustomFields\CustomFields;
use App\CustomFields\FormTemplates;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Exchange\DescriptionCsv;
use App\Exchange\ExportView;
use App\Exchange\Import\ImportService;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use App\Models\EntityVersion;
use App\Models\FormTemplate;
use App\Models\Import;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use App\Models\Vocabulary;
use App\Search\SearchService;
use App\Versions\Versions;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomFieldsTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private User $officer;

    private RecordResource $fonds;

    private RecordResource $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->officer = app(AccountService::class)->create($this->institution, 'Officer', 'officer@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->officer, 'administrator');
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $this->fonds = app(RecordService::class)->create($this->institution, self::LEVEL.'fonds', 'Council records', 'en', null, $holder, 'C');
        $this->file = app(RecordService::class)->create($this->institution, self::LEVEL.'file', 'Minute book', 'en', $this->fonds, null, '1');
        foreach ([$holder, $this->fonds, $this->file] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->officer);
        }
    }

    private function define(array $data): void
    {
        $this->actingAs($this->officer)->post(route('custom-fields.definitions.store'), $data + ['entity_table' => 'record_resources'])->assertSessionHasNoErrors();
    }

    public function test_own_fields_are_checked_shown_searched_versioned_and_exported(): void
    {
        $levels = Vocabulary::where('iri', 'https://workspace.openric.org/vocab/level-of-description/')->sole();
        $this->actingAs($this->officer)->post(route('custom-fields.definitions.store'), ['entity_table' => 'record_resources', 'label' => 'Box', 'field_key' => '1box', 'field_type' => 'text'])
            ->assertSessionHasErrors('fields');
        $this->actingAs($this->officer)->post(route('custom-fields.definitions.store'), ['entity_table' => 'record_resources', 'label' => 'Kind', 'field_type' => 'concept'])
            ->assertSessionHasErrors('fields');
        $this->define(['label' => 'Box number', 'field_type' => 'number', 'is_required' => 1, 'is_searchable' => 1]);
        $this->define(['label' => 'Digitised', 'field_type' => 'boolean']);
        $this->define(['label' => 'Kind of unit', 'field_type' => 'concept', 'vocabulary_id' => $levels->id]);
        $this->define(['label' => 'Shelving note', 'field_type' => 'textarea', 'is_searchable' => 1, 'is_visible_public' => 0, 'validation_rule' => '^Bay \d+']);
        $this->assertSame(['box_number', 'digitised', 'kind_of_unit', 'shelving_note'], CustomFieldDefinition::orderBy('field_key')->pluck('field_key')->all(), 'keys made from labels');

        $save = fn (array $custom) => $this->actingAs($this->officer)->post(route('custom-fields.entity.save', ['records', $this->file->id]), ['custom' => $custom]);
        $save(['box_number' => 'twelve'])->assertSessionHasErrors('fields');
        $save(['box_number' => ''])->assertSessionHasErrors('fields');
        $save(['shelving_note' => 'Top shelf'])->assertSessionHasErrors('fields');
        $save(['box_number' => '12', 'digitised' => '1', 'kind_of_unit' => ['file'], 'shelving_note' => 'Bay 4, strongroom'])->assertSessionHasNoErrors();
        $this->assertSame(4, CustomFieldValue::count());

        // On its page; the public sees what is marked public only, and searches only that.
        $this->actingAs($this->officer)->get(route('records.show', $this->file))->assertSee('Box number')->assertSee('Bay 4, strongroom');
        $this->get(route('discover.record', $this->file->id))->assertOk()->assertSee('Box number')->assertSee('12')->assertDontSee('Bay 4, strongroom');
        $search = app(SearchService::class);
        $this->assertSame(0, $search->search($this->institution, 'strongroom', true)['total']);
        $this->assertSame(1, $search->search($this->institution, 'strongroom', false, options: ['reader' => $this->officer])['total']);

        // In the record's versions.
        app(Versions::class)->flush();
        $this->assertContains('custom.box_number', EntityVersion::where('subject_id', $this->file->id)->orderByDesc('version_number')->first()->changed_fields);

        // Exported in the CSV as custom_ columns, and read back into a new unit; a key the institution lacks is reported.
        $csv = app(DescriptionCsv::class)->export([$this->file->fresh()], new ExportView($this->officer, true));
        $this->assertStringContainsString('custom_box_number,custom_digitised,custom_kind_of_unit,custom_shelving_note', strtok($csv, "\n"));
        $this->assertStringContainsString(',12,1,file,"Bay 4, strongroom"', $csv);
        $public = app(DescriptionCsv::class)->export([$this->file->fresh()], new ExportView(null, false, null, $this->institution));
        $this->assertStringNotContainsString('shelving', $public);
        $copy = "legacyId,title,levelOfDescription,custom_box_number,custom_digitised,custom_colour\nx1,Rates register,file,7,0,blue\n";
        $import = Import::create(['institution_id' => $this->institution->id, 'user_id' => $this->officer->id, 'format' => 'csv', 'source' => 'test', 'file_name' => 'copy.csv',
            'file_sha256' => hash('sha256', $copy), 'content' => $copy, 'language' => 'en', 'repository_id' => $this->fonds->repository_id, 'parent_id' => $this->fonds->id, 'options' => []]);
        app(ImportService::class)->run($import, true);
        $register = RecordResource::where('parent_id', $this->fonds->id)->get()->first(fn ($r) => $r->described('title', ['en']) === 'Rates register');
        $values = app(CustomFields::class)->values($register);
        $this->assertSame(['7', 'No'], [CustomFields::text($values['box_number']->first()), CustomFields::text($values['digitised']->first())]);
        $this->assertContains('the institution has no field with this key; not read', array_column($import->fresh()->report['issues'], 'problem'));
    }

    public function test_a_form_template_applies_inside_its_collection_and_describes_through_it(): void
    {
        $this->define(['label' => 'Box number', 'field_type' => 'number']);
        $this->actingAs($this->officer)->post(route('custom-fields.templates.store'), ['entity_table' => 'record_resources', 'name' => 'Minute books',
            'fields' => [['target' => 'title'], ['target' => 'scope-and-content', 'label' => 'What the minutes cover', 'is_required' => 1, 'section_name' => 'Content'],
                ['target' => 'custom:box_number', 'default_value' => '1'], ['target' => 'no-such-element']]])->assertSessionHasErrors('forms');
        $this->actingAs($this->officer)->post(route('custom-fields.templates.store'), ['entity_table' => 'record_resources', 'name' => 'Minute books',
            'fields' => [['target' => 'title'], ['target' => 'scope-and-content', 'label' => 'What the minutes cover', 'is_required' => 1, 'section_name' => 'Content'],
                ['target' => 'custom:box_number', 'default_value' => '1']],
            'assignments' => [['collection_iri' => $this->fonds->iri, 'priority' => 10, 'inherit_to_children' => 1]]])->assertRedirect();
        $template = FormTemplate::sole();

        // It applies to what is inside the fonds; nothing applies to the repository's other units.
        $this->assertSame($template->id, app(FormTemplates::class)->resolve($this->file)?->id);
        $other = app(RecordService::class)->create($this->institution, self::LEVEL.'fonds', 'Rates', 'en', null, $this->fonds->repository, 'R');
        $this->assertNull(app(FormTemplates::class)->resolve($other));

        $page = $this->actingAs($this->officer)->get(route('custom-fields.entity', ['records', $this->file->id]))->assertOk();
        $page->assertSee('What the minutes cover')->assertSee('Content')->assertSee('rico:scopeAndContent');
        $post = fn (array $form) => $this->actingAs($this->officer)->post(route('custom-fields.entity.save', ['records', $this->file->id]),
            ['template' => $template->id, 'language' => 'en', 'form' => $form]);
        $post(['title' => 'Minute book', 'custom__box_number' => '3'])->assertSessionHasErrors('fields');
        $post(['title' => 'Minute book, 1902', 'scope-and-content' => 'Council meetings.', 'custom__box_number' => '3'])->assertSessionHasNoErrors();
        $file = $this->file->fresh();
        $this->assertSame(['Minute book, 1902', 'Council meetings.', '3'], [$file->described('title', ['en']), $file->described('scope-and-content', ['en']),
            CustomFields::text(app(CustomFields::class)->values($file)['box_number']->first())]);
    }

    public function test_fields_and_templates_move_to_another_institution_by_a_bundle_and_nothing_there_is_overwritten(): void
    {
        // openric/workspace#19, after Heratio's ahg:forms-export and ahg:forms-import.
        $levels = Vocabulary::where('iri', 'https://workspace.openric.org/vocab/level-of-description/')->sole();
        $this->define(['label' => 'Box number', 'field_type' => 'number', 'is_required' => 1, 'field_group' => 'Location']);
        $this->define(['label' => 'Level kept', 'field_type' => 'concept', 'vocabulary_id' => $levels->id]);
        $this->actingAs($this->officer)->post(route('custom-fields.templates.store'), ['entity_table' => 'record_resources', 'name' => 'Minute books', 'is_default' => 1,
            'fields' => [['target' => 'title'], ['target' => 'custom:box_number', 'label' => 'Box', 'section_name' => 'Where']],
            'assignments' => [['collection_iri' => $this->fonds->iri, 'priority' => 10]]])->assertRedirect();
        $file = tempnam(sys_get_temp_dir(), 'forms');
        $this->artisan('workspace:forms:export', ['file' => $file, '--institution' => $this->institution->id])->assertSuccessful();
        $bundle = json_decode(file_get_contents($file), true);
        $this->assertSame('openric-workspace-forms', $bundle['format']);
        $this->assertSame(['box_number', 'level_kept'], array_column($bundle['fields'], 'field_key'));
        $this->assertSame($levels->iri, $bundle['fields'][1]['vocabulary'], 'a vocabulary travels by IRI');
        $this->assertArrayNotHasKey('assignments', $bundle['templates'][0], 'assignments name this installation\'s own records');

        $other = Institution::create(['name' => 'Hillside Archives', 'base_iri' => 'https://hillside.example.org']);
        app(RoleService::class)->seedDefaults($other);
        $admin = app(AccountService::class)->create($other, 'Admin', 'admin@hillside.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($admin, 'administrator');
        $this->artisan('workspace:forms:import', ['file' => $file, '--as' => 'admin@hillside.example.org', '--dry-run' => true])
            ->expectsOutputToContain('Dry run: 3 would be created')->assertSuccessful();
        $this->assertSame(0, CustomFieldDefinition::where('institution_id', $other->id)->count(), 'a dry run changes nothing');
        $this->artisan('workspace:forms:import', ['file' => $file, '--as' => 'admin@hillside.example.org'])->expectsOutputToContain('3 created.')->assertSuccessful();
        $box = CustomFieldDefinition::where(['institution_id' => $other->id, 'field_key' => 'box_number'])->sole();
        $this->assertTrue($box->is_required);
        $this->assertSame('Location', $box->field_group);
        $this->assertSame($levels->id, CustomFieldDefinition::where(['institution_id' => $other->id, 'field_key' => 'level_kept'])->sole()->vocabulary_id);
        $template = FormTemplate::where('institution_id', $other->id)->sole();
        $this->assertFalse($template->is_default, 'an imported template never displaces the default');
        $this->assertSame(0, $template->assignments()->count());
        $this->assertSame(['title', 'custom:box_number'], $template->fields()->orderBy('sort_order')->pluck('target')->all());
        $this->assertSame('Box', $template->fields()->where('target', 'custom:box_number')->sole()->label);

        // Again: everything clashes and is kept; with --rename the template is added beside the first.
        $box->update(['label' => 'Changed here']);
        $this->artisan('workspace:forms:import', ['file' => $file, '--as' => 'admin@hillside.example.org'])->expectsOutputToContain('0 created.')->assertSuccessful();
        $this->assertSame('Changed here', $box->fresh()->label, 'nothing there is overwritten');
        $this->artisan('workspace:forms:import', ['file' => $file, '--as' => 'admin@hillside.example.org', '--rename' => true])->expectsOutputToContain('1 created.')->assertSuccessful();
        $this->assertTrue(FormTemplate::where(['institution_id' => $other->id, 'name' => 'Minute books (imported)'])->exists());

        // A template that shows a field neither here nor in the bundle is refused; a file that is no bundle is refused.
        $bundle['fields'] = [];
        $bundle['templates'][0]['name'] = 'Needs a missing field';
        $third = Institution::create(['name' => 'Valley Archives', 'base_iri' => 'https://valley.example.org']);
        app(RoleService::class)->seedDefaults($third);
        app(AccountService::class)->grantTemplateRole(app(AccountService::class)->create($third, 'Admin', 'admin@valley.example.org', 'correct horse battery staple'), 'administrator');
        file_put_contents($file, json_encode($bundle));
        $this->artisan('workspace:forms:import', ['file' => $file, '--as' => 'admin@valley.example.org'])->expectsOutputToContain('refuse')->expectsOutputToContain('0 created.')->assertSuccessful();
        file_put_contents($file, json_encode(['templates' => []]));
        $this->artisan('workspace:forms:import', ['file' => $file, '--as' => 'admin@valley.example.org'])->assertFailed();
        @unlink($file);
    }
}
