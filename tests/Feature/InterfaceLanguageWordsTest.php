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
use App\Models\Concept;
use App\Models\Institution;
use App\Relations\RelationTypes;
use App\Support\Vocab;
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

    /** The interface languages translated in full (lang/README.md); the others fall back to English by design. */
    private const FULL = ['af', 'de', 'es', 'el', 'fr', 'id', 'ko', 'nl', 'pt', 'pt-BR'];

    /** Words that are the same in English and the language, so the same wording is right (checked 29 December 2026). */
    private const SAME = ['af:Fonds', 'af:Subfonds', 'af:Item', 'id:Fonds', 'id:Subfonds', 'id:Item', 'fr:Fonds', 'fr:Collection', 'pt:Item', 'pt-BR:Item'];

    // Every bundled relation phrase, in both directions, and every level of description, in every full language: the
    // one Spanish case above did not catch the words 1.10.12 to 1.10.16 fixed one language at a time (29 December 2026).
    public function test_every_relation_phrase_and_level_is_in_each_full_interface_language(): void
    {
        $this->loadBundledVocabularies();
        $types = RelationTypes::all(null);
        $levels = Concept::query()->where('iri', 'like', self::LEVEL.'%')->with('labels')->get();
        $this->assertNotEmpty($types);
        $this->assertNotEmpty($levels);
        app()->setLocale('en');
        $english = [];
        foreach ($types as $i => $type) {
            $english["phrase $i f"] = RelationTypes::phrase($type, true);
            $english["phrase $i i"] = RelationTypes::phrase($type, false);
        }
        foreach ($levels as $level) {
            $english['level '.$level->iri] = $level->label(['en']);
        }
        $missing = [];
        foreach (self::FULL as $language) {
            app()->setLocale($language);
            foreach ($types as $i => $type) {
                foreach (['f' => true, 'i' => false] as $side => $forward) {
                    $word = RelationTypes::phrase($type, $forward);
                    if ($word === $english["phrase $i $side"] && ! in_array("$language:$word", self::SAME, true)) {
                        $missing[] = "$language: $word";
                    }
                }
            }
            foreach ($levels as $level) {
                $word = $level->label(Vocab::languages());
                if ($word === $english['level '.$level->iri] && ! in_array("$language:$word", self::SAME, true)) {
                    $missing[] = "$language: $word (level)";
                }
            }
        }
        $this->assertSame([], array_values(array_unique($missing)), 'Shown in English in a full interface language');
    }
}
