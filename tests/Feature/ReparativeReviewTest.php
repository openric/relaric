<?php

// RelaRiC - reparative description review (roadmap 2, #72, twin of heratio#1862), against Heratio's acceptance
// criteria: a scan flags a term but not inside a quoted former title; accepting a revision writes a new version, the
// earlier text stays retrievable and the decision records reviewer, reason and rule; keeping as is without a reason is
// refused; a MicroPasts JSON pack exports as it was imported; with AI off (the default) no model is called.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Api\JsonLd;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Exchange\ExportView;
use App\Models\EntityVersion;
use App\Models\GuidelinePack;
use App\Models\Institution;
use App\Models\LanguageFinding;
use App\Models\RecordResource;
use App\Models\User;
use App\Reparative\GuidelinePacks;
use App\Reparative\LanguageScanner;
use App\Reparative\Review;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReparativeReviewTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private User $officer;

    private User $editor;

    private RecordResource $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($institution);
        foreach (['officer' => 'administrator', 'editor' => 'editor'] as $who => $template) {
            $this->{$who} = app(AccountService::class)->create($institution, ucfirst($who), "$who@example.org", 'correct horse battery staple');
            app(AccountService::class)->grantTemplateRole($this->{$who}, $template);
        }
        $holder = app(RepositoryService::class)->create($institution, 'Riverside Archives', 'en', 'RA');
        $this->file = app(RecordService::class)->create($institution, self::LEVEL.'file', 'Photographs of a mission station', 'en', null, $holder, 'PH-3');
        app(RecordService::class)->describe($this->file, ['scope-and-content' => 'Photographs of Bushman rock art near the station. '
            .'The album, formerly titled "Bushman paintings of the Cederberg", was donated in 1931.'], 'en');
    }

    private function starter(): GuidelinePack
    {
        return app(GuidelinePacks::class)->importStarter($this->officer);
    }

    public function test_the_scanner_flags_a_term_but_not_inside_a_quoted_former_title(): void
    {
        $rules = $this->starter()->rules;
        $hits = app(LanguageScanner::class)->scan('Bushman rock art. The album, formerly titled "Bushman paintings", and a Bushman [sic] label.', $rules);
        $bushman = collect($hits)->filter(fn ($h) => strcasecmp($h['matched'], 'Bushman') === 0);
        $this->assertCount(3, $bushman);
        $this->assertSame([false, true, true], $bushman->pluck('exempt')->values()->all(), 'the institution\'s own use is flagged; the quoted former title and [sic] are not');
        $this->assertSame([null, 'quoted', 'sic'], $bushman->pluck('exempt_reason')->values()->all());
        $this->assertSame([], app(LanguageScanner::class)->scan('<span title="Bushman">art</span>', $rules), 'nothing inside an HTML tag');
    }

    public function test_a_scan_puts_the_term_in_the_queue_once_and_a_rescan_does_not_repeat_it(): void
    {
        $this->starter();
        $this->assertSame(1, app(Review::class)->scan($this->file, $this->officer));
        $this->assertSame(1, app(Review::class)->scan($this->file, $this->officer), 'a rescan replaces the open finding');
        $finding = LanguageFinding::sole();
        $this->assertSame(['scope-and-content', 'en', 'Bushman'], [$finding->field, $finding->language, $finding->matched_text]);
        $this->actingAs($this->officer)->get(route('reparative.index'))->assertOk()->assertSee('Bushman rock art near the station');
    }

    public function test_keeping_as_is_without_a_reason_is_refused(): void
    {
        $this->starter();
        app(Review::class)->scan($this->file, $this->officer);
        $finding = LanguageFinding::sole();
        $this->actingAs($this->officer)->post(route('reparative.decide', $finding), ['decision' => 'keep', 'reason' => ''])->assertSessionHasErrors('reparative');
        $this->assertSame('open', $finding->fresh()->status->notation);
        $this->actingAs($this->officer)->post(route('reparative.decide', $finding), ['decision' => 'keep', 'reason' => 'The community asked for the term to stay in this context.'])
            ->assertRedirect(route('reparative.index'));
        $this->assertSame('kept', $finding->fresh()->status->notation);
        $this->assertSame(0, app(Review::class)->scan($this->file, $this->officer), 'a term kept as is with a reason is not listed again');
    }

    public function test_a_revision_writes_a_new_version_keeps_the_earlier_text_and_records_reviewer_reason_and_rule(): void
    {
        $this->starter();
        app(Review::class)->scan($this->file, $this->officer);
        $finding = LanguageFinding::sole();
        $revised = 'Photographs of San rock art near the station. The album, formerly titled "Bushman paintings of the Cederberg", was donated in 1931.';
        $this->actingAs($this->officer)->post(route('reparative.decide', $finding), ['decision' => 'revise', 'text' => $revised, 'reason' => 'Outdated ethnonym in our own voice.',
            'note' => 'This description was revised in 2026; the earlier wording is kept in its history.'])->assertRedirect(route('reparative.index'));
        $finding->refresh();
        $this->assertSame(['revised', $this->officer->id, 'Outdated ethnonym in our own voice.'], [$finding->status->notation, $finding->decided_by_id, $finding->reason]);
        $this->assertSame([$finding->pack_name, $finding->pack_version, $finding->rule_key], [$finding->rule->pack->name, $finding->rule->pack->version, $finding->rule->rule_key]);
        $this->assertNotNull($finding->version_before);
        $this->assertGreaterThan($finding->version_before, $finding->version_after);
        $before = EntityVersion::where(['subject_table' => 'record_resources', 'subject_id' => $this->file->id, 'version_number' => $finding->version_before])->sole();
        $this->assertStringContainsString('Bushman rock art', json_encode($before->snapshot, JSON_UNESCAPED_UNICODE), 'the earlier text stays retrievable');
        $this->file->refresh();
        $this->assertSame($revised, $this->file->described('scope-and-content', ['en']));
        $this->assertStringContainsString('revised in 2026', (string) $this->file->described('note', ['en']));
        $graph = json_encode((new JsonLd(new ExportView($this->officer, true)))->record($this->file), JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('prov:wasRevisionOf', $graph);
        $this->assertStringContainsString('#version-'.$finding->version_before, $graph);
        $this->assertStringNotContainsString('Officer', $graph, 'the reviewer stays staff-side');
    }

    public function test_a_micropasts_pack_exports_as_it_was_imported_in_json_and_through_csv(): void
    {
        $original = json_decode(file_get_contents(resource_path(GuidelinePacks::STARTER)), true);
        $pack = $this->starter();
        $exported = app(GuidelinePacks::class)->toArray($pack);
        foreach (['name', 'version', 'description', 'license'] as $key) {
            $this->assertSame($original[$key], $exported[$key]);
        }
        $norm = fn (array $r) => ['id' => $r['id'], 'term' => $r['term'], 'pattern' => $r['pattern'] ?? $r['term'], 'isRegex' => (bool) ($r['isRegex'] ?? false), 'category' => $r['category'],
            'severity' => $r['severity'], 'explanation' => $r['explanation'] ?? '', 'alternatives' => $r['alternatives'] ?? [], 'citation' => $r['citation'] ?? '',
            'exemptInQuotes' => ($r['exemptInQuotes'] ?? true) !== false, 'exemptContexts' => $r['exemptContexts'] ?? []];
        $this->assertSame(array_map($norm, $original['rules']), array_map($norm, $exported['rules']));
        $this->assertSame($original['categories'], array_intersect_key($exported['categories'], $original['categories']));
        $again = app(GuidelinePacks::class)->import(app(GuidelinePacks::class)->toCsv($pack), 'csv', $this->officer);
        $this->assertSame(array_map(fn ($r) => array_diff_key($norm($r), ['exemptContexts' => 1]), $exported['rules']),
            array_map(fn ($r) => array_diff_key($norm($r), ['exemptContexts' => 1]), app(GuidelinePacks::class)->toArray($again)['rules']));
    }

    public function test_a_pack_with_a_broken_rule_is_refused_whole_and_only_an_administrator_adds_packs(): void
    {
        $bad = json_encode(['name' => 'Local', 'version' => '1', 'rules' => [['id' => 'a', 'term' => 'kaffir', 'severity' => 'high'], ['id' => 'b', 'pattern' => '(unclosed', 'isRegex' => true]]]);
        $this->actingAs($this->editor)->post(route('reparative.packs.import'), ['file' => UploadedFile::fake()->createWithContent('local.json', $bad)])->assertForbidden();
        $this->actingAs($this->officer)->post(route('reparative.packs.import'), ['file' => UploadedFile::fake()->createWithContent('local.json', $bad)])->assertSessionHasErrors('reparative');
        $this->assertSame(0, GuidelinePack::count());
        $this->actingAs($this->officer)->post(route('reparative.packs.import'), ['starter' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->get(route('reparative.packs.export', [GuidelinePack::sole(), 'json']))->assertOk()->assertJsonPath('rules.0.id', json_decode(file_get_contents(resource_path(GuidelinePacks::STARTER)), true)['rules'][0]['id']);
    }

    public function test_with_ai_off_no_model_is_called(): void
    {
        Http::fake();
        $this->starter();
        app(Review::class)->scan($this->file, $this->officer);
        $this->actingAs($this->officer)->get(route('reparative.show', LanguageFinding::sole()))->assertOk()->assertDontSee(__('Ask a model for a suggestion'));
        $this->actingAs($this->officer)->post(route('reparative.suggest', LanguageFinding::sole()))->assertSessionHasErrors('reparative');
        Http::assertNothingSent();
    }
}
