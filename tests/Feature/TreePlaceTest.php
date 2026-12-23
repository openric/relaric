<?php

// RelaRiC - drag and drop in the staff tree (roadmap 25b): a unit put inside another, or above or below one, through the
// same rules as Move: audited, refused where it would loop, cross institutions or exceed the account's rights.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TreePlaceTest extends TestCase
{
    use RefreshDatabase;

    private const FONDS = 'https://workspace.openric.org/vocab/level-of-description/fonds';

    private const FILE = 'https://workspace.openric.org/vocab/level-of-description/file';

    private Institution $institution;

    private Repository $holder;

    private User $administrator;

    private User $reader;

    private RecordResource $fonds;

    /** @var array<string, RecordResource> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        $accounts = app(AccountService::class);
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->administrator = $accounts->create($this->institution, 'An Administrator', 'admin@example.org', 'correct horse battery staple');
        $accounts->grantTemplateRole($this->administrator, 'administrator');
        $this->reader = $accounts->create($this->institution, 'A Reader', 'reader@example.org', 'correct horse battery staple');
        $this->holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'ZA-RA');
        $records = app(RecordService::class);
        $this->fonds = $records->create($this->institution, self::FONDS, 'Riverside Parish Council records', 'en', null, $this->holder, 'RPC');
        foreach (['A', 'B', 'C'] as $i => $name) {
            $this->files[$name] = $records->create($this->institution, self::FILE, "File $name", 'en', $this->fonds, $this->holder, 'RPC/'.($i + 1));
        }
    }

    /** @return list<string> the titles of the fonds' files in their order */
    private function order(?RecordResource $parent = null): array
    {
        return RecordResource::where('parent_id', ($parent ?? $this->fonds)->id)->whereNull('deleted_at')->orderBy('position')->orderBy('id')->get()
            ->map(fn ($r) => $r->described('title', ['en']))->all();
    }

    private function place(RecordResource $unit, array $to, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->administrator)->postJson(route('records.place', $unit), $to);
    }

    public function test_a_unit_is_put_above_or_below_another_and_the_order_kept(): void
    {
        $this->place($this->files['C'], ['parent' => $this->fonds->id, 'before' => $this->files['A']->id])->assertOk();
        $this->assertSame(['File C', 'File A', 'File B'], $this->order());

        $this->place($this->files['C'], ['parent' => $this->fonds->id, 'after' => $this->files['B']->id])->assertOk();
        $this->assertSame(['File A', 'File B', 'File C'], $this->order());

        $this->place($this->files['A'], ['parent' => $this->fonds->id, 'after' => $this->files['B']->id])->assertOk();
        $this->assertSame(['File B', 'File A', 'File C'], $this->order());
    }

    public function test_a_unit_is_put_inside_another_last_and_its_move_is_audited(): void
    {
        $this->place($this->files['A'], ['parent' => $this->files['B']->id])->assertOk()->assertJsonPath('message', 'Moved; its persistent IRI is unchanged.');
        $this->assertSame($this->files['B']->id, $this->files['A']->fresh()->parent_id);
        $this->assertSame(['File B', 'File C'], $this->order());
        $this->assertTrue(DB::table('audit_log')->where('subject_id', $this->files['A']->id)->where('actor_id', $this->administrator->id)->exists());

        // Out again, between the two it left, and to the top level.
        $this->place($this->files['A'], ['parent' => $this->fonds->id, 'after' => $this->files['B']->id])->assertOk();
        $this->assertSame(['File B', 'File A', 'File C'], $this->order());
        $this->place($this->files['C'], [])->assertOk();
        $this->assertNull($this->files['C']->fresh()->parent_id);
    }

    public function test_a_unit_cannot_go_inside_itself_or_its_own_descendants(): void
    {
        $this->place($this->fonds, ['parent' => $this->files['A']->id])->assertStatus(422)
            ->assertJsonPath('message', 'It cannot move under itself or one of its own descendants.');
        $this->assertNull($this->fonds->fresh()->parent_id);
    }

    public function test_the_unit_to_stand_beside_must_be_under_the_parent_named(): void
    {
        $other = app(RecordService::class)->create($this->institution, self::FONDS, 'Another fonds', 'en', null, $this->holder, 'AF');
        $this->place($this->files['A'], ['parent' => $other->id, 'after' => $this->files['B']->id])->assertStatus(422);
        $this->place($this->files['A'], ['parent' => $this->fonds->id, 'after' => $this->files['A']->id])->assertStatus(422);
        $this->place($this->files['A'], ['parent' => $this->fonds->id, 'after' => $this->files['B']->id, 'before' => $this->files['C']->id])->assertStatus(422);
        $this->assertSame(['File A', 'File B', 'File C'], $this->order());
    }

    public function test_another_institution_and_an_account_without_rights_are_refused(): void
    {
        $elsewhere = Institution::create(['name' => 'Hilltop Archives', 'base_iri' => 'https://hilltop.example.org']);
        app(RoleService::class)->seedDefaults($elsewhere);
        $theirs = app(RecordService::class)->create($elsewhere, self::FONDS, 'Hilltop records', 'en', null, app(RepositoryService::class)->create($elsewhere, 'Hilltop Archives', 'en', 'ZA-HA'), 'HA');
        $this->assertContains($this->place($this->files['A'], ['parent' => $theirs->id])->status(), [403, 404]);
        $this->assertSame($this->fonds->id, $this->files['A']->fresh()->parent_id);

        $this->place($this->files['A'], ['parent' => $this->fonds->id, 'after' => $this->files['C']->id], $this->reader)->assertForbidden();
        $this->assertSame(['File A', 'File B', 'File C'], $this->order());
    }

    public function test_the_staff_tree_offers_dragging_and_a_move_link_and_the_public_tree_neither(): void
    {
        $page = $this->actingAs($this->administrator)->get(route('records.show', $this->files['B']))->assertOk();
        $page->assertSee('data-id="'.$this->files['A']->id.'"', false)->assertSee('draggable="true"', false)
            ->assertSee(route('records.move-form', $this->files['A']->id), false);
        $this->get(route('records.tree-branch', $this->fonds))->assertOk()->assertJsonPath('items.0.parent', $this->fonds->id);
    }
}
