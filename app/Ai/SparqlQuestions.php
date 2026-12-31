<?php

// RelaRiC - a question in words written as a SPARQL query through the AHG AI gateway (openric/relaric#85, an idea from
// FieldArchive, which has no licence, so no code of it is used): the model is given the links the published graph
// actually holds, the general examples of Explore the graph, and the institution's own corrected queries, the ones
// nearest the question first, so it learns the institution's ways of recording things. It only writes: nothing is run
// until the person reads the query and chooses Run. A query the person corrected before running it is kept for the
// institution, with the question and what the model had written, as an example for later questions. Each call is kept
// in the chained, signed log of inferences as the "sparql" service, and is refused while AI is off, without a gateway
// key, over the month's limit, or halted in the AI register.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Ai;

use App\Federation\SparnaturalConfig;
use App\Federation\TripleStore;
use App\Http\Controllers\SparqlController;
use App\Models\Institution;
use App\Models\SparqlExample;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class SparqlQuestions
{
    /** The institution's corrected queries given to the model with each question, nearest first. */
    public const EXAMPLES = 8;

    /** How many links of the published graph are named in the prompt. */
    private const LINKS = 80;

    /** Rows of an answer shown. */
    public const ROWS = 200;

    private const PREFIXES = ['rico' => 'https://www.ica.org/standards/RiC/ontology#', 'openricx' => 'https://openric.org/ns/ext/v1#',
        'rdfs' => 'http://www.w3.org/2000/01/rdf-schema#', 'xsd' => 'http://www.w3.org/2001/XMLSchema#', 'skos' => 'http://www.w3.org/2004/02/skos/core#'];

    private const INSTRUCTIONS = <<<'TXT'
You write one SPARQL 1.1 query that answers a question about an archive's published catalogue, described in RiC-O 1.1 (Records in Contexts).
RULES:
1. Write a SELECT query (or ASK when the question asks yes or no). Never an update, never SERVICE, never FROM or GRAPH: the query is asked of every published entity together.
2. Use the prefixes given. Prefer the classes and properties listed under LINKS, which the catalogue really holds.
3. Where the EXAMPLES of this institution show how it records something, do it the same way.
4. Add rdfs:label, rico:title or rico:name of the entities where it helps a reader, and LIMIT 100 unless the question asks for a count.
5. Answer with the query only, no explanation and no code fence.
TXT;

    public function __construct(private Gateway $gateway) {}

    /** Why the institution may not ask now, or null. */
    public function refusal(string $institutionId): ?string
    {
        return $this->gateway->refusal($institutionId, 'sparql');
    }

    /**
     * Write the question as a query; nothing is run. The query, whether the endpoint would run it, the inference that
     * recorded the call and how many of the institution's examples were given.
     *
     * @return array{query: string, runnable: bool, inference_id: string, examples: int}
     *
     * @throws AiUnavailable
     */
    public function write(Institution $institution, User $user, string $question): array
    {
        $question = trim($question);
        ($question !== '' && mb_strlen($question) <= 1000) || throw new InvalidArgumentException(__('Ask a question of at most 1000 characters.'));
        if ($reason = $this->refusal($institution->id)) {
            throw new AiUnavailable($reason);
        }
        $examples = $this->nearest($institution->id, $question);
        $model = $this->gateway->settings($institution->id)->chat_model ?: (string) config('workspace.ai.chat_model');
        $prompt = $this->prompt($question, $examples);
        $call = $this->gateway->call($institution, 'sparql', 'ollama/api/chat',
            ['model' => $model, 'stream' => false, 'think' => false, 'options' => ['temperature' => 0], 'messages' => [['role' => 'user', 'content' => $prompt]]],
            ['field' => 'sparql', 'user' => $user, 'input' => $prompt, 'input_excerpt' => Str::limit($question, 400)],
            fn (array $answer) => ['output' => self::query((string) ($answer['message']['content'] ?? '')), 'model' => (string) ($answer['model'] ?? $model)]);
        $query = $call['read']['output'];

        return ['query' => $query, 'runnable' => SparqlController::runnable($query), 'inference_id' => $call['inference']->id, 'examples' => $examples->count()];
    }

    /** The prompt: the rules, the prefixes, the links the graph holds, the general examples and the institution's own. */
    public function prompt(string $question, Collection $examples): string
    {
        $prefixes = collect(self::PREFIXES)->map(fn ($ns, $p) => "PREFIX $p: <$ns>")->join("\n");
        $short = fn (string $iri) => collect(self::PREFIXES)->reduce(fn ($s, $ns, $p) => str_starts_with($s, $ns) ? $p.':'.substr($s, strlen($ns)) : $s, $iri);
        $links = collect(TripleStore::configured() ? Cache::remember('sparnatural:links', 3600, fn () => app(TripleStore::class)->links()) : [])
            ->keys()->map(fn ($l) => implode(' ', array_map($short, explode(' ', $l))))->filter(fn ($l) => ! str_contains($l, '://'))->take(self::LINKS)->join("\n");
        $general = collect(app(SparnaturalConfig::class)->examples())->take(4);
        $own = $examples->map(fn (SparqlExample $e) => "Question: {$e->question}\nQuery:\n{$e->query}")->join("\n\n");

        return self::INSTRUCTIONS."\n\nPREFIXES:\n".$prefixes
            .($links !== '' ? "\n\nLINKS (class property class):\n".$links : '')
            .($general->isNotEmpty() ? "\n\nGENERAL EXAMPLES:\n".$general->map(fn ($e) => "Question: {$e['question']}\nQuery:\n{$e['query']}")->join("\n\n") : '')
            .($own !== '' ? "\n\nEXAMPLES OF THIS INSTITUTION (corrected by its staff; follow them):\n".$own : '')
            ."\n\nQUESTION: ".$question."\nQUERY:";
    }

    /** The query in a model's answer: thinking, code fences and any words before the query left out. */
    public static function query(string $answer): string
    {
        $text = Assist::withoutThinking($answer);
        if (preg_match('/```(?:sparql)?\s*(.*?)```/is', $text, $m)) {
            $text = $m[1];
        }
        if (preg_match('/\b(PREFIX|BASE|SELECT|ASK|CONSTRUCT|DESCRIBE)\b/i', $text, $m, PREG_OFFSET_CAPTURE)) {
            $text = substr($text, $m[0][1]);
        }

        return trim($text);
    }

    /** The institution's corrected queries, those sharing most words with the question first, then the newest. @return Collection<int, SparqlExample> */
    public function nearest(string $institutionId, string $question): Collection
    {
        $words = fn (string $s) => array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s)), fn ($w) => mb_strlen($w) > 2));
        $asked = $words($question);

        return SparqlExample::where('institution_id', $institutionId)->latest()->limit(500)->get()
            ->sortByDesc(fn (SparqlExample $e) => [count(array_intersect($asked, $words($e->question))), $e->created_at?->getTimestamp()])
            ->take(self::EXAMPLES)->values();
    }

    /**
     * Keep the query as the institution's example when the person changed what the model wrote; null when they did not
     * (an unchanged query teaches nothing new) or it is not one the endpoint would run.
     */
    public function keep(Institution $institution, User $user, string $question, string $query, ?string $written, ?string $inferenceId): ?SparqlExample
    {
        $same = fn (?string $a, ?string $b) => preg_replace('/\s+/', ' ', trim((string) $a)) === preg_replace('/\s+/', ' ', trim((string) $b));
        if (trim($question) === '' || $same($query, $written) || ! SparqlController::runnable(trim($query))) {
            return null;
        }

        return SparqlExample::create(['institution_id' => $institution->id, 'question' => mb_substr(trim($question), 0, 1000), 'query' => trim($query),
            'written' => $written !== null ? trim($written) : null, 'inference_id' => $inferenceId, 'created_by_id' => $user->id]);
    }

    /**
     * Run the query on the published graph, as the public endpoint would, and read its answer.
     *
     * @return array{vars: list<string>, rows: list<array<string, string>>, boolean: ?bool, total: int}
     */
    public function run(string $query): array
    {
        TripleStore::configured() || throw new InvalidArgumentException(__('No SPARQL endpoint is set up on this installation.'));
        SparqlController::runnable($query) || throw new InvalidArgumentException(__('Only a query is run here (SELECT, ASK, CONSTRUCT or DESCRIBE), never an update, and never one that asks another endpoint.'));
        $timeout = (int) config('workspace.sparql.timeout_seconds');
        try {
            $answer = TripleStore::client($timeout + 5)->withHeaders(['Accept' => 'application/sparql-results+json'])->asForm()
                ->post(TripleStore::dataset().'/query', ['query' => $query, 'timeout' => $timeout * 1000,
                    ...(SparqlController::namesGraphs($query) ? [] : ['default-graph-uri' => TripleStore::UNION_GRAPH])]);
        } catch (Throwable) {
            throw new InvalidArgumentException(__('The SPARQL endpoint did not answer in time.'));
        }
        $answer->successful() || throw new InvalidArgumentException(__('The SPARQL endpoint refused the query: :reason', ['reason' => Str::limit(trim(strip_tags($answer->body())), 300)]));
        $json = (array) $answer->json();
        $bindings = (array) ($json['results']['bindings'] ?? []);

        return ['vars' => array_values((array) ($json['head']['vars'] ?? [])), 'boolean' => isset($json['boolean']) ? (bool) $json['boolean'] : null, 'total' => count($bindings),
            'rows' => array_map(fn ($b) => array_map(fn ($v) => (string) ($v['value'] ?? ''), (array) $b), array_slice($bindings, 0, self::ROWS))];
    }
}
