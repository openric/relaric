<?php

// RelaRiC - the institution's own texts in each interface language: the catalogue's heading, introduction and credits
// and the footer text are shown in the visitor's language where the institution wrote one, else as written; they are
// set in Settings; and a demonstration's pages and texts are translated from resources/demo/translations.json, never
// over what a person wrote (found on the demonstration on 26 December 2026: Spanish visitors read them in English).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Models\Institution;
use App\Models\User;
use App\Site\StaticPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutionTextsTest extends TestCase
{
    use RefreshDatabase;

    private const SITE = 'https://archives.example.org';

    private Institution $institution;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => self::SITE, 'interface_languages' => ['en', 'es'],
            'catalogue_introduction' => 'Archival management, built around context.', 'footer_text' => 'Research use only.']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Admin', 'admin@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
    }

    public function test_the_texts_follow_the_visitors_language_where_one_was_written(): void
    {
        $this->actingAs($this->admin)->post('/settings', ['name' => 'Riverside Archives', 'catalogue_introduction' => 'Archival management, built around context.',
            'footer_text' => 'Research use only.', 'interface_languages' => ['es'],
            'text_translations' => ['es' => ['catalogue_introduction' => 'Gestión de archivos, construida en torno al contexto.', 'catalogue_heading' => '', 'footer_text' => ''],
                'xx' => ['footer_text' => 'not an offered language']]])->assertSessionHasNoErrors();
        $this->assertSame(['catalogue_introduction' => ['es' => 'Gestión de archivos, construida en torno al contexto.']], $this->institution->fresh()->text_translations);
        $settings = $this->actingAs($this->admin)->get('/settings')->assertOk()->assertSee('These texts in other languages')
            ->assertSee('name="text_translations[es][catalogue_introduction]"', false)->assertSee('Gestión de archivos, construida en torno al contexto.');
        // Each language stays closed until opened, even with its texts written, so many languages keep the page short.
        $this->assertDoesNotMatchRegularExpression('~<details\s+open\s*>\s*<summary lang="es">~', (string) $settings->getContent());
        $this->assertMatchesRegularExpression('~<details\s*>\s*<summary lang="es">~', (string) $settings->getContent());
        auth()->logout();

        $this->get(self::SITE.'/discover?lang=es')->assertOk()->assertSee('Gestión de archivos, construida en torno al contexto.')
            ->assertDontSee('Archival management, built around context.')->assertSee('Research use only.');
        $this->get(self::SITE.'/discover?lang=en')->assertSee('Archival management, built around context.');
    }

    public function test_a_regional_language_shows_the_text_written_in_its_base_language(): void
    {
        // pt-BR read the introduction in English where only pt was written (found on the demonstration, 29 December 2026).
        $this->institution->update(['interface_languages' => ['en', 'pt', 'pt-BR'],
            'text_translations' => ['catalogue_introduction' => ['pt' => 'Gestão de arquivos, construída em torno do contexto.']]]);
        $this->get(self::SITE.'/discover?lang=pt-BR')->assertOk()->assertSee('Gestão de arquivos, construída em torno do contexto.')
            ->assertDontSee('Archival management, built around context.');
    }

    public function test_a_demonstration_is_translated_but_never_over_what_a_person_wrote(): void
    {
        config(['workspace.demo_account.email' => 'admin@example.org']);
        $source = json_decode((string) file_get_contents(resource_path('demo/translations.json')), true);
        $pages = app(StaticPages::class);
        $this->institution->update(['name' => 'RelaRiC Demonstration Archive', 'footer_text' => str_replace("\n", "\r\n", $source['en']['institution']['footer_text']), 'catalogue_introduction' => 'Written here by a person.']);
        $this->artisan('relaric:demo:pages')->assertSuccessful();
        // Someone changes the English of one page: its translation is not added the next time.
        $about = $pages->find($this->institution, 'about');
        $pages->save($this->institution, ['title' => 'About us', 'content' => 'Our own words.'], 'en', $this->admin, $about);

        $institution = $this->institution->fresh();
        $this->assertSame($source['es']['institution']['footer_text'], $institution->text_translations['footer_text']['es']);
        $this->assertArrayNotHasKey('catalogue_introduction', $institution->text_translations);
        $this->assertSame($source['es']['pages']['privacy']['title'], $pages->find($institution, 'privacy')->translation(['es'])->title);
        $this->assertTrue($pages->find($institution, 'about')->translations->contains('language', 'es'), 'translated before the change');
        $this->artisan('relaric:demo:pages')->assertSuccessful();
        $this->assertSame(1, $pages->find($institution, 'privacy')->translations->where('language', 'es')->count(), 'never twice');
    }
}
