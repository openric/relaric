<?php

// RelaRiC - transfer offer and selection (openric/relaric#64, twin of heratio#1855), on the issue's acceptance
// criteria: a department submits a 10-line manifest; the archive takes on 6, declines 3 with reasons and queries 1; the
// department sees each outcome; declining without a reason is refused; the package holds exactly the 6 selected items;
// a receipt with one missing item cannot be closed without a recorded resolution; ingest makes the offer's one
// accession, with CAAIS source and custodial history from the manifest, descriptions and an AIP; the 3 declined lines
// are in the department's disposal queue. Also: the API with a key bound to the body, a package sent from elsewhere
// checked against its own manifest, and a package naming a path outside itself refused.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Accounts\ApiKeyService;
use App\Description\AccessionService;
use App\Description\InstantiationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\DisposalAction;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\Repository;
use App\Models\TransferBody;
use App\Models\TransferOffer;
use App\Models\User;
use App\Transfers\DirectoryHash;
use App\Transfers\TransferOffers;
use App\Transfers\TransferReceipts;
use App\Transfers\TransferSetup;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class TransferOfferTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private string $dir;

    private Institution $institution;

    private User $admin;

    private User $officer;

    private Repository $holder;

    private TransferBody $body;

    /** @var list<RecordResource> the department's own records, described here */
    private array $records = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/relaric-transfer-test-'.bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);
        config(['workspace.object_store' => $this->dir.'/objects']);
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'National Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Archivist', 'archivist@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        $this->officer = app(AccountService::class)->create($this->institution, 'Records Officer', 'officer@example.org', 'correct horse battery staple');
        $this->holder = app(RepositoryService::class)->create($this->institution, 'National Archives Repository', 'en', 'NAR');
        $setup = app(TransferSetup::class);
        $this->body = $setup->saveBody($this->institution, ['code' => 'DHA', 'name' => 'Department of Home Affairs', 'officers' => [$this->officer->id], 'is_active' => 1], $this->admin);
        $setup->saveDestination($this->institution, ['code' => 'NARSSA', 'name' => 'National Archives of South Africa', 'level' => 'national', 'repository' => $this->holder->id, 'is_active' => 1], $this->admin);
        // The department's registry, described on this installation: lines 1 and 8 to 10 name its records.
        $registry = app(RecordService::class)->create($this->institution, self::LEVEL.'series', 'Home Affairs registry', 'en', null, $this->holder, 'DHA-REG');
        foreach (['DHA/1', 'DHA/8', 'DHA/9', 'DHA/10'] as $ref) {
            $this->records[$ref] = app(RecordService::class)->create($this->institution, self::LEVEL.'file', 'File '.$ref, 'en', $registry, null, $ref);
        }
        $scan = $this->dir.'/minutes.txt';
        file_put_contents($scan, 'Minutes of the meeting of 3 May 1994.');
        app(InstantiationService::class)->upload($this->records['DHA/1'], $scan, 'minutes.txt', 'en', null, null, 'online', $this->admin);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
        parent::tearDown();
    }

    private function manifest(): array
    {
        $lines = [];
        for ($n = 1; $n <= 10; $n++) {
            $lines[] = ['reference' => 'DHA/'.$n, 'title' => 'Registry file '.$n, 'dates' => '1990-1994', 'extent' => '1 box', 'schedule_code' => 'A'.$n,
                'access_restrictions' => $n === 2 ? 'Closed until 2030' : '', 'record_id' => isset($this->records['DHA/'.$n]) ? $this->records['DHA/'.$n]->id : ''];
        }

        return ['body' => $this->body, 'title' => 'Registry files 1990-1994', 'custodial_history' => 'Kept by the registry of the Department of Home Affairs since 1990.',
            'rights_statement' => 'Public records under the National Archives Act.', 'disposal_authority' => 'DA 12/2020', 'lines' => $lines];
    }

    /** Lines 1-6 taken on, 7 queried, 8-10 declined: the issue's 6, 1 and 3. */
    private function decide(TransferOffer $offer): void
    {
        $offers = app(TransferOffers::class);
        foreach ($offer->lines as $line) {
            $offers->decideLine($line, match (true) {
                $line->line_no <= 6 => ['decision' => 'take'],
                $line->line_no === 7 => ['decision' => 'query', 'reason_note' => 'Is this the original or a copy?'],
                default => ['decision' => 'decline', 'reason' => $line->line_no === 10 ? 'other' : 'duplicate', 'reason_note' => $line->line_no === 10 ? 'Ephemera' : null],
            }, $this->admin);
        }
    }

    public function test_offer_selection_transfer_receipt_and_ingest(): void
    {
        $offers = app(TransferOffers::class);
        $receipts = app(TransferReceipts::class);

        // The records officer submits the offer from the portal; the archive's staff do the rest.
        $this->actingAs($this->officer)->get(route('transfers.create'))->assertOk()->assertSee('Department of Home Affairs');
        $offer = $offers->submit($this->institution, $this->manifest(), $this->officer);
        $this->assertSame(['TRF-'.now()->format('Y').'-0001', 'submitted', 10], [$offer->reference, $offer->state(), $offer->lines()->count()]);
        $this->assertSame('submitted', $offer->accession->intakeStatus->notation, 'the offer is an accession in intake from the start');
        $this->assertSame('Department of Home Affairs', app(AccessionService::class)->donors($offer->accession)->sole()->described('agent-authorised-name', ['en']));
        // The department sees no decisions before the selection is sent, and may not decide itself.
        $this->actingAs($this->officer)->get(route('transfers.show', $offer))->assertOk()->assertSee('The archive is deciding what it takes on.');
        $this->assertThrows(fn () => $offers->decideLine($offer->lines[0], ['decision' => 'take'], $this->officer), ValidationException::class);

        // Declining without a reason is refused; so is sending a selection with a line undecided.
        $this->assertThrows(fn () => $offers->decideLine($offer->lines[7], ['decision' => 'decline'], $this->admin), ValidationException::class, 'A reason is required');
        $this->decide($offer);
        $this->assertSame([6, 1, 3], [$offer->lines()->whereHas('decision', fn ($q) => $q->where('notation', 'take'))->count(),
            $offer->lines()->whereHas('decision', fn ($q) => $q->where('notation', 'query'))->count(), $offer->lines()->whereHas('decision', fn ($q) => $q->where('notation', 'decline'))->count()]);
        $offers->sendDecision($offer, $this->admin);
        $offer->refresh();
        $this->assertSame(['decided', 'accepted'], [$offer->state(), $offer->accession->fresh()->intakeStatus->notation]);

        // The department sees every outcome, in Heratio's decision format.
        $decision = $this->actingAs($this->officer)->getJson(route('transfers.decision', $offer))->assertOk()->json();
        $this->assertSame('heratio-transfer-decision/1', $decision['format']);
        $this->assertSame(['take', 'take', 'take', 'take', 'take', 'take', 'query', 'decline', 'decline', 'decline'], array_column($decision['lines'], 'decision'));
        $this->assertSame(['duplicate', 'duplicate', 'other'], array_column(array_slice($decision['lines'], 7), 'reason'));
        // The 3 declined lines are in the department's disposal queue, for review.
        foreach (['DHA/8', 'DHA/9', 'DHA/10'] as $ref) {
            $this->assertSame('review', DisposalAction::where('record_resource_id', $this->records[$ref]->id)->sole()->action->notation);
        }
        // The department answers the query; the archive then declines that line too.
        $this->actingAs($this->officer)->post(route('transfers.answer', [$offer, $offer->lines[6]]), ['answer' => 'A copy; the original was lost.'])->assertRedirect();
        $offers->decideLine($offer->lines()->where('line_no', 7)->first(), ['decision' => 'decline', 'reason' => 'low_value'], $this->admin);

        // The package holds exactly the 6 lines taken on, the master file of the record line 1 names among them.
        $receipts->package($offer->fresh(), $this->officer);
        $offer->refresh();
        $work = $this->dir.'/check';
        mkdir($work);
        copy(app(TransferReceipts::class)->packageFile($offer), $this->dir.'/built.tar.gz');
        (new \PharData($this->dir.'/built.tar.gz'))->extractTo($work);
        $this->assertSame(['DHA_1', 'DHA_2', 'DHA_3', 'DHA_4', 'DHA_5', 'DHA_6'], array_map('basename', glob($work.'/*/items/*', GLOB_ONLYDIR)));
        $this->assertFileExists(glob($work.'/*/items/DHA_1/files/minutes.txt')[0]);
        $this->assertSame('heratio-transfer-package/1', json_decode(file_get_contents(glob($work.'/*/manifest.json')[0]), true)['format']);
        $receipts->markTransmitted($offer, $this->officer);

        // What arrives lacks line 3: the receipt cannot be closed until that is resolved.
        $root = glob($work.'/*', GLOB_ONLYDIR)[0];
        exec('rm -rf '.escapeshellarg($root.'/items/DHA_3'));
        $sent = $this->dir.'/sent.tar';
        (new \PharData($sent))->buildFromDirectory($work);
        $this->actingAs($this->admin)->post(route('transfers.receive', $offer), ['package' => new UploadedFile($sent, 'sent.tar', null, null, true)])->assertRedirect();
        $issue = $offer->issues()->sole();
        $this->assertSame(['DHA/3', 'missing'], [$issue->reference, $issue->kind->notation]);
        $this->assertThrows(fn () => $receipts->closeReceipt($offer->fresh(), $this->admin), ValidationException::class, 'unresolved');
        $receipts->resolveIssue($issue, 'The department reports the box was destroyed by water damage in 2019.', $this->admin);
        $receipts->closeReceipt($offer->fresh(), $this->admin);

        // Ingest: the offer's one accession, CAAIS from the manifest, a description per item received, and an AIP.
        $receipts->ingest($offer->fresh(), $this->admin);
        $offer->refresh();
        $accession = $offer->accession;
        $this->assertSame('ingested', $offer->state());
        $this->assertSame('Kept by the registry of the Department of Home Affairs since 1990.', $accession->described('accession-archival-history', ['en']));
        $this->assertSame('Department of Home Affairs', $accession->described('accession-source-of-acquisition', ['en']));
        $this->assertSame(['physical-transfer', 'legal-transfer'], $accession->events()->with('eventType')->get()->map(fn ($e) => $e->eventType->notation)->all());
        $made = app(AccessionService::class)->describedRecords($accession);
        $this->assertCount(6, $made, 'the transfer and the 5 items received');
        $this->assertSame(['DHA/1', 'DHA/2', 'DHA/4', 'DHA/5', 'DHA/6'], $offer->lines()->whereNotNull('record_resource_id')->orderBy('line_no')->pluck('reference')->all());
        $this->assertSame(1, $offer->lines()->where('line_no', 1)->first()->record->instantiations()->count(), 'the received file became the item\'s instantiation');
        $this->assertNotNull($offer->package_id, 'an AIP was built');
        $this->actingAs($this->admin)->get(route('transfers.report'))->assertOk()->assertSee('6 of 10 decided lines taken on');
    }

    public function test_api_submits_with_the_body_key_and_a_package_from_elsewhere_is_checked_against_its_manifest(): void
    {
        [$key, $secret] = app(ApiKeyService::class)->issue($this->admin, 'Home Affairs registry system', ['read', 'write'], null, null, $this->admin);
        $this->body->update(['api_key_id' => $key->id]);
        $api = 'https://archives.example.org/api/ric/v1/transfer/offers';
        $doc = ['format' => 'heratio-transfer-manifest/1', 'body' => 'DHA', 'destination' => 'NARSSA', 'reference' => 'DHA-2026-17', 'title' => 'Two files',
            'lines' => [['reference' => 'X/1', 'title' => 'First'], ['reference' => 'X/2', 'title' => 'Second']]];
        $this->postJson($api, ['format' => 'heratio-transfer-manifest/2'] + $doc, ['Authorization' => "Bearer $secret"])->assertStatus(422);
        $this->postJson($api, ['body' => 'NOPE'] + $doc, ['Authorization' => "Bearer $secret"])->assertForbidden();
        $made = $this->postJson($api, $doc, ['Authorization' => "Bearer $secret"])->assertCreated()->json();
        $this->assertSame(['heratio-transfer-decision/1', 'DHA-2026-17', 'submitted', null], [$made['format'], $made['external_reference'], $made['status'], $made['lines'][0]['decision']]);
        $this->getJson($api, ['Authorization' => "Bearer $secret"])->assertOk()->assertJsonPath('offers.0.reference', $made['reference']);

        $offer = TransferOffer::where('reference', $made['reference'])->sole();
        foreach ($offer->lines as $line) {
            app(TransferOffers::class)->decideLine($line, ['decision' => 'take'], $this->admin);
        }
        app(TransferOffers::class)->sendDecision($offer, $this->admin);
        $this->getJson("$api/{$offer->reference}", ['Authorization' => "Bearer $secret"])->assertOk()->assertJsonPath('lines.1.decision', 'take');

        // The department's own system sends a zip in Heratio's layout; item X/2 was changed after its manifest was written.
        $root = $this->dir.'/pkg/'.$offer->reference;
        $items = [];
        foreach (['X/1' => 'first', 'X/2' => 'second'] as $ref => $text) {
            $folder = $root.'/items/'.DirectoryHash::safeName($ref);
            mkdir($folder.'/files', 0700, true);
            file_put_contents($folder.'/files/'.$text.'.txt', $text);
            $items[] = ['reference' => $ref, 'path' => 'items/'.DirectoryHash::safeName($ref), 'sha256' => DirectoryHash::of($folder)];
        }
        file_put_contents($root.'/manifest.json', json_encode(['format' => 'heratio-transfer-package/1', 'items' => $items]));
        file_put_contents($root.'/items/X_2/files/second.txt', 'changed on the way');
        $zip = $this->dir.'/from-dha.zip';
        $z = new ZipArchive;
        $z->open($zip, ZipArchive::CREATE);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir.'/pkg', \FilesystemIterator::SKIP_DOTS)) as $f) {
            $z->addFile($f->getPathname(), substr($f->getPathname(), strlen($this->dir.'/pkg/')));
        }
        $z->close();
        $issues = app(TransferReceipts::class)->receive($offer->fresh(), $zip, 'from-dha.zip', $this->admin);
        $this->assertSame([['X/2', 'checksum']], $issues->map(fn ($i) => [$i->reference, $i->kind->notation])->all());

        // A package naming a path outside itself is refused before anything is unpacked.
        $evil = $this->dir.'/evil.zip';
        $z = new ZipArchive;
        $z->open($evil, ZipArchive::CREATE);
        $z->addFromString('../../escaped.txt', 'out');
        $z->close();
        $this->assertThrows(fn () => app(TransferReceipts::class)->receive($offer->fresh(), $evil, 'evil.zip', $this->admin), ValidationException::class, 'outside itself');
        $this->assertFileDoesNotExist(dirname(sys_get_temp_dir()).'/escaped.txt');

        // An officer of another body sees none of this.
        $other = app(AccountService::class)->create($this->institution, 'Other officer', 'other@example.org', 'correct horse battery staple');
        app(TransferSetup::class)->saveBody($this->institution, ['code' => 'DOJ', 'name' => 'Department of Justice', 'officers' => [$other->id], 'is_active' => 1], $this->admin);
        $this->actingAs($other)->get(route('transfers.show', $offer))->assertNotFound();
        $this->actingAs($other)->get(route('transfers.index'))->assertOk()->assertDontSee($offer->reference);
    }
}
