<?php

// RelaRiC - words on screen in the interface's language that were shown in English in it: a relation's phrase (the
// bundled relation types carry English wording only) and a unit's level in the hierarchy tree (found recording the
// Spanish RIC-01 videos on the demonstration, 27 December 2026).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Description\TreeService;
use App\Models\Institution;
use App\Relations\RelationTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InterfaceLanguageWordsTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    public function test_a_relation_phrase_and_a_level_in_the_tree_are_in_the_interface_language(): void
    {
        $this->loadBundledVocabularies();
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($institution);
        $editor = app(AccountService::class)->create($institution, 'Editor', 'editor@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($editor, 'editor');
        $holder = app(RepositoryService::class)->create($institution, 'Riverside Archives', 'en', 'RA');
        $fonds = app(RecordService::class)->create($institution, self::LEVEL.'fonds', 'Riverside Choral Society records', 'en', null, $holder, 'RCS');
        $membership = collect(RelationTypes::all(null))->firstWhere('kind', 'membership');

        $this->assertSame('has or had as a member', RelationTypes::phrase($membership, true));
        $this->assertStringStartsWith('Fonds', (new TreeService($editor))->node($fonds)['meta']);

        app()->setLocale('es');
        $this->assertSame('tiene o tenía como miembro', RelationTypes::phrase($membership, true));
        $this->assertStringStartsWith('Fondo', (new TreeService($editor))->node($fonds)['meta']);
    }
}
