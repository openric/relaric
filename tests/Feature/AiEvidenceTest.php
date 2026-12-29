<?php

// RelaRiC - provable AI history and the evidence bundle (openric/relaric#59), on the issue's acceptance criteria: a
// bundle downloaded from RelaRiC verifies with the stand-alone verifier, run as its own process with no RelaRiC code;
// changing one byte of a receipt, a decision or a policy in it makes the check fail and names the item; and every
// contribution states its review status, in the panel and in the bundle. The public sees the history, the bundle and
// reviewers' names only as the institution chose.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Ai\Compliance;
use App\Ai\Gateway;
use App\Ai\Inferences;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\AiInference;
use App\Models\AiSystem;
use App\Models\Concept;
use App\Models\Institution;
use App\Models\Proposal;
use App\Models\RecordResource;
use App\Models\User;
use App\Proposals\ReviewService;
use App\Support\Vocab;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private User $admin;

    private RecordResource $letter;

    private RecordResource $other;

    private string $dir;

    /** @var array<string, Proposal> */
    private array $proposals = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->dir = sys_get_temp_dir().'/relaric-evidence-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://riverside.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Thandi Admin', 'admin@riverside.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $fonds = app(RecordService::class)->create($this->institution, self::LEVEL.'fonds', 'Riverside Parish Council records', 'en', null, $holder, 'RPC');
        $this->letter = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'Minutes of 3 May 1902', 'en', $fonds, null, '1');
        $this->other = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'Minutes of 4 June 1902', 'en', $fonds, null, '2');
        foreach ([$holder, $fonds, $this->letter] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->admin);
        }
        app(Compliance::class)->systems($this->institution);

        // Accepted as proposed, edited, rejected, still waiting, and an output nothing was proposed from.
        $this->proposals['accepted'] = $this->propose('summarize', 'The council met on 3 May 1902 about the bridge.');
        $this->infer($this->other, 'summarize', 'Another record, between them in the chain.');
        $this->proposals['edited'] = $this->propose('translate', 'Die raad het oor die brug vergader.');
        // The review policy of summarising changes: what follows was made under the new version.
        AiSystem::where('institution_id', $this->institution->id)->whereHas('service', fn ($q) => $q->where('notation', 'summarize'))->sole()->update(['dual_review_required' => true]);
        $this->proposals['rejected'] = $this->propose('summarize', 'A wrong summary.');
        $this->proposals['awaiting'] = $this->propose('summarize', 'Waiting for a person.');
        $this->infer($this->letter, 'annif', 'Bridges; Zürich; Ngiyabonga');
        $review = app(ReviewService::class);
        $review->accept($this->proposals['accepted'], $this->admin);
        $review->accept($this->proposals['edited'], $this->admin, ['value' => 'Die raad het op 3 Mei 1902 oor die brug vergader.']);
        $review->reject($this->proposals['rejected'], $this->admin, 'It names the wrong meeting.');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
        parent::tearDown();
    }

    private function infer(RecordResource $record, string $service, string $output): AiInference
    {
        return app(Inferences::class)->record(['institution_id' => $this->institution->id, 'service' => $service, 'model' => 'qwen3:8b', 'model_version' => '2026-11',
            'endpoint' => 'https://ai.example.org/ai/v1/ollama/api/chat', 'input' => 'the text of the record', 'output' => $output, 'subject' => $record,
            'field' => 'scope-and-content', 'succeeded' => true, 'user_id' => $this->admin->id]);
    }

    private function propose(string $service, string $value): Proposal
    {
        $inference = $this->infer($this->letter, $service, $value);

        return Proposal::create(['institution_id' => $this->institution->id, 'record_resource_id' => $this->letter->id,
            'kind_id' => Concept::where('iri', Vocab::PROPOSAL_KINDS.'value')->value('id'), 'element_id' => Concept::where('iri', Vocab::DESCRIPTION_ELEMENTS.'scope-and-content')->value('id'),
            'language' => 'en', 'value' => $value, 'status_id' => Concept::where('iri', Vocab::ASSERTION_STATUSES.'proposed')->value('id'), 'origin_label' => 'ai-summary',
            'proposed_by_id' => $this->admin->id, 'inference_id' => $inference->id]);
    }

    /** Run the stand-alone verifier on a bundle, as its own process. */
    private function verify(array|string $bundle, ?string $keys = null): array
    {
        file_put_contents("$this->dir/bundle.json", is_string($bundle) ? $bundle : json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $keys ??= $this->get(route('evidence.keys'))->assertOk()->getContent();
        file_put_contents("$this->dir/keys.json", $keys);
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(base_path('tools/evidence-verifier/verify.php')).' '.escapeshellarg("$this->dir/bundle.json")
            .' --keys '.escapeshellarg("$this->dir/keys.json").' 2>&1', $out, $code);

        return [$code, implode("\n", $out)];
    }

    private function bundle(): array
    {
        return $this->actingAs($this->admin)->get(route('records.ai-evidence', $this->letter))->assertOk()->assertHeader('Content-Type', 'application/json')->json();
    }

    public function test_the_bundle_verifies_offline_and_states_every_status(): void
    {
        $bundle = $this->bundle();
        [$code, $out] = $this->verify($bundle);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('VERIFIED', $out);
        $this->assertStringNotContainsString('NOTE', $out, 'no warning: keys compared, chain complete');

        $contributions = collect($bundle['items'])->where('type', 'contribution');
        $this->assertEqualsCanonicalizing(['accepted', 'edited', 'rejected', 'awaiting_review', 'not_reviewed'], $contributions->pluck('review.status')->all());
        $this->assertCount(5, $contributions, 'the other record\'s inference is not in it');
        $this->assertSame(['Thandi Admin'], collect($bundle['items'])->where('type', 'decision')->pluck('by')->unique()->values()->all());
        // Two versions of the summarising policy, each named by the contributions made under it.
        $policies = collect($bundle['items'])->where('type', 'policy')->where('service', 'summarize');
        $this->assertCount(2, $policies);
        $this->assertCount(2, $contributions->where('service', 'summarize')->pluck('review.policy')->unique());
        // The chain links run through the other record's receipt too.
        $this->assertSame($bundle['manifest']['chain']['last'] - $bundle['manifest']['chain']['first'] + 1, count($bundle['chain_links']));

        $this->get(route('records.show', $this->letter))->assertOk()->assertSee('AI history')->assertSee('Edited by a person')->assertSee('Rejected by a person')
            ->assertSee('Awaiting review')->assertSee('Not reviewed: nothing was proposed from it')->assertSee('Die raad het op 3 Mei 1902 oor die brug vergader.')
            ->assertSee(route('records.ai-evidence', $this->letter), false);
    }

    public function test_one_changed_byte_fails_and_names_the_item(): void
    {
        $bundle = $this->bundle();
        $json = json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $receipt = collect($bundle['receipts'])->firstWhere('payload.output_excerpt', 'A wrong summary.');
        [$code, $out] = $this->verify(str_replace('A wrong summary.', 'A wrong summarY.', $json));
        $this->assertSame(1, $code);
        $this->assertStringContainsString("receipt seq {$receipt['seq']}: changed", $out);

        $decision = 'decision:'.$this->proposals['rejected']->id;
        [, $out] = $this->verify(str_replace('It names the wrong meeting.', 'It names the right meeting.', $json));
        $this->assertStringContainsString("$decision: changed since the bundle was signed", $out);

        $policyId = collect($bundle['items'])->filter(fn ($i) => ($i['type'] ?? '') === 'policy')->keys()->first();
        $tampered = $bundle;
        $tampered['items'][$policyId]['policy']['requires_human_review'] = false;
        [, $out] = $this->verify($tampered);
        $this->assertStringContainsString("$policyId: changed since the bundle was signed", $out);

        $tampered = $bundle;
        array_splice($tampered['chain_links'], 1, 1);
        [, $out] = $this->verify($tampered);
        $this->assertStringContainsString('chain: the number of links differs', $out);

        // Keys other than the institution's published ones: the signer is unknown.
        $other = sodium_crypto_sign_publickey(sodium_crypto_sign_keypair());
        [$code, $out] = $this->verify($bundle, json_encode(['keys' => [['kid' => substr(hash('sha256', $other), 0, 16), 'public_key_hex' => bin2hex($other)]]]));
        $this->assertSame(1, $code);
        $this->assertStringContainsString('unknown key - not in the published key list', $out);
    }

    public function test_the_public_sees_only_what_the_institution_chose(): void
    {
        $page = fn () => $this->get(route('discover.record', $this->letter->id))->assertOk();
        $page()->assertDontSee('AI history');
        $this->get(route('discover.record.ai-evidence', $this->letter->id))->assertNotFound();

        $settings = app(Gateway::class)->settings($this->institution->id);
        $settings->fill(['evidence_public' => true])->save();
        $page()->assertSee('AI history')->assertSee('Edited by a person')->assertDontSee('What it proposed')->assertDontSee('Thandi Admin')
            ->assertDontSee('It names the wrong meeting.')->assertDontSee(route('discover.record.ai-evidence', $this->letter->id), false);
        $this->get(route('discover.record.ai-evidence', $this->letter->id))->assertNotFound();

        $settings->fill(['evidence_public_bundle' => true])->save();
        $bundle = $this->get(route('discover.record.ai-evidence', $this->letter->id))->assertOk()->json();
        $this->assertSame(['withheld'], collect($bundle['items'])->where('type', 'decision')->pluck('by')->unique()->values()->all());
        $this->assertSame(0, $this->verify($bundle)[0]);
        $this->get(route('discover.record.ai-evidence', $this->other->id))->assertNotFound();

        $settings->fill(['evidence_public_names' => true])->save();
        $page()->assertSee('by Thandi Admin', false);

        // The verifier runs only its own script and reaches nothing; the explainer and the keys answer anyone.
        $verifier = $this->get(route('evidence.verifier'))->assertOk()->assertSee('relaric-evidence-bundle');
        $this->assertMatchesRegularExpression("/^default-src 'none'; script-src 'sha256-[^']+'; style-src 'sha256-[^']+'; connect-src 'none'/", $verifier->headers->get('Content-Security-Policy'));
        $this->get(route('evidence.about'))->assertOk()->assertSee('What it does not prove');
        $this->assertSame(substr(hash('sha256', hex2bin($this->get(route('evidence.keys'))->json('keys.0.public_key_hex'))), 0, 16), $this->get(route('evidence.keys'))->json('keys.0.kid'));
    }
}
