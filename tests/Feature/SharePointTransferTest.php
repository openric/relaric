<?php

// RelaRiC - transfer from SharePoint (openric/relaric#76), against a faked Microsoft Graph: a folder with a subfolder is
// offered as a manifest of its 3 files with no file copied; the archive takes on 2 and declines 1; packaging copies
// only the 2 taken on, each checked against SharePoint's size and QuickXorHash; ingest makes the accession and offers
// SharePoint's description column to the item's description as a proposal. Also: a file changed in SharePoint since it
// was offered is refused, a download sent to a host that is not Microsoft's is refused, and the secret stays hidden.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\RepositoryService;
use App\Models\Institution;
use App\Models\Proposal;
use App\Models\SharePointConnection;
use App\Models\TransferBody;
use App\Models\TransferOffer;
use App\Models\User;
use App\Transfers\QuickXorHash;
use App\Transfers\SharePoint;
use App\Transfers\TransferOffers;
use App\Transfers\TransferReceipts;
use App\Transfers\TransferSetup;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SharePointTransferTest extends TestCase
{
    use RefreshDatabase;

    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    private string $dir;

    private Institution $institution;

    private User $admin;

    private TransferBody $body;

    private SharePointConnection $connection;

    /** @var array<string, string> item id => the bytes SharePoint holds now */
    private array $files = ['item-1' => "Minutes of the registry committee, 3 May 2019.\n", 'item-2' => "Letter to the Director-General.\n", 'item-3' => "Draft, never sent.\n"];

    /** @var array<string, string> item id => where its content redirects, when it does */
    private array $redirects = ['item-1' => 'https://contoso.sharepoint.com/_layouts/15/download.aspx?item=1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/relaric-sharepoint-test-'.bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);
        config(['workspace.object_store' => $this->dir.'/objects']);
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Provincial Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Archivist', 'archivist@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        $holder = app(RepositoryService::class)->create($this->institution, 'Provincial Archives Repository', 'en', 'PAR');
        $setup = app(TransferSetup::class);
        $this->body = $setup->saveBody($this->institution, ['code' => 'OTP', 'name' => 'Office of the Premier', 'is_active' => 1], $this->admin);
        $setup->saveDestination($this->institution, ['code' => 'PA', 'name' => 'Provincial Archives', 'level' => 'provincial', 'repository' => $holder->id, 'is_active' => 1], $this->admin);
        $this->connection = app(SharePoint::class)->saveConnection($this->institution, ['label' => 'Office of the Premier tenant', 'tenant_id' => 'contoso.onmicrosoft.com',
            'client_id' => '11111111-2222-3333-4444-555555555555', 'client_secret' => 'not-a-real-secret', 'is_active' => 1], $this->admin);
        $this->fakeGraph();
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
        parent::tearDown();
    }

    /** The names Graph gives the three files; a hostile library may name them anything. */
    private array $names = ['item-1' => 'minutes.txt', 'item-2' => 'letter.txt', 'item-3' => 'draft.txt'];

    private function item(string $id, string $name, array $fields = []): array
    {
        return ['id' => $id, 'name' => $name, 'size' => strlen($this->files[$id]), 'file' => ['mimeType' => 'text/plain', 'hashes' => ['quickXorHash' => QuickXorHash::string($this->files[$id])]],
            'fileSystemInfo' => ['createdDateTime' => '2019-05-03T08:00:00Z', 'lastModifiedDateTime' => '2019-05-10T08:00:00Z'], 'listItem' => ['fields' => $fields + ['FileLeafRef' => $name]]];
    }

    private function fakeGraph(): void
    {
        Http::fake(function (Request $request) {
            $url = urldecode($request->url());
            if (str_starts_with($url, 'https://login.microsoftonline.com/')) {
                return Http::response(['access_token' => 'token', 'expires_in' => 3600]);
            }
            foreach ($this->redirects as $id => $to) {
                if ($url === $to) {
                    return Http::response($this->files[$id]);
                }
            }
            if (preg_match('#/drives/drive-1/items/(item-\d)/content$#', $url, $m)) {
                return isset($this->redirects[$m[1]]) ? Http::response('', 302, ['Location' => $this->redirects[$m[1]]]) : Http::response($this->files[$m[1]]);
            }

            return match (true) {
                $url === self::GRAPH.'/sites/contoso.sharepoint.com:/sites/Registry:' => Http::response(['id' => 'site-1']),
                $url === self::GRAPH.'/sites/site-1/drives' => Http::response(['value' => [['id' => 'drive-1', 'name' => 'Documents']]]),
                $url === self::GRAPH.'/drives/drive-1/root:/Correspondence:' => Http::response(['id' => 'folder-1', 'folder' => ['childCount' => 2]]),
                str_starts_with($url, self::GRAPH.'/drives/drive-1/items/folder-1/children') => Http::response(['value' => [
                    $this->item('item-1', $this->names['item-1'], ['Title' => 'Registry committee minutes', 'Description' => 'Minutes of the committee that set the file plan.']),
                    ['id' => 'folder-2', 'name' => '2019', 'folder' => ['childCount' => 2]]]]),
                str_starts_with($url, self::GRAPH.'/drives/drive-1/items/folder-2/children') => Http::response(['value' => [$this->item('item-2', $this->names['item-2']), $this->item('item-3', $this->names['item-3'])]]),
                default => Http::response(['error' => ['message' => 'Not faked: '.$url]], 404),
            };
        });
    }

    private function offer(): TransferOffer
    {
        return app(SharePoint::class)->offer($this->institution, $this->connection, ['body' => $this->body, 'title' => 'Correspondence 2019',
            'site' => 'https://contoso.sharepoint.com/sites/Registry', 'library' => '', 'path' => 'Correspondence', 'disposal_authority' => 'PDA 4/2018'], $this->admin);
    }

    private function select(TransferOffer $offer): void
    {
        $offers = app(TransferOffers::class);
        foreach ($offer->lines as $line) {
            $offers->decideLine($line, $line->line_no === 3 ? ['decision' => 'decline', 'reason' => 'low_value'] : ['decision' => 'take'], $this->admin);
        }
        $offers->sendDecision($offer, $this->admin);
    }

    public function test_a_sharepoint_folder_is_offered_selected_copied_checked_and_ingested(): void
    {
        // The screen is staff only and lists the active connection; the secret is never shown back.
        $this->actingAs($this->admin)->get(route('transfers.sharepoint'))->assertOk()->assertSee('Office of the Premier tenant');
        $this->actingAs($this->admin)->get(route('transfers.setup'))->assertOk()->assertDontSee('not-a-real-secret');
        $this->assertNotSame('not-a-real-secret', \DB::table('sharepoint_connections')->value('client_secret'), 'the secret is stored encrypted');

        $offer = $this->offer();
        $this->assertSame(['sharepoint', 3], [$offer->channel, $offer->lines()->count()]);
        $this->assertSame(['Correspondence 2019'], [$offer->title]);
        $this->assertSame(['minutes.txt', '2019/letter.txt', '2019/draft.txt'], $offer->lines->pluck('reference')->all());
        $this->assertSame('Registry committee minutes', $offer->lines[0]->title, 'the library\'s Title column names the line');
        $this->assertSame('2019-05-03/2019-05-10', $offer->lines[0]->date_range);
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/content'));

        $this->select($offer);
        app(TransferReceipts::class)->package($offer->fresh(), $this->admin);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'item-1/content'));
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), 'item-3/content'));
        $work = $this->dir.'/check';
        mkdir($work);
        copy(app(TransferReceipts::class)->packageFile($offer->fresh()), $this->dir.'/built.tar.gz');
        (new \PharData($this->dir.'/built.tar.gz'))->extractTo($work);
        $this->assertSame($this->files['item-1'], file_get_contents(glob($work.'/*/items/minutes.txt/files/minutes.txt')[0]));
        $this->assertSame($this->files['item-2'], file_get_contents(glob($work.'/*/items/2019_letter.txt/files/letter.txt')[0]));
        $this->assertSame('Minutes of the committee that set the file plan.', json_decode(file_get_contents(glob($work.'/*/items/minutes.txt/metadata.json')[0]), true)['sharepoint']['Description']);

        $receipts = app(TransferReceipts::class);
        $receipts->markTransmitted($offer->fresh(), $this->admin);
        $this->assertCount(0, $receipts->receive($offer->fresh(), null, null, $this->admin));
        $receipts->closeReceipt($offer->fresh(), $this->admin);
        $offer = $receipts->ingest($offer->fresh(), $this->admin);
        $this->assertSame('ingested', $offer->state());
        $minutes = $offer->lines()->where('line_no', 1)->first()->record;
        $this->assertSame(1, $minutes->instantiations()->count(), 'the copied file is the item\'s instantiation');
        $proposal = Proposal::where('record_resource_id', $minutes->id)->with('element')->get()->firstWhere('value', 'Minutes of the committee that set the file plan.');
        $this->assertNotNull($proposal, 'SharePoint\'s description is offered as a proposal');
        $this->assertSame('scope-and-content', $proposal->element->notation);
        $this->assertNull($minutes->described('scope-and-content', ['en']), 'and not written into the description');
    }

    public function test_a_changed_file_and_a_foreign_redirect_are_refused(): void
    {
        $offer = $this->offer();
        $this->select($offer);
        // Changed in SharePoint after it was offered: not the file the archive selected.
        $this->files['item-2'] = "Letter to the Director-General, edited.\n";
        $this->assertThrows(fn () => app(TransferReceipts::class)->package($offer->fresh(), $this->admin), ValidationException::class, 'is not the one offered');
        $this->assertSame('decided', $offer->fresh()->state());

        $this->files['item-2'] = "Letter to the Director-General.\n";
        $this->redirects['item-1'] = 'https://files.example.org/minutes.txt';
        $this->assertThrows(fn () => app(TransferReceipts::class)->package($offer->fresh(), $this->admin), ValidationException::class, 'not Microsoft');
        $this->assertFalse(SharePoint::isMicrosoftDownloadHost('https://contoso.sharepoint.com.example.org/x'));
        $this->assertFalse(SharePoint::isMicrosoftDownloadHost('http://contoso.sharepoint.com/x'));
        $this->assertTrue(SharePoint::isMicrosoftDownloadHost('https://contoso-my.sharepoint.com/personal/x'));

        // Only archive staff offer from SharePoint.
        $officer = app(AccountService::class)->create($this->institution, 'Records Officer', 'officer@example.org', 'correct horse battery staple');
        app(TransferSetup::class)->saveBody($this->institution, ['code' => 'OTP', 'name' => 'Office of the Premier', 'officers' => [$officer->id], 'is_active' => 1], $this->admin, $this->body);
        $this->actingAs($officer)->get(route('transfers.sharepoint'))->assertForbidden();
    }

    public function test_a_file_name_that_climbs_out_of_the_package_is_written_inside_it(): void
    {
        // A library (or whoever controls the tenant) names files to climb out of the package folder, with slashes,
        // backslashes, or nothing but dots. Each is written inside items/<line>/files under a safe name.
        $this->names = ['item-1' => '../../../outside.txt', 'item-2' => '..\\..\\evil.txt', 'item-3' => '..'];
        $offer = $this->offer();
        foreach ($offer->lines as $line) {
            app(TransferOffers::class)->decideLine($line, ['decision' => 'take'], $this->admin);
        }
        app(TransferOffers::class)->sendDecision($offer, $this->admin);
        app(TransferReceipts::class)->package($offer->fresh(), $this->admin);

        copy(app(TransferReceipts::class)->packageFile($offer->fresh()), $this->dir.'/built.tar.gz');
        $names = [];
        foreach (new \RecursiveIteratorIterator(new \PharData($this->dir.'/built.tar.gz')) as $entry) {
            $names[] = $path = str_replace('phar://'.$this->dir.'/built.tar.gz/', '', (string) $entry->getPathname());
            $this->assertNotContains('..', explode('/', $path), "an entry climbs out of the package: $path");
            $this->assertStringNotContainsString('\\', $path);
        }
        $this->assertNotEmpty(preg_grep('#/items/[^/]+/files/outside\.txt$#', $names), implode("\n", $names));
        $this->assertFileDoesNotExist(dirname($this->dir).'/outside.txt');
    }
}
