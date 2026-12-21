<?php

// RelaRiC - forms that assume no country: languages chosen by name, the institution's own currency; and a delete page
// that names what stands in the way.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\AgentService;
use App\Description\PlaceService;
use App\Models\ContactPoint;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Support\Currency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class GenericFormsTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Admin', 'admin@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
    }

    public function test_a_translation_is_offered_only_in_the_languages_still_to_be_had(): void
    {
        $agent = app(AgentService::class)->create($this->institution, 'person', 'Botha, Anna', 'af');
        $form = str($this->actingAs($this->admin)->get("/agents/{$agent->id}")->assertOk()->getContent())->after('id="translate-language"')->before('</select>');
        $this->assertStringContainsString('<option value="en" >English (en)</option>', $form);
        $this->assertStringContainsString('<option value="la" >Latin (la)</option>', $form);
        $this->assertStringNotContainsString('value="af"', $form);
        // A tag the list does not have stays chosen on the form that has it.
        $this->get("/agents/{$agent->id}/edit?language=af-ZA")->assertOk()->assertSee('<option value="af-ZA" selected>', false);
    }

    public function test_several_languages_are_chosen_from_the_list(): void
    {
        $role = Role::where('institution_id', $this->institution->id)->firstOrFail();
        $this->actingAs($this->admin)->post(route('roles.languages', $role), ['languages' => ['af', 'fr']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['af', 'fr'], $role->fresh()->translationLanguages());
        $this->get(route('roles.show', $role))->assertOk()->assertSee('<option value="fr" selected>', false);
        $this->post(route('accounts.update', $this->admin), ['name' => 'Admin', 'email' => 'admin@example.org', 'translation_languages' => ['nl', ['x']]])->assertSessionHasNoErrors();
        $this->get(route('accounts.edit', $this->admin))->assertOk()->assertSee('<option value="nl" selected>', false);
    }

    public function test_the_institution_chooses_its_currency_and_none_is_assumed(): void
    {
        $this->actingAs($this->admin);
        $this->assertNull(Currency::of(null, false));
        $this->assertSame('EUR', Currency::of('eur', true));
        $this->get('/vendors/add')->assertOk()->assertSee('Choose a currency')->assertDontSee('B-BBEE');
        try {
            Currency::of('', true);
            $this->fail('an amount without a currency was taken');
        } catch (InvalidArgumentException) {
        }
        $this->post('/settings', ['name' => 'Riverside Archives', 'currency' => 'ABC'])->assertSessionHasErrors('currency');
        $this->post('/settings', ['name' => 'Riverside Archives', 'currency' => 'EUR'])->assertSessionHasNoErrors();
        $this->assertSame('EUR', Currency::of('', true));
        $this->get('/vendors/add')->assertOk()->assertSee('<option value="EUR" selected>', false);
    }

    public function test_the_delete_page_names_what_stands_in_the_way(): void
    {
        $places = app(PlaceService::class);
        $paris = $places->create($this->institution, 'Paris', 'fr');
        $inside = $places->create($this->institution, '15e arrondissement', 'fr');
        $this->actingAs($this->admin)->get("/places/{$paris->id}/delete")->assertOk()->assertSee('name="reason"', false);
        $inside->update(['parent_id' => $paris->id]);
        $this->get("/places/{$paris->id}/delete")->assertOk()->assertSee('It has 1 place inside it; move or delete it first.')
            ->assertSee(route('places.show', $inside))->assertSee('15e arrondissement')->assertDontSee('name="reason"', false);
    }

    public function test_a_contact_has_a_type_a_title_and_a_cellphone(): void
    {
        $agent = app(AgentService::class)->create($this->institution, 'person', 'Botha, Anna', 'en');
        $work = ContactPoint::types()->firstWhere('notation', 'work');
        $this->actingAs($this->admin)->get("/agents/{$agent->id}")->assertOk()->assertSee('Cellphone')->assertSee('Telephone')->assertSee('Contact type');
        $this->post("/agents/{$agent->id}/contacts", ['contact_type_id' => $work->id, 'title' => 'Dr', 'contact_person' => 'Anna Botha', 'telephone' => '021 555 0101', 'cellphone' => '082 555 0101'])
            ->assertSessionHasNoErrors();
        $this->get("/agents/{$agent->id}")->assertOk()->assertSee('Work')->assertSee('Dr Anna Botha')->assertSee('021 555 0101, 082 555 0101');
        $this->post("/agents/{$agent->id}/contacts", ['contact_type_id' => $agent->id])->assertSessionHasErrors('contact_type_id');
        $this->get('/accessions/new')->assertOk()->assertSee('donor_contact[contact_type_id]', false)->assertSee('donor_contact[title]', false)->assertSee('donor_contact[cellphone]', false);
    }
}
