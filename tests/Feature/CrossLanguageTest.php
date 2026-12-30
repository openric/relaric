<?php

// RelaRiC - search across languages and Read in your language (openric/relaric#61, after Heratio's CrossLanguage1852Test),
// against a gateway that answers as its NLLB-200 translate route does: a query is translated into the institution's
// other description languages and searched in every form, and a result only a translation found is marked; names and
// quoted titles never reach the translator; a pair the gateway does not translate is said plainly; Read in translates
// what the reader may read, labelled and not stored; the coverage page counts languages and translations waiting; and
// nothing is asked while the module or AI is off.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Ai\NameShield;
use App\Description\AgentService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\AiSetting;
use App\Models\DescriptionValue;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use App\Relations\RelationService;
use App\Search\SearchIndex;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CrossLanguageTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private User $admin;

    private RecordResource $letter;

    private RecordResource $brief;

    /** @var list<array> what the gateway was sent */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        config(['workspace.ai.gateway_key' => 'test-key', 'workspace.ai.gateway_url' => 'https://ai.example.org/ai/v1', 'workspace.modules' => 'cross-language']);
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Officer', 'officer@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $records = app(RecordService::class);
        $this->letter = $records->create($this->institution, self::LEVEL.'item', 'Letter about the bridge', 'en', null, $holder, 'RA1');
        $records->describe($this->letter, ['scope-and-content' => 'Anna Botha writes about the bridge at "Die Brug oor die Rivier".'], 'en');
        $this->brief = $records->create($this->institution, self::LEVEL.'item', 'Brief oor die brug', 'af', null, $holder, 'RA2');
        $records->describe($this->brief, ['scope-and-content' => 'Die raad bespreek die brug.'], 'af');
        // A second Afrikaans description, so Afrikaans is the language most descriptions are written in.
        $records->create($this->institution, self::LEVEL.'item', 'Notule van die raad', 'af', null, $holder, 'RA3');
        $botha = app(AgentService::class)->create($this->institution, 'person', 'Anna Botha', 'en');
        app(RelationService::class)->create($this->letter, 'creation', $botha, [], $this->admin);
        foreach ([$holder, $this->letter, $this->brief] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->admin);
        }
        app(SearchIndex::class)->rebuild($this->institution);
        Http::fake(function (ClientRequest $request) {
            $this->sent[] = $request->data();
            $words = ['bridge' => 'brug', 'letter' => 'brief'];

            return Http::response(['translated' => strtr(mb_strtolower($request->data()['text']), $words), 'model' => 'nllb-200-distilled-600M']);
        });
    }

    public function test_a_search_in_english_finds_afrikaans_descriptions_marked_as_found_by_translation(): void
    {
        // Off until AI is on: the box is not offered and nothing is sent.
        $this->actingAs($this->admin)->get(route('search', ['q' => 'bridge', 'other_languages' => 1]))->assertOk()->assertDontSee('In other languages too')
            ->assertSee('AI is switched off for this institution.')->assertDontSee('Brief oor die brug');
        $this->assertSame([], $this->sent);
        AiSetting::create(['institution_id' => $this->institution->id, 'enabled' => true]);

        $page = $this->actingAs($this->admin)->get(route('search', ['q' => 'bridge', 'other_languages' => 1, 'query_language' => 'en']))->assertOk()->assertSee('In other languages too');
        $this->assertSame([['text' => 'bridge', 'source' => 'en', 'target' => 'af']], $this->sent, 'into the other language the descriptions are written in');
        $page->assertSee('Also searched in Afrikaans, by machine translation: brug')->assertSee('Brief oor die brug')->assertSee('Letter about the bridge');
        $results = collect($page->viewData('search')['results'])->keyBy(fn ($r) => $r['title']);
        $this->assertTrue($results['Brief oor die brug']['translated']);
        $this->assertFalse($results['Letter about the bridge']['translated']);

        // Paging costs no further call, and without the box the search is the words alone.
        $this->actingAs($this->admin)->get(route('search', ['q' => 'bridge', 'other_languages' => 1, 'query_language' => 'en', 'page' => 1]))->assertOk();
        $this->actingAs($this->admin)->get(route('search', ['q' => 'bridge']))->assertOk()->assertDontSee('Brief oor die brug');
        $this->assertCount(1, $this->sent);

        // The public catalogue offers the same.
        auth()->logout();
        $this->get(route('discover.home', ['q' => 'bridge', 'other_languages' => 1, 'query_language' => 'en']))->assertOk()->assertSee('Brief oor die brug')
            ->assertSee('Found through a machine translation of the search');

        // The module off: no box and no call.
        config(['workspace.modules' => '']);
        $this->actingAs($this->admin)->get(route('search', ['q' => 'letter', 'other_languages' => 1]))->assertOk()->assertDontSee('In other languages too');
        $this->assertCount(1, $this->sent);
    }

    public function test_names_and_quoted_titles_never_reach_the_translator(): void
    {
        $shield = app(NameShield::class);
        [$masked, $map] = $shield->shield('Anna Botha writes from Port Elizabeth about "The Bridge".', ['Anna Botha', 'Port', 'Port Elizabeth', 'An']);
        $this->assertSame('[[3]] writes from [[2]] about [[1]].', $masked, 'longest first, so Port Elizabeth is kept whole; two letters are too short');
        $this->assertSame(['Anna Botha writes from Port Elizabeth about "The Bridge".', 0], $shield->restore($masked, $map));
        $this->assertSame(['Anna Botha skryf.', 2], $shield->restore('[[3]] skryf.', $map), 'what the translator dropped is counted');
        $this->assertSame(['Anna Botha'], $shield->namesForRecord($this->letter), 'the names of the agents it is related to');
        $this->assertSame(['Anna Botha'], $shield->namesInQuery($this->institution->id, 'letters of anna botha'));

        AiSetting::create(['institution_id' => $this->institution->id, 'enabled' => true]);
        $page = $this->actingAs($this->admin)->get(route('records.read-in', [$this->letter, 'language' => 'af']))->assertOk();
        $this->assertSame([['text' => 'Letter about the bridge', 'source' => 'en', 'target' => 'af'], ['text' => '[[2]] writes about the bridge at [[1]].', 'source' => 'en', 'target' => 'af']], $this->sent);
        $page->assertSee('Machine translation')->assertSee('brief about the brug')->assertSee('Anna Botha writes about the brug at &quot;Die Brug oor die Rivier&quot;.', false)
            ->assertSee('Translate with AI for review');
        $this->assertSame(0, DescriptionValue::where('language', 'af')->where('subject_id', $this->letter->id)->count(), 'Read in stores nothing');
    }

    public function test_read_in_says_plainly_what_it_cannot_do_and_reads_only_what_the_public_may(): void
    {
        $this->get(route('discover.records.read-in', [$this->letter->id, 'language' => 'af']))->assertOk()->assertSee('AI is switched off for this institution.');
        AiSetting::create(['institution_id' => $this->institution->id, 'enabled' => true]);
        $this->get(route('discover.record', $this->letter->id))->assertOk()->assertSee('Read in your language');
        $this->get(route('discover.records.read-in', [$this->letter->id, 'language' => 'af']))->assertOk()->assertSee('brief about the brug')->assertDontSee('Translate with AI for review');
        $this->get(route('discover.records.read-in', [$this->letter->id, 'language' => 'en']))->assertOk()->assertSee('This description is already written in English.');
        $this->get(route('discover.records.read-in', [$this->letter->id, 'language' => 'ja']))->assertOk()
            ->assertSee('Translation from English to Japanese is not available: the AI gateway does not translate Japanese.');
        $draft = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'Unpublished note', 'en', null, $this->letter->repository, 'RA9');
        $this->get(route('discover.records.read-in', [$draft->id, 'language' => 'af']))->assertNotFound();
        $this->assertCount(2, $this->sent, 'only the published letter\'s two fields, once');
    }

    public function test_the_coverage_page_counts_languages_and_translations_waiting(): void
    {
        $this->actingAs($this->admin)->get(route('translations.coverage'))->assertOk()->assertSee('Translation coverage')->assertSeeInOrder(['Afrikaans (af)', '<td>2</td>', 'English (en)', '<td>1</td>'], false);
        $viewer = app(AccountService::class)->create($this->institution, 'Reader', 'reader@example.org', 'correct horse battery staple');
        $this->actingAs($viewer)->get(route('translations.coverage'))->assertForbidden();
        config(['workspace.modules' => '']);
        $this->actingAs($this->admin)->get(route('translations.coverage'))->assertNotFound();
    }
}
