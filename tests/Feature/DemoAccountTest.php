<?php

// RelaRiC - a demonstration installation's public account (after Heratio's demo): shown on the sign-in page
// only where configured, an administrator, kept from every change that would take it from the next visitor, and put
// back by relaric:demo:account after the nightly reset.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountException;
use App\Accounts\AccountService;
use App\Accounts\TwoFactor;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\Accession;
use App\Models\Agreement;
use App\Models\ArchivematicaJob;
use App\Models\Article;
use App\Models\EndangeredItem;
use App\Models\FederationLoanRequest;
use App\Models\FederationPeer;
use App\Models\Institution;
use App\Models\IntakeFile;
use App\Models\LandingPage;
use App\Models\OfflineCatalogue;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReadingRoom;
use App\Models\ReadingRoomBooking;
use App\Models\ReadingRoomEquipment;
use App\Models\ReadingRoomSeat;
use App\Models\RecordDoi;
use App\Models\RepatriationClaim;
use App\Models\RepatriationMessage;
use App\Models\Repository;
use App\Models\ResearchClaim;
use App\Models\Researcher;
use App\Models\ResearcherType;
use App\Models\ResearchProject;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorTransaction;
use App\Models\WalkInVisitor;
use App\Models\Webhook;
use App\Models\WorkflowTask;
use App\Site\StaticPages;
use App\Support\Vocab;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class DemoAccountTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $admin = app(AccountService::class)->create($this->institution, 'Administrator', 'admin@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($admin, 'administrator');
    }

    private function holder(): Repository
    {
        return app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
    }

    private function demo(): void
    {
        config(['workspace.demo_account' => ['email' => 'louise@theahg.co.za', 'password' => 'Password@123']]);
    }

    public function test_nothing_of_it_exists_unless_configured(): void
    {
        $this->get('/sign-in')->assertOk()->assertDontSee('demo-account-title', false);
        $this->get('/discover')->assertOk()->assertDontSee('demo-account-title', false);
        $this->artisan('relaric:demo:account')->expectsOutputToContain('nothing to do')->assertSuccessful();
        $this->assertFalse(User::where('email', 'louise@theahg.co.za')->exists());
    }

    public function test_the_account_is_made_shown_and_signs_in_as_an_administrator(): void
    {
        $this->demo();
        $this->artisan('relaric:demo:account')->assertSuccessful();
        $louise = User::where('email', 'louise@theahg.co.za')->sole();
        $this->assertTrue($louise->isDemo());
        $this->assertTrue($louise->may('manage-institution', 'institution'));

        // On the sign-in page and the catalogue's home page, with a button that signs in with it; not in a search, nor once signed in.
        foreach (['/sign-in', '/discover'] as $page) {
            $this->get($page)->assertOk()->assertSee('demo-account-title', false)->assertSee('<code>louise@theahg.co.za</code>', false)
                ->assertSee('<code>Password@123</code>', false)->assertSee(__('Log in to the demonstration'));
        }
        $this->get('/discover?q=minutes')->assertOk()->assertDontSee('demo-account-title', false);
        $this->post('/sign-in', ['email' => 'louise@theahg.co.za', 'password' => 'Password@123'])->assertRedirect();
        $this->assertAuthenticatedAs($louise);
        $this->get('/discover')->assertOk()->assertDontSee('demo-account-title', false);
    }

    public function test_no_visitor_can_take_it_from_the_next_and_the_reset_puts_it_back(): void
    {
        $this->demo();
        $this->artisan('relaric:demo:account')->assertSuccessful();
        $louise = User::where('email', 'louise@theahg.co.za')->sole();
        $accounts = app(AccountService::class);
        foreach ([
            fn () => $accounts->update($louise, 'Someone else', 'other@example.org', $louise),
            fn () => $accounts->changePassword($louise, 'another password entirely'),
            fn () => $accounts->setRoles($louise, [], $louise),
            fn () => $accounts->revokeTemplateRole($louise, 'administrator', $louise),
            fn () => $accounts->disable($louise, $louise),
            fn () => $accounts->issuePasswordLink($louise, $louise),
            fn () => $accounts->delete($louise, User::where('email', 'admin@example.org')->sole()),
            fn () => app(TwoFactor::class)->begin($louise),
        ] as $i => $attempt) {
            try {
                $attempt();
                $this->fail("attempt $i was not refused");
            } catch (AccountException $e) {
                $this->assertStringContainsString('demonstration account cannot be changed', $e->getMessage());
            }
        }
        $this->assertFalse(app(TwoFactor::class)->required($louise->fresh()), 'never required to set up two-factor sign-in');

        // Through the page, the refusal is said on the form.
        $this->actingAs($louise)->from('/account/password')->post('/account/password', ['current_password' => 'Password@123',
            'password' => 'another password entirely', 'password_confirmation' => 'another password entirely'])
            ->assertRedirect('/account/password')->assertSessionHasErrors('account');
        $this->assertTrue(Hash::check('Password@123', $louise->fresh()->password));

        // Whatever happened to it, the reset's repair puts it back.
        $louise->forceFill(['password' => 'changed behind the guard', 'disabled_at' => now()])->save();
        $this->artisan('relaric:demo:account')->assertSuccessful();
        $this->assertTrue(Hash::check('Password@123', $louise->fresh()->password));
        $this->assertNull($louise->fresh()->disabled_at);
    }

    public function test_the_example_accessions_agreements_and_vendors_go_on_a_demonstration_once(): void
    {
        $this->artisan('relaric:demo:collections')->expectsOutputToContain('not a demonstration')->assertFailed();
        $this->assertSame(0, Accession::count());
        $this->demo();
        $this->artisan('relaric:demo:account')->assertSuccessful();
        $louise = User::where('email', 'louise@theahg.co.za')->sole();
        $fonds = app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/fonds', 'Papers', 'en', null, $this->holder(), 'P');
        foreach (['1', '2', '3'] as $code) {
            app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/item', "Item $code", 'en', $fonds, null, $code);
        }
        foreach ([1, 2] as $run) {
            $this->artisan('relaric:demo:collections')->assertSuccessful();
            $this->assertSame([5, 5, 4, 3, 3, 1], [Accession::count(), Agreement::count(), Vendor::count(), VendorTransaction::count(), WorkflowTask::where('assigned_to_id', $louise->id)->count(), WorkflowTask::whereNull('assigned_to_id')->count()]);
        }
        $this->actingAs($louise)->get('/accessions')->assertOk()->assertSee('Marais family letters and photographs');
        $this->get('/agreements')->assertOk()->assertSee('DEMO-AGR-001')->assertSee('Marais, Elsabe');
        $this->get('/workflow')->assertOk()->assertSee('Check the accession')->assertSee('href="'.route('workflow.tasks.create').'" class="button"', false);
        $this->get('/vendors')->assertOk()->assertSee('Riverside Paper Conservation');
        $this->get('/vendors/list')->assertOk()->assertSee('Hillcrest Bindery');
        $this->get(route('accessions.show', Accession::orderBy('created_at')->first()))->assertOk()->assertSee('Ms Elsabe Marais')->assertSee('082 555 0110');
        $this->get(route('vendors.show', Vendor::orderBy('created_at')->first()))->assertOk()->assertSee('Lindiwe Khumalo');
    }

    public function test_the_example_research_goes_on_a_demonstration_from_end_to_end_once_and_mails_nobody(): void
    {
        Mail::fake();
        $this->demo();
        $this->artisan('relaric:demo:account')->assertSuccessful();
        $louise = User::where('email', 'louise@theahg.co.za')->sole();
        $this->artisan('relaric:demo:research')->expectsOutputToContain('fewer than four')->assertFailed();
        $fonds = app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/fonds', 'Riverside Choral Society records', 'en', null, $this->holder(), 'RCS');
        foreach (range(1958, 1963) as $year) {
            app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/item', "Programme for the spring concert, $year", 'en', $fonds, null, (string) $year);
        }
        foreach ([1, 2] as $run) {
            $this->artisan('relaric:demo:research')->assertSuccessful();
            $this->assertSame([2, 16, 7, 3, 3, 2, 1, 3], [ReadingRoom::count(), ReadingRoomSeat::count(), ReadingRoomEquipment::count(), ResearcherType::count(), ReadingRoomBooking::count(), WalkInVisitor::count(), ResearchProject::count(), ResearchClaim::count()]);
        }
        Mail::assertNothingOutgoing();
        $this->assertSame('approved', Researcher::sole()->status->notation);
        $this->assertSame(['completed', 'confirmed', 'pending'], ReadingRoomBooking::orderBy('booking_date')->get()->map(fn ($b) => $b->status->notation)->all());
        $project = ResearchProject::sole();
        $this->actingAs($louise);
        foreach ([route('research.projects.show', $project), route('research.bookings.show', ReadingRoomBooking::orderBy('booking_date')->first()), route('reading-room.rooms.edit', ReadingRoom::where('code', 'RR1')->sole())] as $page) {
            $this->get($page)->assertOk();
        }
        $this->get(route('research.projects.show', $project))->assertSee('Singing in Riverside');
    }

    public function test_the_example_pages_go_on_a_demonstration_with_nothing_left_to_fill_in(): void
    {
        $this->artisan('relaric:demo:pages')->expectsOutputToContain('not a demonstration')->assertFailed();
        $this->demo();
        $this->artisan('relaric:demo:account')->assertSuccessful();
        $this->artisan('relaric:demo:pages')->expectsOutputToContain('Added 9 pages')->assertSuccessful();
        $this->artisan('relaric:demo:pages')->expectsOutputToContain('Added 0 pages')->assertSuccessful();
        foreach (StaticPages::STARTERS as $slug) {
            $this->get("/pages/$slug")->assertOk()->assertDontSee(':institution');
            $this->assertDoesNotMatchRegularExpression('/\[[^\]]+\](?!\()/', (string) app(StaticPages::class)->find($this->institution, $slug)->translations->first()->content, $slug);
        }
        $this->get('/pages/data-protection')->assertSee('GDPR')->assertSee('POPIA');
        preg_match('~<footer class="site-footer.*?</footer>~s', $this->get('/discover')->getContent(), $footer);
        foreach (['Research use only', 'Contact us', 'The team', 'Privacy', 'Works with', 'Sitemap', 'Powered by', '© '.now()->year.' Riverside Archives'] as $said) {
            $this->assertStringContainsString($said, $footer[0]);
        }
    }

    public function test_the_shared_account_keeps_no_language_of_its_own(): void
    {
        $this->demo();
        $this->institution->update(['interface_languages' => ['en', 'af']]);
        $this->artisan('relaric:demo:account')->assertSuccessful();
        $louise = User::where('email', 'louise@theahg.co.za')->sole();
        $this->actingAs($louise)->post('/language', ['lang' => 'af', 'redirect_to' => '/'])->assertRedirect('/');
        $this->assertNull($louise->fresh()->interface_language);
        $this->assertSame('af', session('locale'));
    }

    public function test_the_module_examples_go_on_a_demonstration_once_reach_nothing_outside_and_fill_every_module_page(): void
    {
        Mail::fake();
        Http::fake();
        $this->artisan('relaric:demo:modules')->expectsOutputToContain('not a demonstration')->assertFailed();
        $this->demo();
        $this->artisan('relaric:demo:account')->assertSuccessful();
        $louise = User::where('email', 'louise@theahg.co.za')->sole();
        $this->artisan('relaric:demo:modules')->expectsOutputToContain('fewer than eight')->assertFailed();
        $fonds = app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/fonds', 'Riverside Choral Society records', 'en', null, $this->holder(), 'RCS');
        foreach (range(1955, 1963) as $year) {
            app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/item', "Programme for the spring concert, $year", 'en', $fonds, null, (string) $year);
        }
        foreach ([1, 2] as $run) {
            $this->artisan('relaric:demo:modules')->assertSuccessful();
            $this->assertSame([2, 2, 3, 2, 3, 1, 2, 3, 2, 4, 2, 1, 1, 1],
                [RepatriationClaim::count(), RepatriationMessage::count(), EndangeredItem::count(), Order::count(), OrderItem::count(), FederationPeer::count(),
                    FederationLoanRequest::count(), ArchivematicaJob::count(), RecordDoi::count(), IntakeFile::count(), Article::count(), Webhook::count(),
                    OfflineCatalogue::count(), LandingPage::where('owner_id', $louise->id)->count()]);
        }
        // A run that stopped after its transaction but before its last steps is finished by the next one, once (#47).
        OfflineCatalogue::query()->delete();
        $this->artisan('relaric:demo:modules')->expectsOutputToContain('were there already')->assertSuccessful();
        $this->assertSame([1, 2], [OfflineCatalogue::count(), Article::count()]);
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
        $this->assertFalse(Webhook::sole()->is_active);
        $this->assertFalse((bool) FederationPeer::sole()->is_active);
        $this->assertTrue(RecordDoi::get()->every(fn ($d) => $d->test && str_starts_with($d->doi, '10.5072/') && $d->state->notation === 'draft'));
        $this->assertSame(['complete', 'failed'], ArchivematicaJob::get()->map(fn ($j) => $j->status->notation)->unique()->sort()->values()->all());
        $this->actingAs($louise);
        foreach (['/repatriation', '/heritage/at-risk', '/discover/research-leads', '/shop/orders', '/federation/loans', '/archivematica', '/intake', '/webhooks', '/site/articles', '/dashboards'] as $page) {
            $this->get($page)->assertOk();
        }
        $this->get('/federation/loans')->assertSee('Hillcrest Municipal Archives');
        $this->get('/webhooks')->assertSee('switched off');
    }

    public function test_a_demonstration_reaches_only_the_fixed_services_and_never_an_address_typed_into_a_setting(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        config(['workspace.demo_account.email' => '']);
        $this->assertSame('ok', Http::get('https://hooks.example.org/relaric')->body(), 'a real installation is not held back');

        config(['workspace.demo_account.email' => 'demo@relaric.com', 'workspace.sparql.url' => 'http://127.0.0.1:3030/relaric']);
        $this->assertSame('ok', Http::get('https://www.wikidata.org/w/api.php')->body());
        $this->assertSame('ok', Http::post('http://127.0.0.1:3030/relaric/query', ['q' => 'ASK {}'])->body());
        foreach (['https://hooks.example.org/relaric', 'https://archivematica.example.org/api/v2/', 'http://10.0.0.5/'] as $typed) {
            try {
                Http::get($typed);
                $this->fail("$typed was reached");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('The demonstration does not connect to', $e->getMessage());
            }
        }
    }
}
