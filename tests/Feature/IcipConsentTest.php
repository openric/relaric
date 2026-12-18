<?php

// OpenRiC Workspace - a community's consent to a record, and what follows when it ends (openric/workspace#19), after
// Heratio's icip_consent and ahg:icip-check-expiry.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\AgentService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Mail\IcipConsentMail;
use App\Models\Agent;
use App\Models\Embargo;
use App\Models\IcipConsent;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use App\Rights\IcipConsents;
use App\Vocabulary\SkosImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class IcipConsentTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private User $editor;

    private User $translator;

    private RecordResource $song;

    private Agent $community;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($institution);
        $this->editor = app(AccountService::class)->create($institution, 'Editor', 'editor@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->editor, 'editor');
        $this->translator = app(AccountService::class)->create($institution, 'Translator', 'translator@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->translator, 'translator');
        $holder = app(RepositoryService::class)->create($institution, 'Riverside Archives', 'en', 'RA');
        $this->song = app(RecordService::class)->create($institution, self::LEVEL.'item', 'Recording of a harvest song', 'en', null, $holder, 'S1');
        $this->community = app(AgentService::class)->create($institution, 'family', 'Riverside clan', 'en');
        foreach ([$holder, $this->song, $this->community] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
        auth()->logout();
    }

    private function public(): int
    {
        return $this->get(route('discover.record', $this->song->id))->getStatusCode();
    }

    public function test_a_consent_that_ends_withholds_the_record_from_the_next_day_and_a_renewed_one_releases_it(): void
    {
        $today = CarbonImmutable::now(config('workspace.timezone'));
        $this->assertSame(200, $this->public());
        $this->actingAs($this->translator)->post(route('records.icip-consents.store', $this->song), ['community_id' => $this->community->id, 'status' => 'granted'])->assertForbidden();
        $this->actingAs($this->editor)->post(route('records.icip-consents.store', $this->song), ['community_id' => $this->community->id, 'status' => 'granted',
            'granted_on' => $today->subYear()->toDateString(), 'ends_on' => $today->subYear()->subDay()->toDateString()])->assertSessionHasErrors('icip_consent');
        $this->actingAs($this->editor)->post(route('records.icip-consents.store', $this->song), ['community_id' => $this->community->id, 'status' => 'granted',
            'granted_on' => $today->subYear()->toDateString(), 'ends_on' => $today->addDays(100)->toDateString(), 'note' => 'Agreed at the 2025 meeting.'])->assertSessionHasNoErrors();
        $consent = IcipConsent::sole();
        $embargo = Embargo::sole();
        $this->assertSame('community-consent', $embargo->reason->notation);
        $this->assertSame($today->addDays(101)->toDateString(), $embargo->starts_on->toDateString(), 'withheld from the day after the consent ends');
        auth()->logout();
        $this->assertSame(200, $this->public(), 'the consent stands today');
        $this->actingAs($this->editor)->get(route('records.show', $this->song))->assertOk()->assertSee(__('Community consent'))->assertSee('Riverside clan')->assertSee('Agreed at the 2025 meeting.');
        auth()->logout();

        // The daily run warns within the days given, once, and gives notice once it has ended.
        $consents = app(IcipConsents::class);
        $this->assertSame(['warned' => 0, 'ended' => 0], $consents->process(90, $today));
        $this->assertSame(['warned' => 1, 'ended' => 0], $consents->process(90, $today->addDays(10)));
        $this->assertSame(['warned' => 0, 'ended' => 0], $consents->process(90, $today->addDays(11)), 'once');
        Mail::assertQueued(IcipConsentMail::class, fn ($m) => $m->event === 'ending' && $m->hasTo('editor@example.org'));
        $this->assertSame(['warned' => 0, 'ended' => 1], $consents->process(90, $today->addDays(101)));
        $this->assertSame(['warned' => 0, 'ended' => 0], $consents->process(90, $today->addDays(102)));
        $this->assertSame([$consent->id], $consents->ending(null, 200)->pluck('id')->all());
        $this->artisan('workspace:icip-consents')->assertSuccessful();

        // Withdrawn: withheld at once. Recorded again as granted with no end: released.
        $this->actingAs($this->editor)->post(route('records.icip-consents.update', [$this->song, $consent]), ['community_id' => $this->community->id, 'status' => 'withdrawn'])->assertSessionHasNoErrors();
        $this->assertSame($today->toDateString(), $embargo->fresh()->starts_on->toDateString());
        auth()->logout();
        $this->assertSame(404, $this->public(), 'withdrawn consent withholds the record from the public');
        $this->actingAs($this->editor)->get(route('records.show', $this->song))->assertOk();
        $this->actingAs($this->editor)->post(route('records.icip-consents.store', $this->song), ['community_id' => $this->community->id, 'status' => 'granted'])->assertSessionHasNoErrors();
        $this->assertNotNull($embargo->fresh()->lifted_at, 'the consent recorded last decides');
        auth()->logout();
        $this->assertSame(200, $this->public());

        // Removing the consent that decides leaves the earlier, withdrawn one deciding again.
        $this->actingAs($this->editor)->post(route('records.icip-consents.destroy', [$this->song, IcipConsent::latest('recorded_at')->first()]))->assertSessionHasNoErrors();
        $this->assertSame(1, IcipConsent::count());
        $this->assertSame(1, Embargo::whereNull('lifted_at')->count());
        auth()->logout();
        $this->assertSame(404, $this->public());
    }
}
