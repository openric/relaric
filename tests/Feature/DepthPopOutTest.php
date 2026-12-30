<?php

// RelaRiC - the depth pop-out (openric/relaric#67, after Heratio's DepthPopOut1857Test), against a gateway that answers as
// Heratio's depth contract says: a batch is made through the gateway in GPU hours only, each map recorded with its model,
// version and licence and a receipt in the chain of inferences; a model whose licence does not allow commercial use is
// refused and its map not stored; a gateway without the depth route leaves the queue as it was; documents, text-heavy
// images and embargoed records are never sent; a map waits for review, and one switched off shows no Depth mode; the map
// goes only to who may have the image's reference copy; and nothing is offered while the module is off.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Ai\DepthMaps;
use App\Description\InstantiationService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\AiInference;
use App\Models\AiSetting;
use App\Models\Concept;
use App\Models\DepthMap;
use App\Models\Instantiation;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use App\Vocabulary\SkosImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Imagick;
use ImagickPixel;
use Tests\TestCase;

class DepthPopOutTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private User $editor;

    private RecordResource $album;

    private Instantiation $photo;

    private string $licence = 'apache-2.0';

    private int $status = 200;

    /** @var list<array> what the gateway was sent */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        config(['workspace.ai.gateway_key' => 'test-key', 'workspace.ai.gateway_url' => 'https://ai.example.org/ai/v1', 'workspace.modules' => 'depth',
            'workspace.depth.path' => storage_path('framework/testing/depth-maps')]);
        $this->travelTo(CarbonImmutable::parse('2026-12-30 10:00', 'Africa/Johannesburg'));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://riverside.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->editor = app(AccountService::class)->create($this->institution, 'Editor', 'editor@riverside.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->editor, 'administrator');
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $this->album = app(RecordService::class)->create($this->institution, self::LEVEL.'file', 'Photographs of the harbour', 'en', null, $holder, 'PH');
        $this->photo = $this->picture($this->album, 'harbour.jpg', 'The harbour');
        Http::fake(function (ClientRequest $request) {
            $this->sent[] = [(string) parse_url($request->url(), PHP_URL_PATH), $request->data()];
            if ($this->status !== 200) {
                return Http::response(['detail' => 'Not Found'], $this->status);
            }
            $depth = new Imagick;
            $depth->newPseudoImage(300, 200, 'gradient:white-black');
            $depth->setImageFormat('png');

            return Http::response(['depth_png' => base64_encode($depth->getImageBlob()), 'width' => 300, 'height' => 200, 'model' => 'depth-anything-v2-small',
                'model_version' => '2.0.1', 'licence' => $this->licence]);
        });
    }

    private function picture(RecordResource $record, string $name, string $title): Instantiation
    {
        $image = new Imagick;
        $image->newImage(300, 200, new ImagickPixel('#6688aa'));
        $image->setImageFormat('jpeg');
        $path = tempnam(sys_get_temp_dir(), 'photo').'.jpg';
        file_put_contents($path, $image->getImageBlob());

        return app(InstantiationService::class)->upload($record, $path, $name, 'en', $title, null, 'online', $this->editor);
    }

    private function switchOn(bool $review = true): void
    {
        AiSetting::updateOrCreate(['institution_id' => $this->institution->id], ['enabled' => true, 'depth_enabled' => true, 'depth_ai_enabled' => true, 'depth_require_review' => $review]);
    }

    public function test_a_batch_is_made_through_the_gateway_with_model_version_and_receipt(): void
    {
        $this->switchOn();
        foreach (range(2, 4) as $n) {
            $this->picture($this->album, "harbour-$n.jpg", "The harbour $n");
        }
        $letter = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'Letter about the harbour', 'en', $this->album, null, 'L1');
        $page = $this->picture($letter, 'letter.jpg', 'Page one');
        app(InstantiationService::class)->describe($page, ['instantiation-transcript' => str_repeat('The harbour master writes about the new pier. ', 10)], 'en', $this->editor);

        $this->actingAs($this->editor)->post(route('depth.queue-unit', $this->album))->assertSessionHas('status', fn ($s) => str_contains($s, '4 images queued and 1 skipped'));
        $this->assertStringContainsString('Text-heavy image', DepthMap::where('instantiation_id', $page->id)->value('error'));

        // At night nothing is sent and the queue is kept.
        $this->travelTo(CarbonImmutable::parse('2026-12-30 19:00', 'Africa/Johannesburg'));
        $this->artisan('relaric:depth:make')->expectsOutputToContain('Outside GPU hours')->assertSuccessful();
        $this->assertSame([], $this->sent);
        $this->travelTo(CarbonImmutable::parse('2026-12-30 10:00', 'Africa/Johannesburg'));
        $this->artisan('relaric:depth:make')->assertSuccessful();

        $this->assertCount(4, $this->sent);
        [$path, $body] = $this->sent[0];
        $this->assertSame(['/ai/v1/vision/depth', 'depth-anything-v2-small', 'png'], [$path, $body['model'], $body['output']]);
        $this->assertNotFalse(base64_decode($body['image'], true));
        $ready = DepthMap::whereHas('status', fn ($q) => $q->where('notation', 'ready'))->get();
        $this->assertCount(4, $ready);
        $map = $ready->firstWhere('instantiation_id', $this->photo->id);
        $this->assertSame(['depth-anything-v2-small', '2.0.1', 'apache-2.0', 'pending'], [$map->model, $map->model_version, $map->model_licence, $map->review->notation]);
        $this->assertFileExists(app(DepthMaps::class)->path($map));
        $inference = AiInference::findOrFail($map->inference_id);
        $this->assertSame(['depth', 'depth-anything-v2-small', '2.0.1'], [$inference->service->notation, $inference->model, $inference->model_version]);
        $this->assertStringStartsWith('depth map ', $inference->output_excerpt, 'the map itself stays out of the log');
    }

    public function test_a_licence_not_for_commercial_use_is_refused_and_a_missing_route_keeps_the_queue(): void
    {
        $this->switchOn();
        $this->status = 404;
        app(DepthMaps::class)->queue($this->photo, $this->editor);
        $result = app(DepthMaps::class)->process($this->institution, 10);
        $this->assertNotNull($result['unavailable']);
        $this->assertSame('queued', DepthMap::sole()->status->notation, 'kept for the next run');

        $this->status = 200;
        $this->licence = 'cc-by-nc-4.0';
        app(DepthMaps::class)->process($this->institution, 10);
        $map = DepthMap::sole()->fresh(['status']);
        $this->assertSame('failed', $map->status->notation);
        $this->assertStringContainsString('cc-by-nc-4.0', $map->error);
        $this->assertNull($map->storage_path, 'the map was not stored');
    }

    public function test_documents_and_embargoed_records_are_never_sent(): void
    {
        $this->switchOn();
        $maps = app(DepthMaps::class);
        $text = Concept::where('iri', 'https://workspace.openric.org/vocab/dcmi-type/text')->valueOrFail('id');
        $this->album->resourceTypes()->create(['type_id' => $text, 'institution_id' => $this->institution->id]);
        $this->assertStringContainsString('Excluded as a document', (string) $maps->queue($this->photo->fresh(), $this->editor)['reason']);
        // The archivist includes it after all.
        $maps->review(DepthMap::sole(), 'include', $this->editor);
        $this->assertTrue($maps->queue($this->photo->fresh(), $this->editor)['queued']);
        $this->album->resourceTypes()->delete();

        $this->assertNull($maps->restriction($this->album));
        $this->assertSame([], $this->sent);
    }

    public function test_review_decides_what_readers_see_and_the_map_follows_the_image(): void
    {
        $this->switchOn();
        app(DepthMaps::class)->queue($this->photo, $this->editor);
        app(DepthMaps::class)->process($this->institution, 10);
        $map = DepthMap::sole();
        $page = fn () => $this->actingAs($this->editor)->get(route('records.show', $this->album));

        // Waiting for review: staff preview it, readers get no Depth mode and no map.
        $page()->assertOk()->assertDontSee('data-depth-mode="depth"', false)->assertSee('Depth pop-out for this image');
        $this->actingAs($this->editor)->get(route('depth.map', $this->photo))->assertNotFound();
        $this->actingAs($this->editor)->get(route('depth.map', [$this->photo, 'preview' => 1]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($this->editor)->get(route('depth.show', $this->photo))->assertOk()->assertSee('depth-anything-v2-small')->assertSee('Computed effect');

        $this->actingAs($this->editor)->post(route('depth.review', $map), ['action' => 'accept'])->assertRedirect();
        $page()->assertSee('data-depth-mode="depth"', false)->assertSee('It is not part of the original.');
        $this->actingAs($this->editor)->get(route('depth.map', $this->photo))->assertOk();

        // The public: only once the record and the image are published.
        auth()->logout();
        $this->get(route('discover.depth-map', $this->photo))->assertNotFound();
        foreach ([$this->album->repository, $this->album, $this->photo] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
        $this->get(route('discover.depth-map', $this->photo))->assertOk();
        $this->get(route('discover.record', $this->album->id))->assertOk()->assertSee('data-depth-mode="depth"', false)->assertSee(route('discover.depth-map', $this->photo), false);

        // Switched off: no Depth mode anywhere.
        $this->actingAs($this->editor)->post(route('depth.review', $map), ['action' => 'switch-off'])->assertRedirect();
        auth()->logout();
        $this->get(route('discover.record', $this->album->id))->assertOk()->assertDontSee('data-depth-mode="depth"', false);
        $this->get(route('discover.depth-map', $this->photo))->assertNotFound();
    }

    public function test_an_uploaded_map_is_shown_and_the_module_off_offers_nothing(): void
    {
        AiSetting::updateOrCreate(['institution_id' => $this->institution->id], ['depth_enabled' => true]);
        $depth = new Imagick;
        $depth->newPseudoImage(300, 200, 'gradient:white-black');
        $depth->setImageFormat('png');
        $path = tempnam(sys_get_temp_dir(), 'depth').'.png';
        file_put_contents($path, $depth->getImageBlob());
        $this->actingAs($this->editor)->post(route('depth.upload', $this->photo), ['depth_map' => new UploadedFile($path, 'depth.png', 'image/png', null, true)])->assertSessionHasNoErrors();
        $map = DepthMap::sole();
        $this->assertTrue($map->manual);
        $this->assertSame('accepted', $map->review->notation);
        $this->actingAs($this->editor)->get(route('depth.map', $this->photo))->assertOk();
        $this->assertSame([], $this->sent, 'an upload asks no model');

        config(['workspace.modules' => '']);
        $this->actingAs($this->editor)->get(route('records.show', $this->album))->assertOk()->assertDontSee('data-depth-mode', false)->assertDontSee('Depth pop-out for this image');
        $this->actingAs($this->editor)->get(route('depth.index'))->assertNotFound();
    }
}
