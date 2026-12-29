<?php

// RelaRiC - how a 3D model is shown, and what is shown on it (roadmap phase 21, 3D objects), after Heratio's
// ahg-3d-model: its viewer settings, Heratio's defaults overlaid by the institution's and then by the model's own; its
// hotspots, each with its text in the reader's language where it has one, a reader who may not change the description
// seeing published texts only; and its saved views, published ones for everyone and a signed-in reader's own.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Files;

use App\Audit\AuditLog;
use App\Exchange\ExportView;
use App\Models\Concept;
use App\Models\Instantiation;
use App\Models\Institution;
use App\Models\ModelBookmark;
use App\Models\ModelHotspot;
use App\Models\ModelHotspotText;
use App\Models\ModelSetting;
use App\Models\ModelViewerDefault;
use App\Models\User;
use App\Support\Modules;
use App\Support\Vocab;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ModelViews
{
    /** Heratio's defaults (object_3d_model and viewer_3d_settings), where neither the institution nor the model says; but its near-white background hid a pale model, and a slate shows pale and dark ones. */
    public const DEFAULTS = ['auto_rotate' => false, 'rotation_speed' => 30, 'camera_orbit' => '0deg 75deg 105%', 'min_camera_orbit' => null, 'max_camera_orbit' => null,
        'field_of_view' => '30deg', 'exposure' => 1.0, 'shadow_intensity' => 1.0, 'shadow_softness' => 1.0, 'neutral_lighting' => true, 'background_color' => '#5b6470',
        'ar_enabled' => false, 'ar_fixed_scale' => false, 'ar_placement' => 'floor',
        // Floating presentation, scroll-in and View in your room by QR code (openric/relaric#66), Heratio's seed values (heratio#1856).
        'presentation_mode' => 'standard', 'float_height_px' => 24, 'float_period_s' => 6.0, 'float_rotation_dps' => 12.0, 'float_shadow' => true,
        'float_shadow_strength' => 0.45, 'scroll_behaviour' => 'scale_forward', 'scroll_start_scale' => 0.6, 'ar_qr_enabled' => true,
        // Immersive headset mode (openric/relaric#70), Heratio's seed values (heratio#1860).
        'xr_enabled' => true, 'xr_enlarge_factor' => 3.0,
        // Window mode for one object (openric/relaric#68), Heratio's seed values (heratio#1858).
        'kiosk_window_enabled' => true, 'kiosk_screen_width_cm' => 60.0, 'kiosk_screen_height_cm' => 34.0, 'kiosk_distance_cm' => 70.0, 'kiosk_camera_fov_deg' => 60.0,
        'kiosk_presence_timeout_s' => 10];

    /** The settings kept as a concept, by column, with the key and scheme they are given as. */
    public const CONCEPT_FIELDS = ['ar_placement_id' => ['ar_placement', self::AR_PLACEMENTS], 'presentation_mode_id' => ['presentation_mode', self::PRESENTATION_MODES],
        'scroll_behaviour_id' => ['scroll_behaviour', self::SCROLL_BEHAVIOURS]];

    public const HOTSPOT_TYPES = Vocab::BASE.'hotspot-type/';

    public const AR_PLACEMENTS = Vocab::BASE.'ar-placement/';

    public const PRESENTATION_MODES = Vocab::BASE.'model-presentation-mode/';

    public const SCROLL_BEHAVIOURS = Vocab::BASE.'model-scroll-behaviour/';

    /** The settings the viewer is given for this model. */
    public function settings(Instantiation $instantiation): array
    {
        return $this->layered([ModelViewerDefault::find($instantiation->institution_id), ModelSetting::find($instantiation->id)]);
    }

    /** The settings an institution's defaults give, for what is not one model's own (a kiosk's starting calibration, openric/relaric#68). */
    public function institutionSettings(string $institutionId): array
    {
        return $this->layered([ModelViewerDefault::find($institutionId)]);
    }

    /** Heratio's defaults overlaid by each row in turn. */
    private function layered(array $rows): array
    {
        $out = self::DEFAULTS;
        foreach ($rows as $row) {
            foreach ($row ? ModelViewerDefault::FIELDS : [] as $field) {
                if ($row->$field !== null) {
                    [$key] = self::CONCEPT_FIELDS[$field] ?? [$field];
                    $out[$key] = isset(self::CONCEPT_FIELDS[$field]) ? Concept::find($row->$field)?->notation ?? self::DEFAULTS[$key] : $row->$field;
                }
            }
        }

        return $out;
    }

    /** The motion settings the presentation script is given, in a mode (openric/relaric#66, Heratio's PresentationSettings::motion). */
    public static function motion(array $settings, ?string $mode = null): array
    {
        return ['mode' => $mode ?? $settings['presentation_mode'], 'height' => (int) $settings['float_height_px'], 'period' => (float) $settings['float_period_s'],
            'rotation' => (float) $settings['float_rotation_dps'], 'shadow' => (bool) $settings['float_shadow'], 'shadowStrength' => (float) $settings['float_shadow_strength'],
            'scroll' => $settings['scroll_behaviour'], 'startScale' => (float) $settings['scroll_start_scale']];
    }

    /**
     * Where a phone opens this model straight into augmented reality, for the QR code shown on a computer: only where AR
     * and the QR code are on, and the model is one the public may see, since the phone is not signed in.
     */
    public function arLink(Instantiation $instantiation, array $settings): ?string
    {
        if (! $settings['ar_enabled'] || ! $settings['ar_qr_enabled'] || ! Modules::on('3d') || $instantiation->deleted_at !== null) {
            return null;
        }
        $institution = Institution::find($instantiation->institution_id);

        return $institution && (new ExportView(null, false, null, $institution))->readable($instantiation->record) ? route('discover.models.ar', $instantiation) : null;
    }

    /** A QR code for a link, as an SVG data URI (as two-factor sign-in draws its code). */
    public static function qr(string $url): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode((new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($url));
    }

    /** Validated settings to keep, for an institution's defaults or one model; an empty value is "as the level above says". */
    public static function rules(): array
    {
        $orbit = ['nullable', 'string', 'max:100', 'regex:/^[-0-9.]+(deg|rad)? [-0-9.]+(deg|rad)? [-0-9.]+(m|%|cm|mm)?$|^auto auto auto$/'];

        return ['auto_rotate' => ['nullable', 'boolean'], 'rotation_speed' => ['nullable', 'integer', 'between:1,360'], 'camera_orbit' => $orbit, 'min_camera_orbit' => $orbit,
            'max_camera_orbit' => $orbit, 'field_of_view' => ['nullable', 'regex:/^\d{1,3}(\.\d+)?deg$/'], 'exposure' => ['nullable', 'numeric', 'between:0,5'],
            'shadow_intensity' => ['nullable', 'numeric', 'between:0,5'], 'shadow_softness' => ['nullable', 'numeric', 'between:0,1'], 'neutral_lighting' => ['nullable', 'boolean'],
            'background_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'ar_enabled' => ['nullable', 'boolean'], 'ar_fixed_scale' => ['nullable', 'boolean'],
            'float_height_px' => ['nullable', 'integer', 'between:0,120'], 'float_period_s' => ['nullable', 'numeric', 'between:2,30'],
            'float_rotation_dps' => ['nullable', 'numeric', 'between:0,90'], 'float_shadow' => ['nullable', 'boolean'], 'float_shadow_strength' => ['nullable', 'numeric', 'between:0,1'],
            'scroll_start_scale' => ['nullable', 'numeric', 'between:0.2,1'], 'ar_qr_enabled' => ['nullable', 'boolean'],
            'xr_enabled' => ['nullable', 'boolean'], 'xr_enlarge_factor' => ['nullable', 'numeric', 'between:1.5,20'],
            'kiosk_window_enabled' => ['nullable', 'boolean'], 'kiosk_screen_width_cm' => ['nullable', 'numeric', 'between:10,1000'],
            'kiosk_screen_height_cm' => ['nullable', 'numeric', 'between:10,1000'], 'kiosk_distance_cm' => ['nullable', 'numeric', 'between:20,500'],
            'kiosk_camera_fov_deg' => ['nullable', 'numeric', 'between:30,120'], 'kiosk_presence_timeout_s' => ['nullable', 'integer', 'between:3,120']]
            + collect(self::CONCEPT_FIELDS)->mapWithKeys(fn ($c) => [$c[0] => ['nullable', 'string',
                fn ($a, $v, $fail) => Concept::current()->where('iri', $c[1].$v)->exists() || $fail(__('Choose a kind from the list.'))]])->all();
    }

    /** The row's values from validated input: the AR placement, presentation mode and scroll movement as their concepts. */
    public static function fill(array $data): array
    {
        $row = array_intersect_key($data, array_flip(array_diff(ModelViewerDefault::FIELDS, array_keys(self::CONCEPT_FIELDS))));
        foreach (self::CONCEPT_FIELDS as $column => [$key, $scheme]) {
            $row[$column] = isset($data[$key]) ? Concept::where('iri', $scheme.$data[$key])->value('id') : null;
        }

        return $row;
    }

    /**
     * The model's hotspots a reader may see, each with the text to show: the first of the languages given that it has,
     * else the first it has; published texts only, unless the reader may change the description.
     *
     * @return Collection<int, array{hotspot: ModelHotspot, text: ModelHotspotText}>
     */
    public function hotspots(Instantiation $instantiation, bool $drafts, array $languages): Collection
    {
        $published = Concept::where('iri', Vocab::valueState('published'))->value('id');

        return ModelHotspot::where('instantiation_id', $instantiation->id)->with('type.labels', 'texts')->orderBy('position')->orderBy('created_at')->get()
            ->map(function (ModelHotspot $hotspot) use ($drafts, $published, $languages) {
                $texts = $hotspot->texts->filter(fn ($t) => $drafts || $t->state_id === $published);
                $text = collect($languages)->map(fn ($l) => $texts->firstWhere('language', $l))->filter()->first() ?? $texts->first();

                return $text ? ['hotspot' => $hotspot, 'text' => $text] : null;
            })->filter()->values();
    }

    /** A hotspot placed on the model, its text written in one language as a draft. */
    public function placeHotspot(Instantiation $instantiation, array $data, User $actor): ModelHotspot
    {
        return DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($instantiation, $data, $actor) {
            $hotspot = ModelHotspot::create(['institution_id' => $instantiation->institution_id, 'instantiation_id' => $instantiation->id,
                'type_id' => $this->concept(self::HOTSPOT_TYPES, $data['type'] ?? 'annotation'),
                'position_x' => $data['position_x'], 'position_y' => $data['position_y'], 'position_z' => $data['position_z'],
                'normal_x' => $data['normal_x'] ?? 0, 'normal_y' => $data['normal_y'] ?? 1, 'normal_z' => $data['normal_z'] ?? 0,
                'color' => $data['color'] ?? '#10373E', 'link_url' => $data['link_url'] ?? null,
                'position' => (int) ModelHotspot::where('instantiation_id', $instantiation->id)->max('position') + 1, 'created_by_id' => $actor->id]);
            $this->write($hotspot, $data['language'], $data['title'], $data['description'] ?? null);

            return $hotspot;
        }));
    }

    /** Its text in a language, written again as a draft: a published text changed is published again with the record. */
    public function write(ModelHotspot $hotspot, string $language, string $title, ?string $description): ModelHotspotText
    {
        $draft = Concept::where('iri', Vocab::valueState('draft'))->value('id');
        $text = ModelHotspotText::firstOrNew(['hotspot_id' => $hotspot->id, 'language' => $language]);
        $changed = ! $text->exists || $text->title !== $title || $text->description !== $description;
        $text->fill(['title' => $title, 'description' => $description] + ($changed ? ['state_id' => $draft] : []))->save();

        return $text;
    }

    /** The saved views a reader sees: published ones, then their own. */
    public function bookmarks(Instantiation $instantiation, ?User $reader): Collection
    {
        return ModelBookmark::where('instantiation_id', $instantiation->id)
            ->where(fn ($q) => $q->where('is_public', true)->when($reader, fn ($q) => $q->orWhere('user_id', $reader->id)))
            ->orderByDesc('is_public')->orderBy('name')->get();
    }

    private function concept(string $scheme, string $notation): string
    {
        return Concept::where('iri', $scheme.$notation)->value('id') ?? throw new InvalidArgumentException(__(':value is not in the list', ['value' => $notation]));
    }
}
