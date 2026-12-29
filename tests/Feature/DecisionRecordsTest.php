<?php

// RelaRiC - decision records (openric/relaric#60), on the issue's acceptance criteria: a test decision system posts
// approvals, refusals, failures and an undecided request, and each is stored, chained and classified while an
// unclassified outcome is refused; the review bundle of one refused request verifies offline, with the verifier it
// carries run as its own process, and holds every item; and disposal of a record under legal hold is refused. Also the
// record's RiC-O with PROV-O against its shapes, handover as an accession, and who may see any of it.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Accounts\ApiKeyService;
use App\Decisions\DecisionCapture;
use App\Decisions\DecisionLinkedData;
use App\Models\DecisionHold;
use App\Models\DecisionRecord;
use App\Models\DecisionRequest;
use App\Models\DecisionSystem;
use App\Models\Institution;
use App\Models\User;
use App\Retention\RetentionService;
use App\Vocabulary\SkosImporter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;
use ZipArchive;

class DecisionRecordsTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://archives.example.org/api/ric/v1/decision-records';

    private Institution $institution;

    private User $manager;

    private DecisionSystem $system;

    private string $secret;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        config(['workspace.modules' => 'decisions']);
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->dir = sys_get_temp_dir().'/relaric-decisions-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $accounts = app(AccountService::class);
        $this->manager = $accounts->create($this->institution, 'Records Manager', 'manager@example.org', 'correct horse battery staple');
        $accounts->grantTemplateRole($this->manager, 'administrator');
        $retention = app(RetentionService::class);
        $schedule = $retention->saveSchedule($this->institution, ['reference' => 'RS-9', 'title' => 'Licensing records', 'authority' => 'Records disposal authority 9'], null, $this->manager);
        $class = $retention->saveClass($schedule, ['reference' => '9.1', 'title' => 'Licence decisions', 'retention_years' => 5, 'trigger' => 'creation-end', 'action' => 'destroy'], null, $this->manager);
        $this->system = DecisionSystem::create(['institution_id' => $this->institution->id, 'code' => 'LIC', 'name' => 'Liquor licence screening', 'operator_name' => 'Provincial Liquor Board',
            'authority' => 'Liquor Act 59 of 2003, s.12, delegation 4/2025', 'decision_period_days' => 30, 'disposal_class_id' => $class->id]);
        [, $this->secret] = app(ApiKeyService::class)->issue($this->manager, 'Liquor board screening system', ['read', 'write'], null, null, $this->manager);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
        parent::tearDown();
    }

    private function decision(string $ref, string $class, array $more = []): array
    {
        return array_replace_recursive(['system' => 'LIC', 'request_ref' => $ref, 'subject_ref' => 'person-'.$ref, 'decided_at' => '2026-12-20T10:00:00Z',
            'received_at' => '2026-12-19T08:00:00Z', 'outcome' => ['class' => $class, 'code' => 'R-'.$ref, 'summary' => 'Outcome '.$class],
            'inputs' => [['name' => 'application form', 'sha256' => str_repeat('a', 64), 'pointer' => 'dms://forms/'.$ref], ['name' => 'premises zone', 'value' => 'residential']],
            'versions' => ['ruleset' => 'rules-2026.4', 'model' => 'risk-model 3.1', 'configuration' => 'cfg-17'],
            'trace' => [['step' => 'zoning', 'result' => 'residential'], ['step' => 'score', 'result' => 0.82]],
            'human_step' => ['involved' => false, 'statement' => 'No person reviewed this decision before it was sent.'],
            'reasons' => ['sent' => true, 'text' => 'Your premises are in a residential zone.', 'sent_at' => '2026-12-20T10:05:00Z', 'channel' => 'email']], $more);
    }

    private function api(string $path, array $body)
    {
        return $this->postJson(self::API.$path, $body, ['Authorization' => "Bearer $this->secret"]);
    }

    /** Unpack a review bundle and run the verifier it carries, as its own process. */
    private function verifyBundle(string $zip): array
    {
        $to = $this->dir.'/b'.bin2hex(random_bytes(3));
        $archive = new ZipArchive;
        $this->assertTrue($archive->open($zip));
        $archive->extractTo($to);
        $archive->close();
        exec('cd '.escapeshellarg($to).' && '.escapeshellarg(PHP_BINARY).' verify.php 2>&1', $out, $code);

        return [$code, implode("\n", $out), $to];
    }

    private function bundle(DecisionRequest $request): string
    {
        $response = $this->actingAs($this->manager)->get(route('decisions.bundle', $request))->assertOk()->assertHeader('Content-Type', 'application/zip');
        file_put_contents($path = $this->dir.'/bundle-'.bin2hex(random_bytes(3)).'.zip', $response->streamedContent());

        return $path;
    }

    public function test_decisions_are_stored_chained_and_classified_and_an_unclassified_outcome_is_refused(): void
    {
        $this->api('/requests', ['system' => 'LIC', 'request_ref' => 'A-1', 'subject_ref' => 'person-A-1', 'received_at' => '2026-12-19T08:00:00Z'])->assertCreated()
            ->assertJsonPath('receipt.payload.event', 'intake');
        $this->api('/requests', ['system' => 'LIC', 'request_ref' => 'A-1', 'subject_ref' => 'person-A-1'])->assertOk()->assertJsonPath('created', false);
        $this->api('/decisions', $this->decision('A-1', 'approved', ['human_step' => ['involved' => true, 'role' => 'licensing officer', 'action' => 'confirmed', 'statement' => null]]))->assertCreated();
        $refused = $this->api('/decisions', $this->decision('R-1', 'refused'))->assertCreated()->assertJsonPath('receipt.payload.outcome_kind', 'merits')->json();
        $this->api('/decisions', $this->decision('F-1', 'system_failure'))->assertCreated()->assertJsonPath('receipt.payload.outcome_kind', 'failure');
        // Undecided: received long ago, never decided.
        $this->api('/requests', ['system' => 'LIC', 'request_ref' => 'U-1', 'subject_ref' => 'person-U-1', 'received_at' => '2026-10-01T08:00:00Z'])->assertCreated();

        $this->api('/decisions', $this->decision('X-1', 'declined'))->assertStatus(422)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Unclassified outcome'));
        $this->api('/decisions', $this->decision('X-2', 'refused', ['human_step' => ['statement' => null]]))->assertStatus(422);
        $this->api('/decisions', $this->decision('R-1', 'approved'))->assertStatus(409);
        $this->api('/decisions', $this->decision('X-3', 'refused', ['system' => 'NOPE']))->assertStatus(422);
        $this->assertFalse(DecisionRequest::where('request_ref', 'like', 'X-%')->exists(), 'nothing refused is kept');

        $this->assertSame(4, DecisionRequest::count());
        $this->assertSame(['approved', 'refused', 'system_failure'], DecisionRecord::with('outcomeClass')->get()->map(fn ($r) => $r->outcomeClass->notation)->sort()->values()->all());
        $record = DecisionRecord::findOrFail($refused['record']['uuid']);
        $this->assertSame(DecisionCapture::hash($record->captured()), $record->content_sha256);
        $this->assertSame('2031-12-20', $record->retention_until->toDateString(), 'five years from the decision, by the disposal class');
        $this->assertSame(['intact' => true, 'receipts' => 7, 'problem' => null], app(DecisionCapture::class)->verify());
        $this->artisan('relaric:decisions:verify')->assertSuccessful();
        // A receipt cannot be changed.
        $this->assertThrows(fn () => DB::transaction(fn () => DB::table('decision_receipts')->where('seq', 1)->update(['event' => 'other'])), QueryException::class);

        // A system bound to another key refuses this one.
        [$other] = app(ApiKeyService::class)->issue($this->manager, 'Another system', ['write'], null, null, $this->manager);
        $this->system->update(['api_key_id' => $other->id]);
        $this->api('/decisions', $this->decision('B-1', 'approved'))->assertForbidden();

        // The reports.
        $this->actingAs($this->manager)->get(route('decisions.index'))->assertOk()->assertSee('U-1')->assertSee('Refused on the merits')
            ->assertSeeInOrder([__('System failures'), '1'])->assertSeeInOrder([__('Requests not decided within the period allowed'), '1']);
        $this->getJson(self::API.'/requests/LIC/R-1', ['Authorization' => "Bearer $this->secret"])->assertForbidden();
    }

    public function test_the_review_bundle_of_a_refused_request_verifies_offline_and_holds_every_item(): void
    {
        $this->api('/decisions', $this->decision('R-1', 'refused'))->assertCreated();
        $request = DecisionRequest::where('request_ref', 'R-1')->sole();
        [$code, $out, $dir] = $this->verifyBundle($this->bundle($request));
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('RESULT: VERIFIED', $out);
        $folder = "$dir/decisions/LIC-R-1";
        $record = json_decode(file_get_contents("$folder/decision-record.json"), true);
        $this->assertSame(['refused', 'merits'], [$record['outcome']['class'], $record['outcome']['kind']]);
        $this->assertSame(['rules-2026.4', 'risk-model 3.1', 'cfg-17'], array_values($record['versions']));
        $this->assertSame('Liquor Act 59 of 2003, s.12, delegation 4/2025', $record['authority']);
        $this->assertFalse($record['human_step']['involved']);
        $this->assertSame('Your premises are in a residential zone.', $record['reasons']['text']);
        $this->assertSame(str_repeat('a', 64), $record['inputs'][0]['sha256']);
        $this->assertSame(['intake', 'decision'], array_column(array_column(json_decode(file_get_contents("$folder/receipts.json"), true), 'payload'), 'event'));
        foreach (['request.json', 'summary.md', 'linked-data.jsonld'] as $file) {
            $this->assertFileExists("$folder/$file");
        }
        $this->assertStringContainsString('No person took part. Statement from the system: No person reviewed this decision', file_get_contents("$folder/summary.md"));
        foreach (['public-key.json', 'manifest.json', 'README.md', 'lib/JcsEncoder.php'] as $file) {
            $this->assertFileExists("$dir/$file");
        }

        // One changed character in the record, or in a receipt, and it no longer verifies.
        file_put_contents("$folder/decision-record.json", str_replace('residential zone', 'residential zonE', file_get_contents("$folder/decision-record.json")));
        $manifest = json_decode(file_get_contents("$dir/manifest.json"), true);
        $manifest['files']['decisions/LIC-R-1/decision-record.json'] = hash_file('sha256', "$folder/decision-record.json");
        file_put_contents("$dir/manifest.json", json_encode($manifest));
        exec('cd '.escapeshellarg($dir).' && '.escapeshellarg(PHP_BINARY).' verify.php 2>&1', $tampered, $code);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('FAIL  decision-record.json matches the signed content hash', implode("\n", $tampered));

        // A person's bundle holds each of their requests.
        $this->api('/requests', ['system' => 'LIC', 'request_ref' => 'R-2', 'subject_ref' => 'person-R-1'])->assertCreated();
        $response = $this->actingAs($this->manager)->post(route('decisions.subject-bundle'), ['subject_ref' => 'person-R-1'])->assertOk();
        file_put_contents($zip = "$this->dir/subject.zip", $response->streamedContent());
        [$code, $out, $dir] = $this->verifyBundle($zip);
        $this->assertSame(0, $code, $out);
        $this->assertDirectoryExists("$dir/decisions/LIC-R-2");
        $this->assertStringContainsString('Decision: none recorded', file_get_contents("$dir/decisions/LIC-R-2/summary.md"));
    }

    public function test_disposal_under_a_legal_hold_is_refused(): void
    {
        $this->api('/decisions', $this->decision('R-1', 'refused', ['decided_at' => '2020-01-10T10:00:00Z', 'received_at' => '2020-01-09T08:00:00Z']))->assertCreated();
        $record = DecisionRecord::sole();
        $this->assertTrue($record->retention_until->isPast(), 'its retention has ended');
        $this->actingAs($this->manager)->post(route('decisions.holds.store'), ['scope' => 'subject', 'subject_ref' => 'person-R-1', 'reason' => 'Review application 4411/2026'])->assertRedirect();
        $this->post(route('decisions.dispose', $record), ['reason' => 'Retention ended'])->assertSessionHasErrors('record');
        $this->assertNotNull($record->fresh()->content, 'still there');

        $hold = DecisionHold::sole();
        $this->post(route('decisions.holds.release', $hold), ['reason' => 'Review finalised'])->assertRedirect();
        $this->post(route('decisions.dispose', $record), ['reason' => 'Retention ended'])->assertSessionHasNoErrors();
        $record->refresh();
        $this->assertNull($record->content);
        $this->assertSame(['intake', 'decision', 'disposal'], DB::table('decision_receipts')->orderBy('seq')->pluck('event')->all());
        $this->assertTrue(app(DecisionCapture::class)->verify()['intact']);
        // After disposal the bundle still verifies, and says what became of the record.
        [$code, $out, $dir] = $this->verifyBundle($this->bundle($record->request));
        $this->assertSame(0, $code, $out);
        $this->assertFileDoesNotExist("$dir/decisions/LIC-R-1/decision-record.json");
        $this->assertStringContainsString('was disposed of on', file_get_contents("$dir/decisions/LIC-R-1/summary.md"));
        $this->post(route('decisions.dispose', $record), ['reason' => 'Again'])->assertSessionHasErrors('record');
    }

    public function test_linked_data_conforms_handover_makes_an_accession_and_only_records_managers_see_it(): void
    {
        $this->api('/decisions', $this->decision('R-1', 'refused'))->assertCreated();
        $this->api('/decisions', $this->decision('A-1', 'approved_in_part'))->assertCreated();
        $record = DecisionRecord::whereHas('request', fn ($q) => $q->where('request_ref', 'R-1'))->sole();
        $json = $this->actingAs($this->manager)->get(route('decisions.linked-data', $record))->assertOk()->getContent();
        $validator = (string) (getenv('PYSHACL') ?: 'pyshacl');
        if (Process::run([$validator, '--version'])->successful()) {
            file_put_contents($data = "$this->dir/record.jsonld", $json);
            $result = Process::run([$validator, '-s', DecisionLinkedData::shapes(), '-df', 'json-ld', '-sf', 'turtle', $data]);
            $this->assertSame(0, $result->exitCode(), $result->output());
            $graph = json_decode($json, true);
            unset($graph['@graph'][1]['hdr:humanInvolvement']);
            file_put_contents($data, json_encode($graph));
            $this->assertNotSame(0, Process::run([$validator, '-s', DecisionLinkedData::shapes(), '-df', 'json-ld', '-sf', 'turtle', $data])->exitCode(), 'a decision must state human involvement');
        } elseif (getenv('SHACL_REQUIRED')) {
            $this->fail("pySHACL ($validator) is not installed, and CI requires it");
        }

        $this->post(route('decisions.handover.store'), ['system' => $this->system->id, 'from' => '2026-12-01', 'to' => '2026-12-31',
            'rights' => 'Closed for 20 years under PAIA s.34', 'preservation' => 'Keep as JSON with its receipts'])->assertRedirect();
        $this->assertSame(2, DecisionRequest::whereNotNull('accession_id')->count());
        $accession = DecisionRequest::first()->accession;
        $this->assertStringContainsString('Decision records: Liquor licence screening', (string) $accession->describedIn('accession-title', 'en'));
        $this->post(route('decisions.handover.store'), ['system' => $this->system->id, 'from' => '2026-12-01', 'to' => '2026-12-31',
            'rights' => 'x', 'preservation' => 'y'])->assertSessionHasErrors('from');

        // Records management is for who may delete descriptions (ADR 0015); an account without that may not see them.
        $reader = app(AccountService::class)->create($this->institution, 'Reader', 'reader@example.org', 'correct horse battery staple');
        $this->actingAs($reader)->get(route('decisions.index'))->assertForbidden();
        $this->get(route('decisions.show', $record->request))->assertForbidden();
        $this->actingAs($this->manager)->get(route('decisions.show', $record->request))->assertOk()->assertSee('Your premises are in a residential zone.');
        $this->get(route('decisions.systems'))->assertOk()->assertSee('Liquor licence screening');
        $this->get(route('decisions.holds'))->assertOk();
        config(['workspace.modules' => '']);
        $this->get(route('decisions.index'))->assertNotFound();
        $this->api('/decisions', $this->decision('A-9', 'approved'))->assertNotFound();
    }
}
