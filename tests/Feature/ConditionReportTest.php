<?php

// OpenRiC Workspace - condition reports: made, corrected, removed, with damage and photographs; kept from everyone but the staff who may change the record; and what is due or at risk (openric/workspace#20, ADR 0030).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\ConditionReports;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\ConditionReport;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use App\Support\Vocab;
use App\Vocabulary\SkosImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ConditionReportTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://archives.example.org';

    private User $editor;

    private User $researcher;

    private RecordResource $record;

    private string $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => self::SITE]);
        app(RoleService::class)->seedDefaults($institution);
        $accounts = app(AccountService::class);
        $this->editor = $accounts->create($institution, 'Editor', 'editor@example.org', 'correct horse battery staple');
        $accounts->grantTemplateRole($this->editor, 'editor');
        $this->researcher = $accounts->create($institution, 'Researcher', 'researcher@example.org', 'correct horse battery staple');
        $this->store = sys_get_temp_dir().'/workspace-objects-'.bin2hex(random_bytes(6));
        config(['workspace.object_store' => $this->store]);
        $holder = app(RepositoryService::class)->create($institution, 'Riverside Archives', 'en', 'RA');
        $this->actingAs($this->editor);
        $this->record = app(RecordService::class)->create($institution, Vocab::BASE.'level-of-description/fonds', 'Minute books', 'en', null, $holder, 'MB', $this->editor);
        foreach ([$holder, $this->record] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', config('workspace.timezone')));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->store)) {
            exec('rm -rf '.escapeshellarg($this->store));
        }
        parent::tearDown();
    }

    private function examine(array $fields = []): ConditionReport
    {
        $before = ConditionReport::pluck('id');
        $this->actingAs($this->editor)->post("/records/{$this->record->id}/condition", [...['examined_on' => '2026-12-01', 'examiner' => 'P. Naidoo', 'grade' => 'poor', 'context' => 'routine',
            'priority' => 'high', 'next_check_on' => '2026-12-20', 'summary' => 'Spine loose, first gathering detached.'], ...$fields])->assertSessionHasNoErrors()->assertRedirect();

        return ConditionReport::whereNotIn('id', $before)->sole();
    }

    public function test_a_report_is_kept_with_its_damage_and_photographs_and_an_earlier_one_stays(): void
    {
        $page = "/records/{$this->record->id}/condition";
        $this->get("/records/{$this->record->id}")->assertOk()->assertSee('No condition report yet.');
        $first = $this->examine(['examined_on' => '2025-11-03', 'grade' => 'fair', 'next_check_on' => null, 'summary' => 'Sound.']);
        $second = $this->examine();
        $this->assertStringStartsWith(self::SITE.'/condition-report/', $second->iri);
        $this->get($page)->assertOk()->assertSeeInOrder(['2026-12-01', 'Poor', '2025-11-03', 'Fair'])->assertDontSee('@include');
        $this->get("/records/{$this->record->id}")->assertOk()->assertSee('examined on 2026-12-01 by P. Naidoo');

        $this->post("$page/{$second->id}/damage", ['type' => 'binding', 'severity' => 'severe', 'location' => 'spine', 'treatment_required' => '1', 'treatment_notes' => 'Resew'])->assertSessionHasNoErrors();
        $this->post("$page/{$second->id}/photographs", ['photo' => UploadedFile::fake()->image('spine.jpg', 60, 40), 'type' => 'damage', 'caption' => 'The spine, split at the head'])->assertSessionHasNoErrors();
        $photo = $second->photos()->sole();
        $this->get("$page/{$second->id}")->assertOk()->assertSee('Damaged binding')->assertSee('Severe')->assertSee('Resew')->assertSee('alt="The spine, split at the head"', false);
        $this->get("$page/{$second->id}/photographs/{$photo->id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // A mistake is corrected in place, and the audit log keeps it; the earlier report is as it was.
        $this->post("$page/{$second->id}", ['examined_on' => '2026-12-01', 'examiner' => 'P. Naidoo', 'grade' => 'unacceptable'])->assertSessionHasNoErrors();
        $this->assertSame('unacceptable', $second->refresh()->grade->notation);
        $this->assertSame(['fair', 'Sound.'], [$first->refresh()->grade->notation, $first->summary]);
        $this->assertDatabaseHas('audit_log', ['subject_table' => 'condition_reports', 'subject_id' => $second->id]);

        $this->post("$page/{$second->id}/damage/{$second->damages()->sole()->id}/remove")->assertRedirect();
        $this->post("$page/{$second->id}/photographs/{$photo->id}/remove")->assertRedirect();
        $this->post("$page/{$second->id}/remove")->assertRedirect();
        $this->assertNotNull($second->refresh()->deleted_at);
        $this->get("$page/{$second->id}")->assertNotFound();
        $this->get($page)->assertOk()->assertSee('2025-11-03')->assertDontSee('2026-12-01');
    }

    public function test_only_staff_who_may_change_the_record_see_a_report(): void
    {
        $report = $this->examine(['summary' => 'Kept in the unlocked cabinet.']);
        $page = "/records/{$this->record->id}/condition";
        $this->actingAs($this->researcher);
        foreach ([$page, "$page/{$report->id}", '/condition'] as $address) {
            $this->get($address)->assertForbidden();
        }
        $this->post($page, ['examined_on' => '2026-12-01', 'examiner' => 'X', 'grade' => 'good'])->assertForbidden();
        $this->get("/records/{$this->record->id}")->assertOk()->assertDontSee('condition-report')->assertDontSee('Make a condition report');

        $other = Institution::create(['name' => 'Elsewhere', 'base_iri' => 'https://elsewhere.example.org']);
        app(RoleService::class)->seedDefaults($other);
        $stranger = app(AccountService::class)->create($other, 'Stranger', 'stranger@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($stranger, 'editor');
        $this->actingAs($stranger)->get("$page/{$report->id}")->assertNotFound();
        $this->actingAs($stranger)->get('/condition')->assertOk()->assertDontSee('Minute books');

        // Nor the public, on its page or through the API.
        auth()->logout();
        $this->get($page)->assertRedirect();
        $this->get(self::SITE."/discover/records/{$this->record->id}")->assertOk()->assertDontSee('unlocked cabinet')->assertDontSee('condition-report');
        $json = $this->getJson(self::SITE."/api/ric/v1/records/{$this->record->id}")->assertOk()->getContent();
        $this->assertStringNotContainsString('unlocked cabinet', $json);
        $this->assertStringNotContainsString('condition-report', $json);
    }

    public function test_a_report_is_refused_with_a_reason(): void
    {
        $page = "/records/{$this->record->id}/condition";
        $good = ['examined_on' => '2026-12-01', 'examiner' => 'P. Naidoo', 'grade' => 'good'];
        foreach ([[['examined_on' => '2026-12-15'], 'in the future'], [['next_check_on' => '2026-12-01'], 'after the examination'], [['examined_on' => '1 Dec'], 'YYYY-MM-DD'],
            [['grade' => 'splendid'], 'not in the list'], [['instantiation' => '0197c000-0000-7000-8000-000000000000'], 'one of this record']] as [$wrong, $reason]) {
            $this->actingAs($this->editor)->from($page)->post($page, [...$good, ...$wrong])->assertRedirect($page)->assertSessionHasErrors('condition');
            $this->assertStringContainsString($reason, session('errors')->first('condition'));
        }
        $this->post($page, ['examined_on' => '2026-12-01', 'grade' => 'good'])->assertSessionHasErrors('examiner');
        $this->assertSame(0, ConditionReport::count());
        $report = $this->examine();
        $this->post("$page/{$report->id}/photographs", ['photo' => UploadedFile::fake()->createWithContent('notes.jpg', 'plain words'), 'type' => 'damage', 'caption' => 'Not a picture'])->assertSessionHasErrors('condition');
        $this->assertSame(0, $report->photos()->count());
    }

    public function test_what_is_due_and_what_is_at_risk_follow_the_last_report(): void
    {
        $this->examine(['examined_on' => '2026-06-01', 'next_check_on' => '2026-12-01']);
        $this->get('/condition')->assertOk()->assertSee('Minute books')->assertSee('(overdue)');
        $this->get('/condition?show=risk')->assertOk()->assertSee('Minute books');

        // Examined again and found good, with a check a year on: no longer due, no longer at risk.
        $this->examine(['examined_on' => '2026-12-10', 'grade' => 'good', 'next_check_on' => '2027-12-10']);
        $this->get('/condition')->assertOk()->assertSee('Nothing is due for a check.')->assertDontSee('Minute books');
        $this->get('/condition?show=risk')->assertOk()->assertSee('Nothing was found at risk.');
        $this->assertCount(1, app(ConditionReports::class)->standing($this->editor, '2027-12-31'));
        $this->get('/condition?within=366')->assertOk()->assertSee('Minute books')->assertDontSee('(overdue)');
    }
}
