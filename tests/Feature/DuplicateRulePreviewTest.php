<?php

// RelaRiC - the preview of a changed duplicate rule (openric/relaric#84, an idea from FieldArchive): before a rule is
// saved, which pairs the rules would find then and not now and the other way round, and how many of the archivists'
// earlier decisions to confirm or dismiss a pair the rules reproduce now and would reproduce then; nothing is saved by
// a preview, and the change is saved from it as it was previewed.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Dedupe\Duplicates;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\DuplicateDetection;
use App\Models\DuplicateRule;
use App\Models\Institution;
use App\Models\User;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DuplicateRulePreviewTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->officer = app(AccountService::class)->create($this->institution, 'Officer', 'officer@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->officer, 'administrator');
        $records = app(RecordService::class);
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $fonds = $records->create($this->institution, self::LEVEL.'fonds', 'Council records', 'en', null, $holder, 'C');
        // Titles alike by 100%, about 95% and about 78%, as similar_text counts them.
        $records->create($this->institution, self::LEVEL.'file', 'Minute book, 1902', 'en', $fonds, null, 'MB-1902');
        $records->create($this->institution, self::LEVEL.'file', 'Minute Book 1902', 'en', $fonds, null, 'mb 1902');
        $records->create($this->institution, self::LEVEL.'file', 'Rates register 1902', 'en', $fonds, null, 'RR-1');
        $records->create($this->institution, self::LEVEL.'file', 'Rates register 1903', 'en', $fonds, null, 'RR-2');
        $records->create($this->institution, self::LEVEL.'file', 'Water rights', 'en', $fonds, null, 'W-1');
        $records->create($this->institution, self::LEVEL.'file', 'Water rates', 'en', $fonds, null, 'W-2');
    }

    private function titles(): DuplicateRule
    {
        return app(Duplicates::class)->rules($this->institution->id)->first(fn ($r) => $r->ruleType->notation === 'title-similarity');
    }

    private function form(DuplicateRule $rule, float $threshold): array
    {
        return ['name' => $rule->name, 'rule_type' => 'title-similarity', 'threshold' => $threshold, 'repository_id' => '', 'is_enabled' => '1', 'priority' => $rule->priority];
    }

    public function test_a_changed_rule_is_previewed_against_the_pairs_found_and_the_decisions_made_and_nothing_is_saved(): void
    {
        // The default rules find the minute books and the rates registers; the archivist confirms the first and dismisses the second.
        $this->actingAs($this->officer)->post(route('duplicates.scan'))->assertSessionHasNoErrors();
        $pairs = DuplicateDetection::with('recordA.names.nameType')->get();
        $this->assertCount(2, $pairs);
        $minutes = $pairs->first(fn ($p) => str_starts_with((string) $p->recordA->namesOfType('authorised')->first()?->value, 'Minute'));
        $rates = $pairs->first(fn ($p) => $p->id !== $minutes->id);
        $this->post(route('duplicates.step', [$minutes, 'confirm']))->assertRedirect();
        $this->post(route('duplicates.step', [$rates, 'dismiss']), ['notes' => 'Two different years.'])->assertRedirect();
        $rule = $this->titles();
        $this->assertEqualsWithDelta(0.9, $rule->threshold, 0.0001);

        // Stricter titles: the rates registers are no longer proposed, so the dismissal is reproduced; the confirmation still is.
        $preview = app(Duplicates::class)->preview($this->institution->id, $this->form($rule, 0.97), $rule);
        $this->assertSame(2, $preview['now']);
        $this->assertSame(1, $preview['then']);
        $this->assertCount(1, $preview['dropped']);
        $this->assertSame([], $preview['added']);
        $this->assertSame(['total' => 1, 'now' => 1, 'then' => 1], $preview['accepted']);
        $this->assertSame(['total' => 1, 'now' => 0, 'then' => 1], $preview['rejected']);
        $this->assertCount(1, $preview['changed']);
        $this->assertSame($rates->id, $preview['changed'][0]['pair']->id);

        // Looser titles: the water rights and rates are proposed as well, and the dismissal is still not reproduced.
        $page = $this->post(route('duplicates.rules.preview', $rule), $this->form($rule, 0.75))->assertOk();
        $page->assertSee('Preview the change')->assertSee('Found only with the change')->assertSee('Water rights')->assertSee('Save the change');
        $looser = app(Duplicates::class)->preview($this->institution->id, $this->form($rule, 0.75), $rule);
        $this->assertCount(1, $looser['added']);
        $this->assertSame(['total' => 1, 'now' => 0, 'then' => 0], $looser['rejected']);

        // A new rule is previewed too; one switched off changes nothing.
        $this->post(route('duplicates.rules.preview-new'), ['name' => 'Same identifier again', 'rule_type' => 'identifier-exact', 'threshold' => 1, 'repository_id' => '', 'priority' => 5])
            ->assertOk()->assertSee('Same identifier again');
        $off = app(Duplicates::class)->preview($this->institution->id, ['name' => 'Off', 'rule_type' => 'identifier-exact', 'threshold' => 1]);
        $this->assertSame($off['now'], $off['then']);

        // Nothing was saved by previewing: the rule, the rules and the pairs are as they were.
        $this->assertEqualsWithDelta(0.9, $rule->fresh()->threshold, 0.0001);
        $this->assertSame(5, DuplicateRule::where('institution_id', $this->institution->id)->count());
        $this->assertSame(2, DuplicateDetection::count());

        // A threshold out of range is refused, as saving it would be.
        $this->post(route('duplicates.rules.preview', $rule), $this->form($rule, 1.5))->assertSessionHasErrors('duplicates');

        // Saved from the preview, as it was previewed.
        $this->post(route('duplicates.rules.update', $rule), $this->form($rule, 0.97))->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(0.97, $rule->fresh()->threshold, 0.0001);
    }
}
