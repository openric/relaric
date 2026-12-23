<?php

// RelaRiC - the grid and its bulk edits (roadmap 25c): cells saved through the services and never over someone else's
// edit; find and replace, set, rename by a pattern and sort children by identifier, each previewed and undone without
// overwriting later edits.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GridTest extends TestCase
{
    use RefreshDatabase;

    private const FONDS = 'https://workspace.openric.org/vocab/level-of-description/fonds';

    private const FILE = 'https://workspace.openric.org/vocab/level-of-description/file';

    private User $editor;

    private User $reader;

    private RecordResource $fonds;

    /** @var array<string, RecordResource> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        $accounts = app(AccountService::class);
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($institution);
        $this->editor = $accounts->create($institution, 'An Editor', 'editor@example.org', 'correct horse battery staple');
        $accounts->grantTemplateRole($this->editor, 'editor');
        $this->reader = $accounts->create($institution, 'A Reader', 'reader@example.org', 'correct horse battery staple');
        $holder = app(RepositoryService::class)->create($institution, 'Riverside Archives', 'en', 'ZA-RA');
        $records = app(RecordService::class);
        $this->fonds = $records->create($institution, self::FONDS, 'Riverside Parish Council records', 'en', null, $holder, 'RPC');
        // Made out of order, so sorting by identifier has work to do.
        foreach (['RPC/10' => 'Minutes 1910', 'RPC/2' => 'Minutes 1902', 'RPC/1' => 'Minutes 1901'] as $identifier => $title) {
            $this->files[$identifier] = $records->create($institution, self::FILE, $title, 'en', $this->fonds, $holder, $identifier);
        }
    }

    private function scope(): array
    {
        return ['scope' => 'fonds', 'fonds' => $this->fonds->id, 'language' => 'en'];
    }

    private function title(RecordResource $unit): ?string
    {
        return $unit->fresh()->described('title', ['en']);
    }

    private function bulk(array $edit, ?array $seen = null)
    {
        $preview = $this->actingAs($this->editor)->post(route('records.grid.bulk'), [...$this->scope(), ...$edit])->assertOk();
        if ($seen === null) {
            preg_match_all('/name="seen\[([0-9a-f-]{36})\]" value="([^"]*)"/', $preview->getContent(), $m, PREG_SET_ORDER);
            $seen = collect($m)->mapWithKeys(fn ($x) => [$x[1] => html_entity_decode($x[2], ENT_QUOTES)])->all();
        }

        return $this->actingAs($this->editor)->post(route('records.grid.bulk'), [...$this->scope(), ...$edit, 'apply' => 1, 'seen' => $seen]);
    }

    public function test_the_grid_shows_a_fonds_and_everything_inside_it_as_an_aria_grid(): void
    {
        $this->actingAs($this->editor)->get(route('records.grid', [...$this->scope(), 'columns' => ['identifier', 'title', 'scope-and-content']]))->assertOk()
            ->assertSee('role="grid"', false)->assertSee('role="gridcell"', false)
            ->assertSeeInOrder(['Riverside Parish Council records', 'Minutes 1910', 'Minutes 1902', 'Minutes 1901'])
            ->assertSee('data-was="RPC/10"', false);
        $this->actingAs($this->editor)->get(route('records.show', $this->fonds))->assertSee(route('records.grid', ['scope' => 'fonds', 'fonds' => $this->fonds->id]));
        $this->actingAs($this->editor)->get(route('records.grid', ['scope' => 'search', 'q' => '1902']))->assertOk()
            ->assertSee('Minutes 1902')->assertDontSee('Minutes 1910');
    }

    public function test_a_cell_is_saved_through_the_services_and_never_over_an_edit_made_meanwhile(): void
    {
        $unit = $this->files['RPC/2'];
        $cell = fn (array $data, ?User $as = null) => $this->actingAs($as ?? $this->editor)->postJson(route('records.grid.cell'), ['record' => $unit->id, 'language' => 'en', ...$data]);

        $cell(['field' => 'title', 'was' => 'Minutes 1902', 'value' => 'Council minutes, 1902'])->assertOk();
        $this->assertSame('Council minutes, 1902', $this->title($unit));
        $this->assertTrue(DB::table('audit_log')->where('actor_id', $this->editor->id)->where('subject_table', 'description_values')->exists()
            || DB::table('audit_log')->where('actor_id', $this->editor->id)->where('subject_table', 'names')->exists());

        // The grid still showed the old title: someone else's edit is kept and shown.
        $cell(['field' => 'title', 'was' => 'Minutes 1902', 'value' => 'Overwrite'])->assertStatus(409)->assertJsonPath('current', 'Council minutes, 1902');
        $this->assertSame('Council minutes, 1902', $this->title($unit));

        $cell(['field' => 'identifier', 'was' => 'RPC/2', 'value' => 'RPC/02'])->assertOk();
        $this->assertSame('RPC/02', $unit->fresh()->identifier);
        $cell(['field' => 'scope-and-content', 'was' => '', 'value' => 'Minutes of the monthly meetings.'])->assertOk();
        $this->assertSame('Minutes of the monthly meetings.', $unit->fresh()->describedIn('scope-and-content', 'en'));

        // The services' checks hold: a unit keeps a title; an account without rights changes nothing.
        $cell(['field' => 'title', 'was' => 'Council minutes, 1902', 'value' => ''])->assertStatus(422);
        $cell(['field' => 'title', 'was' => 'Council minutes, 1902', 'value' => 'Mine'], $this->reader)->assertForbidden();
        $this->assertSame('Council minutes, 1902', $this->title($unit));
    }

    public function test_find_and_replace_is_previewed_then_undone_without_overwriting_a_later_edit(): void
    {
        $this->actingAs($this->editor)->post(route('records.grid.bulk'), [...$this->scope(), 'operation' => 'replace', 'field' => 'title', 'find' => 'Minutes', 'replace' => 'Council minutes'])
            ->assertOk()->assertSee('Council minutes 1901');
        $this->assertSame('Minutes 1901', $this->title($this->files['RPC/1']), 'a preview changes nothing');

        $this->bulk(['operation' => 'replace', 'field' => 'title', 'find' => 'Minutes', 'replace' => 'Council minutes'])->assertRedirect()->assertSessionHas('status', '3 values changed.');
        $this->assertSame('Council minutes 1910', $this->title($this->files['RPC/10']));

        // Edited after the bulk edit: undo keeps it.
        app(RecordService::class)->describe($this->files['RPC/10']->fresh(), ['title' => 'Edited later'], 'en', $this->editor);
        $id = DB::table('bulk_edits')->value('id');
        $this->actingAs($this->editor)->post(route('records.grid.undo', $id))->assertSessionHas('status', fn ($s) => str_contains($s, '2 put back') && str_contains($s, '1 kept'));
        $this->assertSame('Minutes 1901', $this->title($this->files['RPC/1']));
        $this->assertSame('Edited later', $this->title($this->files['RPC/10']));
        $this->actingAs($this->editor)->post(route('records.grid.undo', $id))->assertSessionHasErrors('bulk');
    }

    public function test_a_row_edited_after_the_preview_is_left_as_it_is(): void
    {
        $seen = collect($this->files)->mapWithKeys(fn ($f) => [$f->id => $f->described('title', ['en'])])->all();
        app(RecordService::class)->describe($this->files['RPC/1']->fresh(), ['title' => 'Minutes 1901, revised'], 'en', $this->editor);
        $this->bulk(['operation' => 'set', 'field' => 'scope-and-content', 'value' => 'x'], [])->assertSessionHas('status', fn ($s) => str_contains($s, 'Nothing was changed'));
        $this->bulk(['operation' => 'replace', 'field' => 'title', 'find' => 'Minutes', 'replace' => 'Notes'], $seen)
            ->assertSessionHas('status', fn ($s) => str_contains($s, '2 values changed') && str_contains($s, 'Minutes 1901, revised'));
        $this->assertSame('Minutes 1901, revised', $this->title($this->files['RPC/1']));
    }

    public function test_rename_by_a_pattern_and_set_a_field(): void
    {
        $this->bulk(['operation' => 'rename', 'field' => 'title', 'pattern' => '{identifier} - {value}'])->assertSessionHas('status', '4 values changed.');
        $this->assertSame('RPC/2 - Minutes 1902', $this->title($this->files['RPC/2']));
        $this->bulk(['operation' => 'set', 'field' => 'extent', 'value' => '1 volume'])->assertSessionHas('status', '4 values changed.');
        $this->assertSame('1 volume', $this->files['RPC/1']->fresh()->describedIn('extent', 'en'));
        // A title cannot be emptied, so nothing of that bulk edit is saved.
        $this->bulk(['operation' => 'set', 'field' => 'title', 'value' => ''])->assertSessionHasErrors('bulk');
        $this->assertSame('RPC/2 - Minutes 1902', $this->title($this->files['RPC/2']));
    }

    public function test_sort_children_by_identifier_and_undo_it(): void
    {
        $order = fn () => RecordResource::where('parent_id', $this->fonds->id)->orderBy('position')->orderBy('id')->get()->map(fn ($r) => $r->identifier)->all();
        $this->assertSame(['RPC/10', 'RPC/2', 'RPC/1'], $order());
        $this->bulk(['operation' => 'sort'])->assertRedirect();
        $this->assertSame(['RPC/1', 'RPC/2', 'RPC/10'], $order());
        $this->actingAs($this->editor)->post(route('records.grid.undo', DB::table('bulk_edits')->value('id')))->assertRedirect();
        $this->assertSame(['RPC/10', 'RPC/2', 'RPC/1'], $order());
    }

    public function test_an_account_without_rights_previews_rows_it_may_not_change_and_changes_none(): void
    {
        $this->actingAs($this->reader)->post(route('records.grid.bulk'), [...$this->scope(), 'operation' => 'set', 'field' => 'extent', 'value' => 'x'])
            ->assertOk()->assertSee('not yours to change')->assertDontSee('Make these changes');
    }
}
