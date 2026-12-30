<?php

// RelaRiC - listen to descriptions and transcriptions (openric/relaric#62, after Heratio's ListenTts1853Test), against a
// gateway that answers with audio: a published description in Setswana with a voice plays aloud, each piece made once
// and kept; a field the reader may not see is never in the audio; a language with no voice says so and is not read in
// another voice; a transcript is read only to who may have the reference copy; the voices page maps languages; and
// nothing is offered while the module is off.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\InstantiationService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\AiInference;
use App\Models\AiSetting;
use App\Models\Concept;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\TtsVoice;
use App\Models\User;
use App\Support\Vocab;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ListenTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private User $editor;

    private RecordResource $letter;

    /** @var list<array> what the gateway was sent */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        config(['workspace.ai.gateway_key' => 'test-key', 'workspace.ai.gateway_url' => 'https://ai.example.org/ai/v1', 'workspace.modules' => 'listen']);
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://riverside.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->editor = app(AccountService::class)->create($this->institution, 'Editor', 'editor@riverside.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->editor, 'administrator');
        AiSetting::updateOrCreate(['institution_id' => $this->institution->id], ['enabled' => true]);
        TtsVoice::create(['institution_id' => $this->institution->id, 'language' => 'tn', 'voice' => 'tn_ZA-setswana-medium']);
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $this->letter = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'Lokwalo ka ga borogo', 'tn', null, $holder, 'L1');
        app(RecordService::class)->describe($this->letter, ['scope-and-content' => 'Kgosi o kwalela lekgotla ka ga borogo jo bosha.', 'conditions-governing-access' => 'Go bulegile.'], 'tn');
        Http::fake(function (ClientRequest $request) {
            $this->sent[] = [(string) parse_url($request->url(), PHP_URL_PATH), $request->data()];

            return Http::response('RIFF'.str_repeat("\0", 200), 200, ['Content-Type' => 'audio/wav']);
        });
    }

    private function publish(array $entities): void
    {
        foreach ($entities as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
    }

    public function test_a_published_setswana_description_plays_aloud_and_each_piece_is_made_once(): void
    {
        $this->publish([$this->letter->repository, $this->letter]);
        $script = $this->getJson(route('discover.records.listen.script', $this->letter->id))->assertOk()->json();
        $this->assertSame(['tn', true, null], [$script['language'], $script['has_voice'], $script['message']]);
        $this->assertSame('Lokwalo ka ga borogo', $script['segments'][0]['text']);
        $this->assertStringContainsString('lekgotla', collect($script['segments'])->pluck('text')->implode(' '));
        $this->assertArrayNotHasKey('voice', $script);

        $this->get(route('discover.records.listen.audio', [$this->letter->id, 'seg' => 0]))->assertOk()->assertHeader('Content-Type', 'audio/wav');
        $this->assertSame(['/ai/v1/tts', 'Lokwalo ka ga borogo', 'tn_ZA-setswana-medium'], [$this->sent[0][0], $this->sent[0][1]['text'], $this->sent[0][1]['voice']]);
        $this->get(route('discover.records.listen.audio', [$this->letter->id, 'seg' => 0]))->assertOk();
        $this->assertCount(1, $this->sent, 'the second time comes from the disk');
        $inference = AiInference::sole();
        $this->assertSame(['tts', 'tn_ZA-setswana-medium'], [$inference->service->notation, $inference->model]);
        $this->assertStringStartsWith('speech, ', $inference->output_excerpt, 'the audio stays out of the log');
        $this->get(route('discover.records.listen.audio', [$this->letter->id, 'seg' => 99]))->assertNotFound();
        $this->get(route('discover.records.listen.audio', [$this->letter->id, 'seg' => 0, 'language' => 'not a language']))->assertSessionHasErrors('language');
    }

    public function test_a_field_the_reader_may_not_see_is_never_read(): void
    {
        $this->publish([$this->letter->repository, $this->letter]);
        $draft = Concept::where('iri', Vocab::valueState('draft'))->valueOrFail('id');
        $this->letter->descriptionValues()->where('value', 'Go bulegile.')->update(['state_id' => $draft]);

        $public = collect($this->getJson(route('discover.records.listen.script', $this->letter->id))->json('segments'))->pluck('text')->implode(' ');
        $this->assertStringNotContainsString('Go bulegile', $public);
        $staff = collect($this->actingAs($this->editor)->getJson(route('records.listen.script', $this->letter))->assertOk()->json('segments'))->pluck('text')->implode(' ');
        $this->assertStringContainsString('Go bulegile', $staff, 'staff who see drafts hear them');
    }

    public function test_a_language_without_a_voice_says_so_and_a_transcript_needs_the_reference_copy(): void
    {
        app(RecordService::class)->describe($this->letter, ['scope-and-content' => 'The chief writes to the council about the new bridge.'], 'en');
        $script = $this->actingAs($this->editor)->getJson(route('records.listen.script', [$this->letter, 'language' => 'en']))->assertOk()->json();
        $this->assertFalse($script['has_voice']);
        $this->assertStringContainsString('No voice is set up for English', $script['message']);
        $this->actingAs($this->editor)->get(route('records.listen.audio', [$this->letter, 'seg' => 0, 'language' => 'en']))->assertStatus(409);
        $this->assertSame([], $this->sent, 'never read in another voice');

        $path = tempnam(sys_get_temp_dir(), 'page').'.txt';
        file_put_contents($path, 'page');
        // Available on request only: staff who may change the record have it, the public does not.
        $page = app(InstantiationService::class)->upload($this->letter, $path, 'page.txt', 'tn', 'Tsebe ya ntlha', null, 'on-request', $this->editor);
        app(InstantiationService::class)->describe($page, ['instantiation-transcript' => 'Kgosi o a kwala.'], 'tn', $this->editor);
        $staff = $this->actingAs($this->editor)->getJson(route('records.listen.script', [$this->letter, 'part' => 'transcription']))->assertOk()->json();
        $this->assertSame([1, 'Kgosi o a kwala.'], [$staff['pages'], $staff['segments'][0]['text']]);

        auth()->logout();
        $this->publish([$this->letter->repository, $this->letter]);
        $public = $this->getJson(route('discover.records.listen.script', [$this->letter->id, 'part' => 'transcription']))->assertOk()->json();
        $this->assertSame([], $public['segments'], 'the copy is on request only, so its transcript is not read to the public');
        $this->assertSame('This record has no transcription you can listen to.', $public['message']);
    }

    public function test_voices_are_mapped_and_the_module_off_offers_nothing(): void
    {
        $this->actingAs($this->editor)->get(route('ai.voices'))->assertOk()->assertSee('tn_ZA-setswana-medium', false);
        $this->actingAs($this->editor)->post(route('ai.voices.save'), ['rows' => [['language' => 'tn', 'voice' => ''], ['language' => 'af', 'voice' => 'af_ZA-google-medium', 'active' => '1']]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['af'], TtsVoice::pluck('language')->all());
        $this->actingAs($this->editor)->get(route('records.show', $this->letter))->assertOk()->assertSee('Listen to this record')->assertSee('not a recording of a person');

        config(['workspace.modules' => '']);
        $this->actingAs($this->editor)->get(route('records.show', $this->letter))->assertOk()->assertDontSee('Listen to this record');
        $this->actingAs($this->editor)->getJson(route('records.listen.script', $this->letter))->assertNotFound();
    }
}
