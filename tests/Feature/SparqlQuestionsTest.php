<?php

// RelaRiC - questions in words written as SPARQL that learn from corrected queries (openric/relaric#85, an idea from
// FieldArchive), against a faked AI gateway and triple store: nothing is asked while AI is off or the module is not
// named; a question is written as a query through the gateway, logged as the sparql service, and nothing is run until
// the person chooses Run; a corrected query is kept for the institution and given to the model with the next question
// like it, an unchanged one is not kept; an update is never run; another institution never sees or forgets the examples.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Ai\SparqlQuestions;
use App\Models\AiInference;
use App\Models\AiSetting;
use App\Models\Institution;
use App\Models\SparqlExample;
use App\Models\User;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SparqlQuestionsTest extends TestCase
{
    use RefreshDatabase;

    private const WRITTEN = "Here is the query:\n```sparql\nPREFIX rico: <https://www.ica.org/standards/RiC/ontology#>\nSELECT ?unit ?title WHERE { ?unit a rico:Record ; rico:title ?title } LIMIT 100\n```";

    private const CORRECTED = "PREFIX rico: <https://www.ica.org/standards/RiC/ontology#>\nSELECT ?unit ?title WHERE { ?unit a rico:RecordSet ; rico:title ?title } LIMIT 100";

    private Institution $institution;

    private User $archivist;

    /** @var list<array{0: string, 1: array}> what was sent to the gateway and the store */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        config(['workspace.ai.gateway_key' => 'test-key', 'workspace.ai.gateway_url' => 'https://ai.example.org/ai/v1', 'workspace.modules' => 'sparql-questions',
            'workspace.sparql.url' => 'http://fuseki.test:3030', 'workspace.sparql.dataset' => 'workspace']);
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://riverside.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->archivist = app(AccountService::class)->create($this->institution, 'Archivist', 'archivist@riverside.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->archivist, 'administrator');
        Http::fake(function (ClientRequest $request) {
            $this->sent[] = [(string) $request->url(), $request->data()];
            if (str_starts_with($request->url(), 'https://ai.example.org/')) {
                return Http::response(['model' => 'qwen3:8b', 'message' => ['role' => 'assistant', 'content' => self::WRITTEN]]);
            }
            if (str_contains((string) ($request->data()['query'] ?? ''), '?a ?p ?b')) {
                return Http::response(['head' => ['vars' => ['a', 'p', 'b']], 'results' => ['bindings' => [['a' => ['value' => 'https://www.ica.org/standards/RiC/ontology#RecordSet'],
                    'p' => ['value' => 'https://www.ica.org/standards/RiC/ontology#hasCreator'], 'b' => ['value' => 'https://www.ica.org/standards/RiC/ontology#Person']]]]]);
            }

            return Http::response(['head' => ['vars' => ['unit', 'title']], 'results' => ['bindings' => [
                ['unit' => ['type' => 'uri', 'value' => 'https://riverside.example.org/record/1'], 'title' => ['type' => 'literal', 'value' => 'Parish council records']]]]]);
        });
    }

    private function gatewayCalls(): array
    {
        return array_values(array_filter($this->sent, fn ($s) => str_starts_with($s[0], 'https://ai.example.org/')));
    }

    private function storeQueries(): array
    {
        return array_values(array_filter($this->sent, fn ($s) => str_starts_with($s[0], 'http://fuseki.test:3030/') && ! str_contains((string) ($s[1]['query'] ?? ''), '?a ?p ?b')));
    }

    public function test_a_question_is_written_through_the_gateway_run_only_when_chosen_and_a_correction_is_kept_and_reused(): void
    {
        // AI off: the page says so and nothing is asked.
        $this->actingAs($this->archivist)->get(route('sparql-questions.index'))->assertOk()->assertSee('AI is switched off for this institution.');
        $this->post(route('sparql-questions.ask'), ['question' => 'Which record sets are there?'])->assertSessionHasErrors('question');
        $this->assertSame([], $this->gatewayCalls());

        AiSetting::updateOrCreate(['institution_id' => $this->institution->id], ['enabled' => true]);
        $page = $this->post(route('sparql-questions.ask'), ['question' => 'Which record sets are there?'])->assertOk();
        $page->assertSee('Nothing has been run.')->assertSee('rico:Record ; rico:title ?title', false)->assertDontSee('Here is the query');
        $this->assertCount(1, $this->gatewayCalls());
        $this->assertSame('/ai/v1/ollama/api/chat', parse_url($this->gatewayCalls()[0][0], PHP_URL_PATH));
        $this->assertStringContainsString('rico:RecordSet rico:hasCreator rico:Person', $this->gatewayCalls()[0][1]['messages'][0]['content'], 'the links the graph holds');
        $this->assertSame([], $this->storeQueries(), 'nothing is run until the person chooses Run');
        $inference = AiInference::sole();
        $this->assertSame('sparql', $inference->service->notation);
        $written = SparqlQuestions::query(self::WRITTEN);

        // Run unchanged: answered, and nothing kept, as an unchanged query teaches nothing.
        $this->post(route('sparql-questions.run'), ['question' => 'Which record sets are there?', 'query' => $written, 'written' => $written, 'inference' => $inference->id, 'keep' => '1'])
            ->assertOk()->assertSee('Parish council records')->assertSee('1 row');
        $this->assertCount(1, $this->storeQueries());
        $this->assertSame(0, SparqlExample::count());

        // Corrected and run: kept for the institution, with what the model wrote.
        $this->post(route('sparql-questions.run'), ['question' => 'Which record sets are there?', 'query' => self::CORRECTED, 'written' => $written, 'inference' => $inference->id, 'keep' => '1'])
            ->assertOk()->assertSee('Your correction is kept as an example for later questions.');
        $example = SparqlExample::sole();
        $this->assertSame([$this->institution->id, self::CORRECTED, $written, $inference->id], [$example->institution_id, $example->query, $example->written, $example->inference_id]);

        // The next question like it is given the correction as an example.
        $this->post(route('sparql-questions.ask'), ['question' => 'Which record sets have a creator?'])->assertOk()->assertSee('with 1 of the institution');
        $prompt = $this->gatewayCalls()[1][1]['messages'][0]['content'];
        $this->assertStringContainsString('EXAMPLES OF THIS INSTITUTION', $prompt);
        $this->assertStringContainsString('?unit a rico:RecordSet', $prompt);

        // An update is never run, nor kept.
        $this->post(route('sparql-questions.run'), ['question' => 'Remove everything', 'query' => 'DELETE WHERE { ?s ?p ?o }', 'written' => $written, 'keep' => '1'])
            ->assertOk()->assertSee('never an update');
        $this->assertCount(2, $this->storeQueries());
        $this->assertSame(1, SparqlExample::count());

        // Another institution's administrator neither sees the example nor forgets it.
        $other = Institution::create(['name' => 'Hillside Archives', 'base_iri' => 'https://hillside.example.org']);
        app(RoleService::class)->seedDefaults($other);
        $stranger = app(AccountService::class)->create($other, 'Stranger', 'stranger@hillside.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($stranger, 'administrator');
        $this->actingAs($stranger)->get(route('sparql-questions.index'))->assertOk()->assertDontSee('Which record sets are there?');
        $this->post(route('sparql-questions.forget', $example))->assertNotFound();

        // Forgotten by the institution, it is no longer given.
        $this->actingAs($this->archivist)->post(route('sparql-questions.forget', $example))->assertRedirect(route('sparql-questions.index'));
        $this->assertSame(0, SparqlExample::count());
    }

    public function test_nothing_is_offered_while_the_module_is_off(): void
    {
        config(['workspace.modules' => '']);
        AiSetting::updateOrCreate(['institution_id' => $this->institution->id], ['enabled' => true]);
        $this->actingAs($this->archivist)->get(route('sparql-questions.index'))->assertNotFound();
        $this->post(route('sparql-questions.ask'), ['question' => 'Which record sets are there?'])->assertNotFound();
        $this->assertSame([], $this->gatewayCalls());
    }
}
