<?php

// RelaRiC - 3D objects (roadmap phase 21, 3D only), after Heratio's ahg-3d-model: an STL, an OBJ in a ZIP and
// a GLB each get a GLB viewing copy and a thumbnail from Blender (where it is installed) and what they are made of; a
// Gaussian splat is recognised; a model is shown as its institution and then the model set it; a hotspot is a draft
// until the record is published, then is shown in the reader's language and is an annotation at a point in the model's
// IIIF manifest; a saved view is its reader's own unless published by who may change the description; the model's
// significant properties are in PREMIS; another institution's model does not exist.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\InstantiationService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Exchange\Premis;
use App\Files\HologramLayout;
use App\Files\Holograms;
use App\Files\Models3d;
use App\Files\ModelViews;
use App\Files\TrueScale;
use App\Jobs\MakeHologram;
use App\Jobs\MakeTurntable;
use App\Models\Instantiation;
use App\Models\Institution;
use App\Models\ModelHologramExport;
use App\Models\ModelHotspot;
use App\Models\ModelKiosk;
use App\Models\ModelKioskItem;
use App\Models\RecordResource;
use App\Models\User;
use App\Research\RightsPolicies;
use App\Rights\RightsService;
use App\Search\SearchIndex;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use ZipArchive;

class Model3dTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private User $editor;

    private User $reader;

    private RecordResource $item;

    private string $store;

    private string $work;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = sys_get_temp_dir().'/workspace-21-'.bin2hex(random_bytes(6));
        $this->work = $this->store.'-in';
        mkdir($this->work, 0700, true);
        config(['workspace.object_store' => $this->store]);
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Museum', 'base_iri' => 'https://museum.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $accounts = app(AccountService::class);
        $this->editor = $accounts->create($this->institution, 'Editor', 'editor@museum.example.org', 'correct horse battery staple');
        $accounts->grantTemplateRole($this->editor, 'editor');
        $this->reader = $accounts->create($this->institution, 'Reader', 'reader@museum.example.org', 'correct horse battery staple');
        $this->actingAs($this->editor);
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Museum', 'en', 'RM');
        $this->item = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'A carved box', 'en', null, $holder, 'B1');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->store).' '.escapeshellarg($this->work));
        parent::tearDown();
    }

    /** An ASCII STL of a unit cube: 12 triangles, 36 vertices. */
    private function cube(): string
    {
        $v = [[0, 0, 0], [1, 0, 0], [1, 1, 0], [0, 1, 0], [0, 0, 1], [1, 0, 1], [1, 1, 1], [0, 1, 1]];
        $faces = [[0, 2, 1], [0, 3, 2], [4, 5, 6], [4, 6, 7], [0, 1, 5], [0, 5, 4], [1, 2, 6], [1, 6, 5], [2, 3, 7], [2, 7, 6], [3, 0, 4], [3, 4, 7]];
        $out = "solid cube\n";
        foreach ($faces as $f) {
            $out .= "facet normal 0 0 0\n outer loop\n".implode('', array_map(fn ($i) => '  vertex '.implode(' ', $v[$i])."\n", $f))." endloop\nendfacet\n";
        }

        return $out."endsolid cube\n";
    }

    private function upload(string $name, string $content): Instantiation
    {
        file_put_contents($path = $this->work.'/'.$name, $content);

        return app(InstantiationService::class)->upload($this->item, $path, $name, 'en', 'The box, scanned', null, 'online', $this->editor)->fresh(['files.use']);
    }

    private function blender(): void
    {
        if (app(Models3d::class)->blender() === null) {
            $this->markTestSkipped('Blender is not on this machine');
        }
    }

    public function test_an_stl_and_an_obj_in_a_zip_become_glb_models_with_thumbnails_and_what_they_are_made_of(): void
    {
        $this->blender();
        $stl = $this->upload('box.stl', $this->cube());
        $this->assertSame('model/gltf-binary', $stl->file('reference')?->mime_type, 'a GLB made by Blender');
        $this->assertSame('image/png', $stl->file('thumbnail')?->mime_type, 'a thumbnail rendered by Blender');
        $this->assertSame(['stl', 12], [$stl->file('master')->model_properties['format'], $stl->file('master')->model_properties['face_count'] ?? null]);
        $this->assertContains('3D faces', array_keys(Premis::modelProperties($stl->file('master'))));

        $zip = new ZipArchive;
        $zip->open($this->work.'/box.zip', ZipArchive::CREATE);
        $zip->addFromString('box/box.obj', "mtllib box.mtl\nv 0 0 0\nv 1 0 0\nv 1 1 0\nv 0 1 0\nusemtl wood\nf 1 2 3\nf 1 3 4\n");
        $zip->addFromString('box/box.mtl', "newmtl wood\nKd 0.6 0.4 0.2\n");
        $zip->close();
        $obj = $this->upload('box.zip', (string) file_get_contents($this->work.'/box.zip'));
        $this->assertSame('model/gltf-binary', $obj->file('reference')?->mime_type, 'the OBJ the ZIP holds, with its materials');
        $this->assertSame(['zip', 2], [$obj->file('master')->model_properties['format'], $obj->file('master')->model_properties['face_count'] ?? null]);
    }

    public function test_a_gaussian_splat_is_recognised_and_not_converted(): void
    {
        $ply = "ply\nformat binary_little_endian 1.0\nelement vertex 1\nproperty float x\nproperty float f_dc_0\nend_header\n".pack('g2', 0, 0);
        file_put_contents($this->work.'/scene.ply', $ply);
        $this->assertSame('splat', app(Models3d::class)->format($this->work.'/scene.ply', 'scene.ply', 'application/octet-stream'));
        file_put_contents($this->work.'/mesh.ply', "ply\nformat ascii 1.0\nelement vertex 3\nproperty float x\nend_header\n0\n1\n2\n");
        $this->assertSame('ply', app(Models3d::class)->format($this->work.'/mesh.ply', 'mesh.ply', 'text/plain'));
        $this->assertNull(app(Models3d::class)->format($this->work.'/mesh.ply', 'notes.txt', 'text/plain'));
    }

    public function test_a_model_is_shown_as_its_institution_and_then_the_model_set_it(): void
    {
        $model = $this->model();
        $this->assertSame(['0deg 75deg 105%', '#5b6470', 'floor'], [($s = app(ModelViews::class)->settings($model))['camera_orbit'], $s['background_color'], $s['ar_placement']]);
        $admin = app(AccountService::class)->create($this->institution, 'Admin', 'admin@museum.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($admin, 'administrator');
        $this->actingAs($admin)->post(route('models.defaults.save'), ['background_color' => '#10373e', 'auto_rotate' => '1'])->assertSessionHasNoErrors();
        $this->actingAs($this->editor)->post(route('models.settings', $model), ['background_color' => '#ffffff', 'ar_placement' => 'wall', 'ar_enabled' => '1'])->assertSessionHasNoErrors();
        $s = app(ModelViews::class)->settings($model);
        $this->assertSame(['#ffffff', true, 'wall', true], [$s['background_color'], $s['auto_rotate'], $s['ar_placement'], $s['ar_enabled']], 'the model over the institution over Heratio\'s defaults');
        $this->actingAs($this->editor)->post(route('models.settings', $model), ['background_color' => 'red', 'ar_placement' => 'ceiling'])->assertSessionHasErrors(['background_color', 'ar_placement']);
        $this->actingAs($this->editor)->get(route('models.edit', $model))->assertOk()->assertSee('How it is shown')->assertSee('ar-placement="wall"', false);
    }

    public function test_a_hotspot_is_a_draft_until_the_record_is_published_then_shown_in_the_readers_language_and_in_iiif(): void
    {
        $model = $this->model();
        $this->actingAs($this->editor)->post(route('models.hotspots.store', $model), ['type' => 'damage', 'language' => 'en', 'title' => 'A crack', 'description' => 'Along the lid.',
            'position_x' => 0.5, 'position_y' => 1, 'position_z' => 0.25, 'normal_y' => 1])->assertSessionHasNoErrors();
        $hotspot = ModelHotspot::sole();
        $this->actingAs($this->editor)->post(route('models.hotspots.update', [$model, $hotspot]), ['type' => 'damage', 'language' => 'af', 'title' => "'n Kraak"])->assertSessionHasNoErrors();
        $this->actingAs($this->editor)->post(route('models.hotspots.store', $model), ['type' => 'nonsense', 'language' => 'en', 'title' => 'x', 'position_x' => 0, 'position_y' => 0, 'position_z' => 0])
            ->assertSessionHasErrors('type');
        $this->assertCount(1, app(ModelViews::class)->hotspots($model, true, ['en']));
        $this->assertCount(0, app(ModelViews::class)->hotspots($model, false, ['en']), 'a draft is not public');

        foreach ([$this->item, $model] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
        app(SearchIndex::class)->flush();
        $this->assertSame("'n Kraak", app(ModelViews::class)->hotspots($model, false, ['af', 'en'])->sole()['text']->title);
        auth()->logout();
        $this->get(route('discover.models.embed', [$model, 'lang' => 'en']))->assertOk()->assertSee('A crack')->assertSee('data-position="0.5m 1m 0.25m"', false);
        $manifest = $this->getJson(route('iiif.model3d', $model))->assertOk()->json();
        $this->assertSame('Model', $manifest['items'][0]['items'][0]['items'][0]['body']['type']);
        $annotation = $manifest['annotations'][0]['items'][0];
        $this->assertEquals(['PointSelector', 0.5, 1.0, 0.25], [$annotation['target']['selector']['type'], $annotation['target']['selector']['x'], $annotation['target']['selector']['y'], $annotation['target']['selector']['z']]);
        $this->assertEqualsCanonicalizing(['en', 'af'], array_column($annotation['body'], 'language'));

        app(PublicationService::class)->apply($model, 'withdraw', null, false, $this->editor);
        $this->assertCount(0, app(ModelViews::class)->hotspots($model->fresh(), false, ['en']), 'withdrawn with its instantiation');
    }

    public function test_a_saved_view_is_its_readers_own_unless_published_by_staff(): void
    {
        $model = $this->model();
        app(PublicationService::class)->apply($this->item, 'publish', null, false, $this->editor);
        $this->actingAs($this->reader)->postJson(route('models.bookmarks.store', $model), ['name' => 'Lid', 'camera_orbit' => '0deg 30deg 2m', 'is_public' => true])->assertCreated();
        $this->actingAs($this->editor)->postJson(route('models.bookmarks.store', $model), ['name' => 'Front', 'camera_orbit' => '0deg 75deg 105%', 'is_public' => true])->assertCreated();
        $this->assertSame([['Front', true], ['Lid', false]], collect($this->actingAs($this->reader)->getJson(route('models.bookmarks', $model))->json('bookmarks'))->map(fn ($b) => [$b['name'], $b['is_public']])->all(),
            'a reader cannot publish a view');
        $this->assertSame(['Front'], array_column($this->actingAs($this->editor)->getJson(route('models.bookmarks', $model))->json('bookmarks'), 'name'), 'nor see another reader\'s');
        auth()->logout();
        $this->postJson(route('models.bookmarks.store', $model), ['name' => 'x', 'camera_orbit' => 'auto auto auto'])->assertUnauthorized();
    }

    public function test_a_turntable_is_made_on_the_files_queue_and_another_institutions_model_does_not_exist(): void
    {
        $model = $this->model();
        Queue::fake();
        $this->actingAs($this->editor)->post(route('models.turntable', $model))->assertRedirect();
        Queue::assertPushedOn('files', MakeTurntable::class);

        $other = Institution::create(['name' => 'Hill Archives', 'base_iri' => 'https://hill.example.org']);
        app(RoleService::class)->seedDefaults($other);
        $theirs = app(AccountService::class)->create($other, 'Theirs', 'admin@hill.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($theirs, 'administrator');
        $this->actingAs($theirs)->get(route('models.edit', $model))->assertNotFound();
        $this->actingAs($theirs)->getJson(route('models.bookmarks', $model))->assertNotFound();
        $this->actingAs($this->reader)->get(route('models.edit', $model))->assertForbidden();
        auth()->logout();
        $this->get(route('discover.models.embed', $model))->assertNotFound();
        $this->get(route('iiif.model3d', $model))->assertNotFound();
    }

    public function test_a_model_floats_or_scrolls_in_as_set_and_offers_a_qr_code_to_view_it_in_your_room(): void
    {
        $model = $this->model();
        $this->assertSame(['standard', 24, 'scale_forward', true], [($s = app(ModelViews::class)->settings($model))['presentation_mode'], $s['float_height_px'], $s['scroll_behaviour'], $s['ar_qr_enabled']]);
        $this->actingAs($this->editor)->post(route('models.settings', $model), ['presentation_mode' => 'hovering', 'float_height_px' => 500])->assertSessionHasErrors(['presentation_mode', 'float_height_px']);
        $this->actingAs($this->editor)->post(route('models.settings', $model), ['presentation_mode' => 'float', 'float_height_px' => '40', 'float_period_s' => '8',
            'scroll_behaviour' => 'rise_forward', 'ar_enabled' => '1'])->assertSessionHasNoErrors();
        $s = app(ModelViews::class)->settings($model->fresh());
        $this->assertSame(['float', 40, 8.0, 'rise_forward'], [$s['presentation_mode'], $s['float_height_px'], $s['float_period_s'], $s['scroll_behaviour']]);
        $this->actingAs($this->editor)->get(route('models.edit', $model))->assertOk()->assertSee(__('How the model is presented'));

        // Not yet public: no QR code (the phone is not signed in) and no AR page.
        $page = $this->get(route('records.show', $this->item))->assertOk();
        $page->assertSee('data-ahg-3d-presentation', false)->assertSee('&quot;mode&quot;:&quot;float&quot;', false)->assertSee(__('Pause motion'))->assertDontSee('data-ahg-3d-qr', false);
        auth()->logout();
        $this->get(route('discover.models.ar', $model))->assertNotFound();

        foreach ([$this->item, $model] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
        app(SearchIndex::class)->flush();
        $embed = $this->get(route('discover.models.embed', $model))->assertOk();
        $embed->assertSee('data-ahg-3d-qr', false)->assertSee('data:image/svg+xml;base64,', false)->assertSee(route('discover.models.ar', $model));
        $this->get(route('discover.models.embed', [$model, 'mode' => 'scroll_in']))->assertOk()->assertSee('&quot;mode&quot;:&quot;scroll_in&quot;', false)->assertDontSee(__('Pause motion'));
        $this->get(route('discover.models.embed', [$model, 'mode' => 'nonsense']))->assertOk()->assertSee('&quot;mode&quot;:&quot;float&quot;', false);
        $this->get(route('discover.models.ar', $model))->assertOk()->assertSee('ar-placement="floor"', false)->assertSee(__('Open in your room'))->assertSee(route('discover.file', $model->file('reference') ?? $model->file('master')));

        // The QR code can be turned off; with AR off there is no AR page at all.
        $this->actingAs($this->editor)->post(route('models.settings', $model), ['presentation_mode' => 'float', 'ar_enabled' => '1', 'ar_qr_enabled' => '0'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('discover.models.embed', $model))->assertOk()->assertDontSee('data-ahg-3d-qr', false);
        $this->actingAs($this->editor)->post(route('models.settings', $model), ['ar_enabled' => '0'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('discover.models.ar', $model))->assertNotFound();
    }

    public function test_a_model_opens_in_a_headset_at_the_size_its_extent_records_for_who_may_see_it(): void
    {
        $model = $this->model();
        app(RecordService::class)->describe($this->item, ['extent' => '1 box, 32 x 20 x 11 cm'], 'en', $this->editor);
        $this->actingAs($this->editor)->post(route('models.hotspots.store', $model), ['type' => 'damage', 'language' => 'en', 'title' => 'A crack', 'description' => 'Along the lid.',
            'position_x' => 0.5, 'position_y' => 1, 'position_z' => 0.25])->assertSessionHasNoErrors();

        // Staff see their own unpublished model in the headset, from the file address that checks them.
        $page = $this->actingAs($this->editor)->get(route('discover.models.xr', $model))->assertOk()->assertSee(__('Enter headset view'))->assertSee('32 x 11 cm', false);
        $config = json_decode(html_entity_decode($this->between($page->getContent(), 'data-config="', '"')), true);
        $this->assertSame(['mesh', ['w' => 0.2, 'h' => 0.32, 'd' => 0.11, 'source' => 'record'], 3], [$config['kind'], $config['dimensions'], $config['enlarge']]);
        $this->assertSame(route('files.show', $model->file('reference') ?? $model->file('master')), $config['url']);
        $this->assertEquals(['A crack', [0.5, 1.0, 0.25]], [$config['hotspots'][0]['title'], $config['hotspots'][0]['position']]);
        $this->get(route('records.show', $this->item))->assertOk()->assertSee('data-ahg-3d-xr', false)->assertSee(__('View in headset'));

        // The public only once it is published, from the public file address, with published hotspots only.
        auth()->logout();
        $this->get(route('discover.models.xr', $model))->assertNotFound();
        foreach ([$this->item, $model] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
        app(SearchIndex::class)->flush();
        $config = json_decode(html_entity_decode($this->between($this->get(route('discover.models.xr', $model))->assertOk()->getContent(), 'data-config="', '"')), true);
        $this->assertSame(route('discover.file', $model->file('reference') ?? $model->file('master')), $config['url']);

        // Turned off for the model: no page and no button.
        $this->actingAs($this->editor)->post(route('models.settings', $model), ['xr_enabled' => '0', 'xr_enlarge_factor' => '99'])->assertSessionHasErrors('xr_enlarge_factor');
        $this->actingAs($this->editor)->post(route('models.settings', $model), ['xr_enabled' => '0'])->assertSessionHasNoErrors();
        $this->get(route('records.show', $this->item))->assertOk()->assertDontSee('data-ahg-3d-xr', false);
        auth()->logout();
        $this->get(route('discover.models.xr', $model))->assertNotFound();
    }

    public function test_a_kiosk_plays_published_models_and_window_mode_lets_the_camera_follow_the_visitor_here_only(): void
    {
        $model = $this->model();
        $admin = app(AccountService::class)->create($this->institution, 'Manager', 'manager@museum.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($admin, 'administrator');
        $this->actingAs($this->editor)->get(route('models.kiosks.index'))->assertForbidden();

        // A kiosk starts from the institution's window-mode calibration.
        $this->actingAs($admin)->post(route('models.defaults.save'), ['kiosk_screen_width_cm' => '120', 'kiosk_distance_cm' => '5'])->assertSessionHasErrors('kiosk_distance_cm');
        $this->actingAs($admin)->post(route('models.defaults.save'), ['kiosk_screen_width_cm' => '120'])->assertSessionHasNoErrors();
        $this->get(route('models.kiosks.index'))->assertOk()->assertSee('value="120"', false);
        $fields = ['name' => 'Foyer screen', 'screen_width_cm' => '120', 'screen_height_cm' => '68', 'viewing_distance_cm' => '150', 'camera_fov_deg' => '60',
            'attract_mode' => 'turntable', 'item_seconds' => '30', 'presence_timeout_s' => '10', 'is_active' => '1'];
        $this->post(route('models.kiosks.store'), ['attract_mode' => 'spin'] + $fields)->assertSessionHasErrors('attract_mode');
        $this->post(route('models.kiosks.store'), $fields)->assertSessionHasNoErrors();
        $kiosk = ModelKiosk::sole();
        $this->post(route('models.kiosks.store'), $fields)->assertSessionHasErrors('name');
        $this->post(route('models.kiosks.items.store', $kiosk), ['instantiation' => $model->id])->assertSessionHasNoErrors();
        $this->post(route('models.kiosks.items.store', $kiosk), ['instantiation' => $model->id])->assertSessionHasErrors('instantiation');
        $this->get(route('models.kiosks.edit', $kiosk))->assertOk()->assertSee(route('discover.kiosks.show', $kiosk));

        // The kiosk page plays only what is published, may use the camera, and may connect to no other site.
        auth()->logout();
        $page = $this->get(route('discover.kiosks.show', $kiosk))->assertOk()->assertSee(__('Turn on head tracking'));
        $this->assertStringContainsString('camera=(self)', $page->headers->get('Permissions-Policy'));
        $this->assertStringContainsString("connect-src 'self' blob: data:;", $page->headers->get('Content-Security-Policy'));
        $config = json_decode(html_entity_decode($this->between($page->getContent(), 'data-config="', '"')), true);
        $this->assertSame([], $config['items'], 'an unpublished model is not played');
        $this->assertEquals(['screenW' => 1.2, 'screenH' => 0.68, 'distance' => 1.5, 'fov' => 60, 'attract' => 'turntable', 'itemSeconds' => 30, 'presenceTimeout' => 10], $config['calibration']);
        $this->assertSame('camera=()', explode(', ', $this->get(route('discover.home'))->headers->get('Permissions-Policy'))[0], 'other pages keep the camera off');
        foreach ([$this->item, $model] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
        app(SearchIndex::class)->flush();
        $config = json_decode(html_entity_decode($this->between($this->get(route('discover.kiosks.show', $kiosk))->getContent(), 'data-config="', '"')), true);
        $this->assertSame([$model->id, 'mesh'], [$config['items'][0]['id'], $config['items'][0]['kind']]);
        $this->assertSame(route('discover.file', $model->file('reference') ?? $model->file('master')), $config['items'][0]['url']);

        // Window mode from the record, and off when the model turns it off.
        $this->get(route('discover.record', $this->item))->assertOk()->assertSee(route('discover.models.window', $model), false);
        $this->get(route('discover.models.window', $model))->assertOk()->assertSee(__('Back to the record'));
        $this->actingAs($this->editor)->post(route('models.settings', $model), ['kiosk_window_enabled' => '0'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('discover.models.window', $model))->assertNotFound();

        // Turned off, the kiosk page is gone; deleted, so is its playlist.
        $this->actingAs($admin)->post(route('models.kiosks.update', $kiosk), ['is_active' => '0'] + $fields)->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('discover.kiosks.show', $kiosk))->assertNotFound();
        $this->actingAs($admin)->post(route('models.kiosks.destroy', $kiosk))->assertRedirect(route('models.kiosks.index'));
        $this->assertSame(0, ModelKioskItem::count());
    }

    public function test_hologram_exports_are_queued_for_who_may_copy_the_model_and_refused_where_its_rights_forbid_copies(): void
    {
        $model = $this->model();
        foreach ([$this->item, $model] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->editor);
        }
        app(SearchIndex::class)->flush();
        $holograms = app(Holograms::class);
        $this->assertSame([true, ''], $holograms->mayExport($model, $this->reader));
        $this->assertFalse($holograms->mayExport($model, null)[0]);

        // An ODRL prohibition of reproduce on the record refuses readers, not staff; so does a grant that does not allow replicate.
        $policy = app(RightsPolicies::class)->save($this->editor, $this->item, ['policy_type' => 'prohibition', 'action' => 'reproduce']);
        $this->assertFalse($holograms->mayExport($model, $this->reader)[0]);
        $this->assertTrue($holograms->mayExport($model, $this->editor)[0]);
        $this->actingAs($this->reader)->get(route('models.holograms', $model))->assertOk()->assertSee(__('The rights on this record do not allow copies, so it cannot be exported. Ask the institution for permission.'));
        $this->post(route('models.holograms.store', $model), ['export_type' => 'pyramid', 'resolution' => '720', 'duration' => '20', 'seconds_per_turn' => '10', 'lighting' => 'studio'])->assertForbidden();
        app(RightsPolicies::class)->delete($this->editor, $policy);
        $this->assertTrue($holograms->mayExport($model->fresh(), $this->reader)[0]);
        app(RightsService::class)->add($model, ['basis' => 'copyright', 'holder' => null, 'grants' => [['act' => 'replicate', 'restriction' => 'disallow']]], $this->editor);
        $this->assertFalse($holograms->mayExport($model, $this->reader)[0]);

        // Staff ask for a pyramid: it goes to the files queue with the credit line, and only they and staff see it.
        Queue::fake();
        $this->actingAs($this->editor)->post(route('models.holograms.store', $model), ['export_type' => 'pyramid', 'resolution' => '4000', 'duration' => '20', 'seconds_per_turn' => '10', 'lighting' => 'studio'])
            ->assertSessionHasErrors('resolution');
        $this->post(route('models.holograms.store', $model), ['export_type' => 'pyramid', 'resolution' => '720', 'duration' => '20', 'seconds_per_turn' => '10', 'lighting' => 'studio',
            'caption' => 'The carved box', 'add_credit' => '1', 'reflect' => '1'])->assertSessionHasNoErrors();
        Queue::assertPushedOn('files', MakeHologram::class);
        $export = ModelHologramExport::sole();
        $this->assertSame(['pyramid', 720, 20, 10, true], [$export->exportType->notation, $export->options['resolution'], $export->options['duration'], $export->options['seconds_per_turn'], $export->options['reflect']]);
        $this->assertSame('The carved box - '.$holograms->creditLine($model), $export->options['caption']);
        $this->get(route('records.show', $this->item))->assertSee(route('models.holograms', $model), false);
        $this->actingAs($this->reader)->get(route('models.holograms.download', $export))->assertNotFound();
        $this->actingAs($this->editor)->get(route('models.holograms.download', $export))->assertNotFound(); // not made yet
    }

    public function test_a_hologram_export_renders_a_looping_black_turntable_and_a_four_view_pyramid(): void
    {
        $this->blender();
        config(['workspace.hologram.path' => $this->work.'/holograms', 'workspace.hologram.samples' => 1, 'workspace.hologram.threads' => 2]);
        $model = $this->model();
        Queue::fake();
        foreach (['led_fan', 'pyramid'] as $type) {
            $this->actingAs($this->editor)->post(route('models.holograms.store', $model), ['export_type' => $type, 'resolution' => '512', 'duration' => '4', 'seconds_per_turn' => '4',
                'lighting' => 'soft'])->assertSessionHasNoErrors();
        }
        foreach (ModelHologramExport::with('exportType', 'user')->get() as $export) {
            app(Holograms::class)->render($export);
            $export->refresh();
            $this->assertNull($export->error);
            $this->assertSame(['video/mp4', 'h264', 512, 512, '96'], [$export->mime_type, $export->properties['stream']['codec_name'], $export->properties['stream']['width'],
                $export->properties['stream']['height'], $export->properties['stream']['nb_frames']], $export->exportType->notation.': one whole turn of 96 frames, square');
            $download = $this->get(route('models.holograms.download', $export))->assertOk();
            $this->assertStringContainsString('-hologram-'.$export->exportType->notation.'.mp4', (string) $download->headers->get('Content-Disposition'));
        }
        $this->post(route('models.holograms.destroy', $export))->assertRedirect(route('models.holograms', $model));
        $this->assertFileDoesNotExist($export->storage_path);
    }

    public function test_the_hologram_layout_loops_whole_turns_and_lays_out_the_pyramid_and_the_quilt(): void
    {
        $this->assertSame(96, HologramLayout::framesPerTurn(4, 24));
        $this->assertSame(0, HologramLayout::framesPerTurn(7.3, 24) % 4, 'the four pyramid views fall on rendered frames');
        $this->assertSame(3, HologramLayout::loopCount(30, 10));
        $tiles = HologramLayout::pyramidTiles(720, 96);
        $this->assertSame([240, 480, 240, 0], [$tiles['south']['x'], $tiles['south']['y'], $tiles['north']['x'], $tiles['north']['y']]);
        $this->assertSame([0, 72, 48, 24], [$tiles['south']['frame_offset'], $tiles['east']['frame_offset'], $tiles['north']['frame_offset'], $tiles['west']['frame_offset']]);
        $quilt = app(Holograms::class)->quilt('portrait');
        $this->assertSame([48, 420, 560, '_qs8x6a0.75'], [$quilt['views'], $quilt['tile_w'], $quilt['tile_h'], $quilt['suffix']]);
        $this->assertSame([4, 5, 2, 3, 0, 1], HologramLayout::quiltFeedOrder(2, 3), 'the top row is fed first; view 0 is bottom left');
    }

    public function test_an_extent_is_read_as_a_size_only_where_it_gives_one(): void
    {
        $scale = new TrueScale;
        $this->assertSame(['w' => 0.2, 'h' => 0.32, 'd' => 0.11], $scale->parse('1 box, 32 x 20 x 11 cm'), 'the box count is not a height');
        $this->assertSame(['w' => 0.2, 'h' => 0.32, 'd' => 0.11], $scale->parse('H 32 x W 20 x D 11 cm'));
        $this->assertSame(['w' => null, 'h' => 1.2, 'd' => null], $scale->parse('height 1,2 m'));
        $this->assertNull($scale->parse('3 boxes'));
        $this->assertNull($scale->parse('32 x 20'), 'a size with no unit is not a size');
    }

    private function between(string $text, string $from, string $to): string
    {
        $start = strpos($text, $from) + strlen($from);

        return substr($text, $start, strpos($text, $to, $start) - $start);
    }

    /** A GLB model, uploaded as it is (its viewing copy is the file itself, with or without Blender). */
    private function model(): Instantiation
    {
        $json = json_encode(['asset' => ['version' => '2.0'], 'scenes' => [['nodes' => [0]]], 'nodes' => [['mesh' => 0]], 'meshes' => [['primitives' => [['attributes' => ['POSITION' => 0]]]]],
            'accessors' => [['bufferView' => 0, 'componentType' => 5126, 'count' => 3, 'type' => 'VEC3', 'min' => [0, 0, 0], 'max' => [1, 1, 0]]],
            'bufferViews' => [['buffer' => 0, 'byteLength' => 36]], 'buffers' => [['byteLength' => 36]]]);
        $json = str_pad($json, (int) ceil(strlen($json) / 4) * 4, ' ');
        $bin = pack('g9', 0, 0, 0, 1, 0, 0, 1, 1, 0);
        $glb = 'glTF'.pack('VV', 2, 12 + 8 + strlen($json) + 8 + strlen($bin)).pack('V', strlen($json)).'JSON'.$json.pack('V', strlen($bin))."BIN\0".$bin;

        return $this->upload('box.glb', $glb);
    }
}
