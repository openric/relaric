<?php

// OpenRiC Workspace - the condition of a unit of description and its carriers: its reports, the damage and photographs in each, and the lists of what is due for a check or at risk (after Heratio's ConditionController at 72d7fc6d4; openric/workspace#20, ADR 0030).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// For staff: every page needs update on the description, since a report says where a record is weak and what it would take to lose it.

namespace App\Http\Controllers;

use App\Description\ConditionReports;
use App\Files\FileResponse;
use App\Files\FileStore;
use App\Models\Concept;
use App\Models\ConditionDamage;
use App\Models\ConditionPhoto;
use App\Models\ConditionReport;
use App\Models\RecordResource;
use App\Relations\EntityKinds;
use App\Support\Vocab;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ConditionController extends Controller
{
    public function __construct(private ConditionReports $reports) {}

    /** What is due for a check, overdue first, or what the last report found at risk. */
    public function index(Request $request): View
    {
        abort_unless($request->user()->mayAnywhere('update', 'description'), 403);
        $data = $request->validate(['show' => ['nullable', 'in:due,risk'], 'within' => ['nullable', 'integer', 'between:0,366']]);
        $today = CarbonImmutable::now(config('workspace.timezone'))->startOfDay();
        [$show, $within] = [$data['show'] ?? 'due', (int) ($data['within'] ?? 30)];

        return view('condition.index', ['show' => $show, 'within' => $within, 'today' => $today->toDateString(),
            'reports' => $this->reports->standing($request->user(), $show === 'due' ? $today->addDays($within)->toDateString() : null)]);
    }

    public function record(Request $request, RecordResource $record): View
    {
        $this->own($request, $record);

        return view('condition.record', ['record' => $record, 'reports' => $this->reports->of($record), ...$this->form($record, null)]);
    }

    public function show(Request $request, RecordResource $record, ConditionReport $report): View
    {
        $report = $this->report($request, $record, $report);

        return view('condition.show', ['record' => $record, 'report' => $report->load([...ConditionReports::WITH, 'enteredBy', 'damages.type.labels', 'damages.severity.labels', 'photos.type.labels']),
            'damageTypes' => $this->choices('damage-type'), 'severities' => $this->choices('damage-severity'), 'photoTypes' => $this->choices('condition-photo-type'), ...$this->form($record, $report)]);
    }

    public function store(Request $request, RecordResource $record): RedirectResponse
    {
        $this->own($request, $record);

        return $this->attempt(fn () => $this->to($record, $this->reports->save($record, null, $this->fields($request), $request->user()))->with('status', __('The condition report is kept. Add the damage found and photographs to it.')));
    }

    public function update(Request $request, RecordResource $record, ConditionReport $report): RedirectResponse
    {
        $report = $this->report($request, $record, $report);

        return $this->attempt(fn () => $this->to($record, $this->reports->save($record, $report, $this->fields($request), $request->user()))->with('status', __('The condition report is corrected.')));
    }

    public function destroy(Request $request, RecordResource $record, ConditionReport $report): RedirectResponse
    {
        $this->reports->remove($this->report($request, $record, $report), $request->user());

        return redirect()->route('records.condition', $record)->with('status', __('The condition report is removed.'));
    }

    public function damage(Request $request, RecordResource $record, ConditionReport $report): RedirectResponse
    {
        $report = $this->report($request, $record, $report);
        $data = $request->validate(['type' => ['required', 'string', 'max:64'], 'severity' => ['nullable', 'string', 'max:64'], 'location' => ['nullable', 'string', 'max:500'], 'dimensions' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:10000'], 'treatment_required' => ['nullable', 'boolean'], 'treatment_notes' => ['nullable', 'string', 'max:10000']]);

        return $this->attempt(function () use ($record, $report, $data, $request) {
            $this->reports->addDamage($report, $data, $request->user());

            return $this->to($record, $report, '#damage')->with('status', __('Added.'));
        });
    }

    public function removeDamage(Request $request, RecordResource $record, ConditionReport $report, ConditionDamage $damage): RedirectResponse
    {
        $report = $this->report($request, $record, $report);
        $this->reports->removePart($report->damages()->findOrFail($damage->id), $request->user());

        return $this->to($record, $report, '#damage')->with('status', __('Removed.'));
    }

    public function photo(Request $request, RecordResource $record, ConditionReport $report): RedirectResponse
    {
        $report = $this->report($request, $record, $report);
        $data = $request->validate(['photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,image/tiff', 'max:'.(config('workspace.max_upload_megabytes') * 1024)],
            'type' => ['required', 'string', 'max:64'], 'caption' => ['required', 'string', 'max:500']]);

        return $this->attempt(function () use ($record, $report, $data, $request) {
            $this->reports->addPhoto($report, $data['photo']->getRealPath(), $data['photo']->getClientOriginalName(), $data['type'], $data['caption'], $request->user());

            return $this->to($record, $report, '#photographs')->with('status', __('Added.'));
        });
    }

    public function showPhoto(Request $request, RecordResource $record, ConditionReport $report, ConditionPhoto $photo): BinaryFileResponse
    {
        $file = $this->report($request, $record, $report)->photos()->findOrFail($photo->id);
        $path = app(FileStore::class)->path($file->storage_path);
        abort_unless(is_file($path), 404);

        return FileResponse::make($file, $path, $request->boolean('download'));
    }

    public function removePhoto(Request $request, RecordResource $record, ConditionReport $report, ConditionPhoto $photo): RedirectResponse
    {
        $report = $this->report($request, $record, $report);
        $this->reports->removePart($report->photos()->findOrFail($photo->id), $request->user());

        return $this->to($record, $report, '#photographs')->with('status', __('Removed.'));
    }

    private function to(RecordResource $record, ConditionReport $report, string $at = ''): RedirectResponse
    {
        return redirect(route('records.condition.show', [$record, $report->id]).$at);
    }

    private function attempt(callable $work): RedirectResponse
    {
        try {
            return $work();
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['condition' => Str::ucfirst($e->getMessage()).'.']);
        }
    }

    /** @return array<string, ?string> */
    private function fields(Request $request): array
    {
        return $request->validate(['examined_on' => ['required', 'string', 'max:10'], 'examiner' => ['required', 'string', 'max:500'], 'instantiation' => ['nullable', 'uuid'], 'context' => ['nullable', 'string', 'max:64'],
            'grade' => ['required', 'string', 'max:64'], 'priority' => ['nullable', 'string', 'max:64'], 'next_check_on' => ['nullable', 'string', 'max:10'],
            ...array_fill_keys(ConditionReports::TEXTS, ['nullable', 'string', 'max:65535'])]);
    }

    /** @return array<string, mixed> what the report's form needs */
    private function form(RecordResource $record, ?ConditionReport $report): array
    {
        return ['editing' => $report, 'contexts' => $this->choices('condition-context'), 'grades' => $this->choices('condition-grade'), 'priorities' => $this->choices('condition-priority'),
            'carriers' => $record->instantiations()->whereNull('deleted_at')->with('names.nameType')->get()->when($report?->instantiation, fn ($own) => $own->push($report->instantiation)->unique('id')), 'today' => CarbonImmutable::now(config('workspace.timezone'))->toDateString()];
    }

    private function choices(string $vocabulary): Collection
    {
        return Concept::choices(Vocab::BASE.$vocabulary.'/')->with('labels')->get();
    }

    /** The report, when it is one of this record's and was not removed. */
    private function report(Request $request, RecordResource $record, ConditionReport $report): ConditionReport
    {
        $this->own($request, $record);
        abort_unless($report->record_resource_id === $record->id && $report->deleted_at === null, 404);

        return $report;
    }

    /** As the record's own pages: another institution's or a deleted one does not exist here; without the permission, 403. */
    private function own(Request $request, RecordResource $record): void
    {
        abort_unless($record->institution_id === $request->user()->institution_id && $record->deleted_at === null, 404);
        abort_unless($request->user()->may('update', 'description', $record), 403);
        abort_unless(EntityKinds::readable($request->user(), $record), 404);
    }
}
