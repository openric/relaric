<?php

// RelaRiC - 3D kiosks and window mode (openric/relaric#68, after Heratio's KioskService, heratio#1858): a kiosk's
// set-up and playlist, the calibration the browser is given in metres and seconds, and which file of an instantiation a
// viewer shows to a reader (a GLB model, or a Gaussian splat master), as the record page would.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Files;

use App\Audit\AuditLog;
use App\Description\InstantiationService;
use App\Exchange\ExportView;
use App\Models\Concept;
use App\Models\DigitalFile;
use App\Models\Instantiation;
use App\Models\Institution;
use App\Models\ModelKiosk;
use App\Models\ModelKioskItem;
use App\Models\User;
use App\Support\Vocab;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ModelKiosks
{
    public const ATTRACT_MODES = Vocab::BASE.'model-kiosk-attract/';

    public function __construct(private InstantiationService $instantiations, private ModelViews $views) {}

    public function rules(string $institutionId, ?ModelKiosk $kiosk = null): array
    {
        return ['name' => ['required', 'string', 'max:191', Rule::unique('model_kiosks')->where('institution_id', $institutionId)->ignore($kiosk?->id)],
            'screen_width_cm' => ['required', 'numeric', 'between:10,1000'], 'screen_height_cm' => ['required', 'numeric', 'between:10,1000'],
            'viewing_distance_cm' => ['required', 'numeric', 'between:20,500'], 'camera_fov_deg' => ['required', 'numeric', 'between:30,120'],
            'attract_mode' => ['required', 'string', fn ($a, $v, $fail) => Concept::current()->where('iri', self::ATTRACT_MODES.$v)->exists() || $fail(__('Choose a kind from the list.'))],
            'item_seconds' => ['required', 'integer', 'between:5,600'], 'presence_timeout_s' => ['required', 'integer', 'between:3,120'], 'is_active' => ['nullable', 'boolean']];
    }

    /** The values a new kiosk starts from: the institution's window-mode calibration, as Heratio's blank(). */
    public function blank(string $institutionId): array
    {
        $s = $this->views->institutionSettings($institutionId);

        return ['name' => '', 'screen_width_cm' => $s['kiosk_screen_width_cm'], 'screen_height_cm' => $s['kiosk_screen_height_cm'], 'viewing_distance_cm' => $s['kiosk_distance_cm'],
            'camera_fov_deg' => $s['kiosk_camera_fov_deg'], 'attract_mode' => 'cycle', 'item_seconds' => 20, 'presence_timeout_s' => $s['kiosk_presence_timeout_s'], 'is_active' => true];
    }

    public function save(Institution $institution, array $data, ?ModelKiosk $kiosk, User $actor): ModelKiosk
    {
        $row = ['name' => $data['name'], 'screen_width_cm' => $data['screen_width_cm'], 'screen_height_cm' => $data['screen_height_cm'],
            'viewing_distance_cm' => $data['viewing_distance_cm'], 'camera_fov_deg' => $data['camera_fov_deg'],
            'attract_mode_id' => Concept::where('iri', self::ATTRACT_MODES.$data['attract_mode'])->value('id'), 'item_seconds' => (int) $data['item_seconds'],
            'presence_timeout_s' => (int) $data['presence_timeout_s'], 'is_active' => (bool) ($data['is_active'] ?? false)];

        return AuditLog::actingAs($actor, fn () => $kiosk ? tap($kiosk)->update($row)
            : ModelKiosk::create($row + ['institution_id' => $institution->id, 'created_by_id' => $actor->id]));
    }

    /** The institution's instantiations a viewer can show in 3D: a GLB model, or a Gaussian splat. */
    public function candidates(string $institutionId, int $limit = 500): Collection
    {
        return Instantiation::where('institution_id', $institutionId)->whereNull('deleted_at')
            ->whereHas('files', fn ($q) => $q->where('mime_type', FileStore::MODEL)->orWhere('model_properties->format', 'splat'))
            ->limit($limit)->get()
            ->sortBy(fn (Instantiation $i) => mb_strtolower((string) $i->described('instantiation-title', Vocab::languages())))->values();
    }

    public function addItem(ModelKiosk $kiosk, Instantiation $instantiation, User $actor): void
    {
        if ($instantiation->institution_id !== $kiosk->institution_id || ! $this->candidates($kiosk->institution_id)->contains('id', $instantiation->id)) {
            throw ValidationException::withMessages(['instantiation' => __('Choose a GLB model or a Gaussian splat.')]);
        }
        if ($kiosk->items()->where('instantiation_id', $instantiation->id)->exists()) {
            throw ValidationException::withMessages(['instantiation' => __('That object is already on the playlist.')]);
        }
        AuditLog::actingAs($actor, fn () => ModelKioskItem::create(['kiosk_id' => $kiosk->id, 'instantiation_id' => $instantiation->id,
            'position' => (int) $kiosk->items()->max('position') + 10]));
    }

    /** Swap an item with its neighbour, $direction up or down, as Heratio's moveItem(). */
    public function moveItem(ModelKiosk $kiosk, ModelKioskItem $item, string $direction): void
    {
        $ids = $kiosk->items()->orderBy('position')->pluck('id')->all();
        $pos = array_search($item->id, $ids, true);
        $swap = $direction === 'up' ? $pos - 1 : $pos + 1;
        if ($pos === false || ! isset($ids[$swap])) {
            return;
        }
        [$ids[$pos], $ids[$swap]] = [$ids[$swap], $ids[$pos]];
        DB::transaction(function () use ($ids) {
            foreach ($ids as $i => $id) {
                ModelKioskItem::whereKey($id)->update(['position' => ($i + 1) * 10]);
            }
        });
    }

    /** Calibration for the browser, in metres and seconds (Heratio's calibration()). */
    public static function calibration(ModelKiosk $kiosk): array
    {
        return ['screenW' => $kiosk->screen_width_cm / 100, 'screenH' => $kiosk->screen_height_cm / 100, 'distance' => $kiosk->viewing_distance_cm / 100,
            'fov' => $kiosk->camera_fov_deg, 'attract' => $kiosk->attractMode->notation, 'itemSeconds' => $kiosk->item_seconds, 'presenceTimeout' => $kiosk->presence_timeout_s];
    }

    /** Calibration for one object's window view, from its settings. */
    public static function windowCalibration(array $s): array
    {
        return ['screenW' => $s['kiosk_screen_width_cm'] / 100, 'screenH' => $s['kiosk_screen_height_cm'] / 100, 'distance' => $s['kiosk_distance_cm'] / 100,
            'fov' => (float) $s['kiosk_camera_fov_deg'], 'attract' => 'turntable', 'itemSeconds' => 20, 'presenceTimeout' => (int) $s['kiosk_presence_timeout_s']];
    }

    /** The published objects on a kiosk's playlist, as the browser needs them; any the public may not see is left out. */
    public function playlist(ModelKiosk $kiosk): array
    {
        $institution = Institution::findOrFail($kiosk->institution_id);
        $public = new ExportView(null, false, null, $institution);

        return $kiosk->items()->with('instantiation.files.use')->get()
            ->map(fn (ModelKioskItem $item) => $item->instantiation && $item->instantiation->deleted_at === null && $public->readable($item->instantiation->record)
                ? $this->browserItem($item->instantiation, null) : null)->filter()->values()->all();
    }

    /** One object as the kiosk, window and headset pages need it, or null when the reader may receive no viewable file. */
    public function browserItem(Instantiation $instantiation, ?User $reader): ?array
    {
        $target = $this->target($instantiation, $reader);
        if ($target === null) {
            return null;
        }
        $title = $instantiation->described('instantiation-title', Vocab::languages()) ?? __('3D model');

        return ['id' => $instantiation->id, 'kind' => $target['kind'], 'ext' => $target['ext'], 'url' => route($reader ? 'files.show' : 'discover.file', $target['file']),
            'title' => $title, 'alt' => $title, 'dimensions' => app(TrueScale::class)->metres($instantiation), 'bounds' => null];
    }

    /** @return array{kind: string, ext: string, file: DigitalFile}|null the file a viewer shows: a splat master, else the GLB reference copy or master */
    public function target(Instantiation $instantiation, ?User $reader): ?array
    {
        $instantiation->loadMissing('files.use');
        $master = $instantiation->file('master');
        if (($master?->model_properties['format'] ?? null) === 'splat') {
            return $this->instantiations->deliverable($reader, $master->setRelation('instantiation', $instantiation))
                ? ['kind' => 'splat', 'ext' => strtolower(pathinfo((string) $master->original_name, PATHINFO_EXTENSION)) ?: 'splat', 'file' => $master] : null;
        }
        $file = collect([$instantiation->file('reference'), $master])
            ->first(fn ($f) => $f?->mime_type === FileStore::MODEL && $this->instantiations->deliverable($reader, $f->setRelation('instantiation', $instantiation)));

        return $file ? ['kind' => 'mesh', 'ext' => 'glb', 'file' => $file] : null;
    }
}
