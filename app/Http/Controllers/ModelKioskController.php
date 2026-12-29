<?php

// RelaRiC - 3D kiosks and window mode (openric/relaric#68, after Heratio's KioskController, heratio#1858). Staff with
// the institution's management set up a kiosk screen and its playlist; the kiosk page plays the published objects on it;
// window mode shows one model the same way from its record. Head tracking runs in the visitor's browser only, so these
// pages allow the camera for this site alone and allow no connection to any other.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Audit\AuditLog;
use App\Exchange\ExportView;
use App\Files\ModelKiosks;
use App\Files\ModelViews;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Models\Concept;
use App\Models\Instantiation;
use App\Models\Institution;
use App\Models\ModelKiosk;
use App\Models\ModelKioskItem;
use App\Support\Vocab;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ModelKioskController extends Controller
{
    public function __construct(private ModelKiosks $kiosks, private ModelViews $views) {}

    public function index(Request $request): View
    {
        $institution = $this->manage($request);

        return view('models.kiosks.index', ['kiosks' => ModelKiosk::where('institution_id', $institution)->withCount('items')->orderBy('name')->get(),
            'kiosk' => $this->kiosks->blank($institution), 'attractModes' => Concept::choices(ModelKiosks::ATTRACT_MODES)->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $institution = Institution::findOrFail($this->manage($request));
        $kiosk = $this->kiosks->save($institution, $request->validate($this->kiosks->rules($institution->id)), null, $request->user());

        return redirect()->route('models.kiosks.edit', $kiosk)->with('status', __('Kiosk created. Now add objects to its playlist.'));
    }

    public function edit(Request $request, ModelKiosk $kiosk): View
    {
        $this->own($request, $kiosk);

        return view('models.kiosks.edit', ['kiosk' => $kiosk, 'items' => $kiosk->items()->with('instantiation')->get(),
            'candidates' => $this->kiosks->candidates($kiosk->institution_id), 'attractModes' => Concept::choices(ModelKiosks::ATTRACT_MODES)->get()]);
    }

    public function update(Request $request, ModelKiosk $kiosk): RedirectResponse
    {
        $this->own($request, $kiosk);
        $this->kiosks->save(Institution::findOrFail($kiosk->institution_id), $request->validate($this->kiosks->rules($kiosk->institution_id, $kiosk)), $kiosk, $request->user());

        return redirect()->route('models.kiosks.edit', $kiosk)->with('status', __('Kiosk saved.'));
    }

    public function destroy(Request $request, ModelKiosk $kiosk): RedirectResponse
    {
        $this->own($request, $kiosk);
        AuditLog::actingAs($request->user(), fn () => $kiosk->delete());

        return redirect()->route('models.kiosks.index')->with('status', __('Kiosk deleted.'));
    }

    public function addItem(Request $request, ModelKiosk $kiosk): RedirectResponse
    {
        $this->own($request, $kiosk);
        $data = $request->validate(['instantiation' => ['required', 'uuid']]);
        $this->kiosks->addItem($kiosk, Instantiation::where('institution_id', $kiosk->institution_id)->findOrFail($data['instantiation']), $request->user());

        return redirect()->route('models.kiosks.edit', $kiosk)->with('status', __('Added to the playlist.'));
    }

    public function removeItem(Request $request, ModelKiosk $kiosk, ModelKioskItem $item): RedirectResponse
    {
        $this->own($request, $kiosk);
        abort_unless($item->kiosk_id === $kiosk->id, 404);
        AuditLog::actingAs($request->user(), fn () => $item->delete());

        return redirect()->route('models.kiosks.edit', $kiosk)->with('status', __('Removed from the playlist.'));
    }

    public function moveItem(Request $request, ModelKiosk $kiosk, ModelKioskItem $item): RedirectResponse
    {
        $this->own($request, $kiosk);
        abort_unless($item->kiosk_id === $kiosk->id, 404);
        $this->kiosks->moveItem($kiosk, $item, $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction']);

        return redirect()->route('models.kiosks.edit', $kiosk);
    }

    /** The kiosk screen: its published objects, for anyone, while it is active. */
    public function show(ModelKiosk $kiosk): Response
    {
        abort_unless($kiosk->is_active, 404);

        return $this->player($kiosk->name, ModelKiosks::calibration($kiosk->load('attractMode')), $this->kiosks->playlist($kiosk), null);
    }

    /** One model in window mode, from its record: the public's published models, or staff's own. */
    public function window(Request $request, Instantiation $instantiation): Response
    {
        $institution = Institution::find($instantiation->institution_id);
        $reader = $request->user()?->institution_id === $instantiation->institution_id ? $request->user() : null;
        abort_unless($institution && $instantiation->deleted_at === null && (new ExportView($reader, false, null, $institution))->readable($instantiation->record), 404);
        $settings = $this->views->settings($instantiation);
        $item = $this->kiosks->browserItem($instantiation, $reader);
        abort_unless($item !== null && $settings['kiosk_window_enabled'], 404);

        return $this->player($item['title'], ModelKiosks::windowCalibration($settings), [$item],
            $reader ? route('records.show', $instantiation->record_resource_id) : route('discover.record', $instantiation->record_resource_id));
    }

    /** The player page, which may use the camera on this site and may connect to no other. */
    private function player(string $title, array $calibration, array $items, ?string $back): Response
    {
        $response = response()->view('models.kiosk-player', ['title' => $title, 'calibration' => $calibration, 'items' => $items, 'backUrl' => $back]);
        $policy = preg_replace('/connect-src [^;]*/', "connect-src 'self' blob: data:", ContentSecurityPolicy::policy((string) Vite::cspNonce()));

        return $response->header('Content-Security-Policy', $policy)
            ->header('Permissions-Policy', str_replace('camera=()', 'camera=(self)', ContentSecurityPolicy::PERMISSIONS));
    }

    private function manage(Request $request): string
    {
        abort_unless($request->user()->hasPermission(Vocab::permission('manage-institution')), 403);

        return $request->user()->institution_id;
    }

    private function own(Request $request, ModelKiosk $kiosk): void
    {
        abort_unless($kiosk->institution_id === $this->manage($request), 404);
    }
}
