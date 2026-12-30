<?php

// RelaRiC - the depth pop-out's pages (openric/relaric#67, after Heratio's DepthAdminController and DepthMapController,
// heratio#1857): the depth maps of the institution, one image's preview and review, the queue and the upload, and the map
// itself, sent only to a reader who may have the image's reference copy.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Ai\DepthMaps;
use App\Jobs\JobsService;
use App\Jobs\MakeDepthMaps;
use App\Models\Concept;
use App\Models\DepthMap;
use App\Models\Instantiation;
use App\Models\RecordResource;
use App\Research\RightsPolicies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DepthController extends Controller
{
    public function __construct(private DepthMaps $depth) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->mayAnywhere('update', 'description'), 403);
        $filters = $request->validate(['status' => ['nullable', 'string', 'max:40'], 'review' => ['nullable', 'string', 'max:40']]);
        $maps = DepthMap::where('institution_id', $user->institution_id)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->whereHas('status', fn ($q) => $q->where('notation', $s)))
            ->when($filters['review'] ?? null, fn ($q, $r) => $q->whereHas('review', fn ($q) => $q->where('notation', $r)))
            ->with('status', 'review', 'instantiation.record')->latest('updated_at')->paginate(50)->withQueryString();

        return view('depth.index', ['maps' => $maps, 'filters' => $filters, 'settings' => $this->depth->settings($user->institution_id),
            'counts' => DepthMap::where('institution_id', $user->institution_id)->join('concepts', 'concepts.id', '=', 'depth_maps.status_id')
                ->selectRaw('concepts.notation, count(*) AS n')->groupBy('concepts.notation')->pluck('n', 'notation'),
            'statuses' => Concept::choices(DepthMaps::STATUS)->get(), 'reviews' => Concept::choices(DepthMaps::REVIEW)->get(), 'night' => ! DepthMaps::gpuHours()]);
    }

    public function show(Request $request, Instantiation $instantiation): View
    {
        $this->editable($request, $instantiation);
        $map = $this->depth->forInstantiation($instantiation);

        return view('depth.show', ['instantiation' => $instantiation, 'map' => $map, 'image' => $this->depth->image($instantiation),
            'preview' => $this->depth->viewable($instantiation, $request->user(), true), 'shown' => $map && $this->depth->viewable($instantiation, $request->user()) !== null,
            'excluded' => $this->depth->excluded($instantiation, $map), 'refusal' => $this->depth->sendRefusal($instantiation, $map),
            'settings' => $this->depth->settings($instantiation->institution_id)]);
    }

    /** Queue one image, or every image of a unit and the units inside it. */
    public function queue(Request $request, Instantiation $instantiation): RedirectResponse
    {
        $this->editable($request, $instantiation);
        $result = $this->depth->queue($instantiation, $request->user());

        return back()->with('status', $result['queued'] ? __('Queued: the depth map is made in GPU hours (06:00 to 18:00).') : $result['reason']);
    }

    public function queueUnit(Request $request, RecordResource $record): RedirectResponse
    {
        abort_unless($record->institution_id === $request->user()->institution_id && $record->deleted_at === null, 404);
        abort_unless($request->user()->may('update', 'description', $record), 403);
        $counts = $this->depth->queueUnit($record, $request->user());

        return back()->with('status', __(':queued images queued and :skipped skipped (batch :batch).', $counts));
    }

    /** Make the queued maps now, in the background, rather than at the next hourly run. */
    public function process(Request $request): RedirectResponse
    {
        abort_unless($request->user()->mayAnywhere('update', 'description'), 403);
        if (! DepthMaps::gpuHours()) {
            return back()->withErrors(['depth' => __('Depth maps are made between 06:00 and 18:00, when the GPUs are on. The queue is kept until then.')]);
        }
        $job = app(JobsService::class)->create($request->user()->institution_id, 'ai-assist', __('Making depth maps'), $request->user());
        MakeDepthMaps::dispatch($job->id, $request->user()->institution_id);

        return back()->with('status', __('The queued depth maps are being made. Follow it under Background jobs.'));
    }

    public function review(Request $request, DepthMap $map): RedirectResponse
    {
        $this->editable($request, $map->instantiation);
        $data = $request->validate(['action' => ['required', Rule::in(['accept', 'switch-off', 'reset', 'include', 'exclude'])]]);
        $this->depth->review($map, $data['action'], $request->user());

        return back()->with('status', __('Saved.'));
    }

    public function upload(Request $request, Instantiation $instantiation): RedirectResponse
    {
        $this->editable($request, $instantiation);
        $request->validate(['depth_map' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:10240']]);

        return $this->depth->upload($instantiation, $request->file('depth_map'), $request->user())
            ? back()->with('status', __('The depth map is uploaded and shown.'))
            : back()->withErrors(['depth_map' => __('That is not an image RelaRiC can read.')]);
    }

    public function destroy(Request $request, DepthMap $map): RedirectResponse
    {
        $this->editable($request, $map->instantiation);
        $this->depth->delete($map);

        return back()->with('status', __('The depth map is deleted.'));
    }

    /** The map for a signed-in reader; staff who may change the record may preview one not yet accepted. */
    public function map(Request $request, Instantiation $instantiation): BinaryFileResponse
    {
        abort_unless($instantiation->institution_id === $request->user()->institution_id, 404);
        $preview = $request->boolean('preview') && $request->user()->may('update', 'description', $instantiation->record);

        return $this->send($request, $this->depth->viewable($instantiation, $request->user(), $preview), $instantiation);
    }

    /** The map for the public catalogue. */
    public function publicMap(Request $request, Instantiation $instantiation): BinaryFileResponse
    {
        abort_unless($instantiation->institution_id === $request->attributes->get('catalogue')->institution->id, 404);

        return $this->send($request, $this->depth->viewable($instantiation, null), $instantiation);
    }

    private function send(Request $request, ?DepthMap $map, Instantiation $instantiation): BinaryFileResponse
    {
        abort_if($map === null || ! is_file($this->depth->path($map)), 404);
        // The record's rights policies for researchers narrow it as they narrow the image (phase 19j).
        [$permitted, $why] = app(RightsPolicies::class)->evaluate($request->user(), $instantiation->record, 'use');
        abort_unless($permitted, 403, $why);

        return response()->file($this->depth->path($map), ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function editable(Request $request, ?Instantiation $instantiation): void
    {
        abort_unless($instantiation && $instantiation->institution_id === $request->user()->institution_id && $instantiation->deleted_at === null, 404);
        abort_unless($request->user()->may('update', 'description', $instantiation->record), 403);
    }
}
