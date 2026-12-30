<?php

// RelaRiC - hologram exports of a 3D model (openric/relaric#69, after Heratio's HologramExportController, heratio#1859):
// the page that asks for one and lists them, the download and the delete. An account sees its own exports; staff who
// may change the record see everyone's.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Files\Holograms;
use App\Models\Concept;
use App\Models\Instantiation;
use App\Models\ModelHologramExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HologramController extends Controller
{
    public function __construct(private Holograms $holograms) {}

    public function index(Request $request, Instantiation $instantiation): View
    {
        $this->ofInstitution($request, $instantiation);
        [$allowed, $reason] = $this->holograms->mayExport($instantiation, $request->user());
        $staff = $request->user()->may('update', 'description', $instantiation->record);
        $exports = ModelHologramExport::where('instantiation_id', $instantiation->id)->when(! $staff, fn ($q) => $q->where('user_id', $request->user()->id))
            ->with('exportType', 'job.status', 'user')->latest()->limit(50)->get();

        return view('models.holograms', ['instantiation' => $instantiation, 'allowed' => $allowed, 'reason' => $reason, 'exports' => $exports,
            'credit' => $this->holograms->creditLine($instantiation), 'types' => Concept::choices(Holograms::TYPES)->get(),
            'lighting' => Concept::choices(Holograms::LIGHTING)->get(), 'resolutions' => $this->holograms->resolutions(), 'quilts' => Concept::choices(Holograms::QUILTS)->get()]);
    }

    public function store(Request $request, Instantiation $instantiation): RedirectResponse
    {
        $this->ofInstitution($request, $instantiation);
        [$allowed, $reason] = $this->holograms->mayExport($instantiation, $request->user());
        abort_unless($allowed, 403, $reason);
        $data = $request->validate($this->holograms->rules());
        if ($this->holograms->activeCount($request->user()) >= (int) config('workspace.hologram.max_active_per_user')) {
            return back()->withInput()->withErrors(['export_type' => __('You already have :count exports being made. Wait for one to finish.', ['count' => $this->holograms->activeCount($request->user())])]);
        }
        $this->holograms->request($instantiation, $request->user(), $data);

        return redirect()->route('models.holograms', $instantiation)->with('status', __('The export is being made; it appears in the list below when it is ready.'));
    }

    public function download(Request $request, ModelHologramExport $export): BinaryFileResponse
    {
        $this->owns($request, $export);
        abort_unless($export->storage_path && is_file($export->storage_path), 404);
        // Who downloads it must still be allowed to export the model: rights or access may have changed since it was made.
        abort_unless($this->holograms->mayExport($export->instantiation, $request->user())[0], 403);

        return response()->download($export->storage_path, $this->holograms->downloadName($export), ['Content-Type' => (string) $export->mime_type]);
    }

    public function destroy(Request $request, ModelHologramExport $export): RedirectResponse
    {
        $this->owns($request, $export);
        $instantiation = $export->instantiation;
        $this->holograms->delete($export, $request->user());

        return redirect()->route('models.holograms', $instantiation)->with('status', __('Export deleted.'));
    }

    private function ofInstitution(Request $request, Instantiation $instantiation): void
    {
        abort_unless($instantiation->institution_id === $request->user()->institution_id && $instantiation->deleted_at === null, 404);
        abort_unless($request->user()->may('read', 'description', $instantiation->record), 403);
    }

    private function owns(Request $request, ModelHologramExport $export): void
    {
        abort_unless($export->institution_id === $request->user()->institution_id, 404);
        abort_unless($export->user_id === $request->user()->id || $request->user()->may('update', 'description', $export->instantiation->record), 404);
    }
}
