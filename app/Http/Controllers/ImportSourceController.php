<?php

// RelaRiC - the sources an institution imports from (openric/relaric#83): each kept apart, with its imports, entries
// and statements, the entries its latest import no longer has, read-only here or not, and imported again whole from a
// new export, with the choices of its latest import, through the same dry run and report as any import.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Exchange\Import\ImportService;
use App\Exchange\Sources\Sources;
use App\Models\ImportSource;
use App\Relations\EntityKinds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ImportSourceController extends Controller
{
    public function __construct(private Sources $sources) {}

    public function index(Request $request): View
    {
        $this->mayImport($request);

        return view('import-sources.index', ['sources' => $this->sources->all($request->user()->institution_id)]);
    }

    public function show(Request $request, ImportSource $source): View
    {
        $this->own($request, $source);
        $gone = $this->sources->gone($source)->map(function ($row) use ($request) {
            $kind = EntityKinds::byTable($row->subject_table);
            $entity = $kind ? EntityKinds::get($kind)['class']::find($row->subject_id) : null;

            return (object) ['key' => $row->key, 'entity' => $entity && EntityKinds::readable($request->user(), $entity) ? $entity : null];
        });

        return view('import-sources.show', ['source' => $source, 'counts' => $this->sources->counts($source), 'imports' => $this->sources->imports($source)->with('user')->limit(50)->get(), 'gone' => $gone]);
    }

    public function update(Request $request, ImportSource $source): RedirectResponse
    {
        $this->own($request, $source);
        $this->sources->setReadOnly($source, $request->boolean('read_only'), $request->user());

        return back()->with('status', $source->read_only ? __('Kept read-only: its statements change only when it is imported again.') : __('No longer read-only: its statements may be edited here.'));
    }

    /** Import the source again, whole, from a new export: the choices of its latest import, the file given, and the same dry run as any import. */
    public function reimport(Request $request, ImportSource $source): RedirectResponse
    {
        $this->own($request, $source);
        $request->validate(['file' => ['required', 'file', 'max:20480']]);
        $latest = $this->sources->imports($source)->first() ?? abort(404);
        $options = (array) $latest->options;
        $request->merge(['format' => $latest->format, 'source' => $source->name, 'repository' => $latest->repository_id, 'parent' => $latest->parent_id, 'language' => $latest->language,
            'agent_type' => $options['agent_type'] ?? null, 'create_terms' => (bool) ($options['create_terms'] ?? false), 'match_identifier' => (bool) ($options['match_identifier'] ?? false),
            'keep_inventory' => (bool) ($options['keep_inventory'] ?? false), 'default_level' => $options['default_level'] ?? null, 'classification_level' => $options['classification_level_id'] ?? null]);

        return app(ImportController::class)->store($request);
    }

    private function own(Request $request, ImportSource $source): void
    {
        abort_unless($source->institution_id === $request->user()->institution_id, 404);
        $this->mayImport($request);
    }

    /** Who may import some format may see and import the sources, as on the import pages. */
    private function mayImport(Request $request): void
    {
        abort_unless(collect(array_keys(ImportService::FORMATS))->contains(fn ($f) => $request->user()->mayAnywhere('create', ImportService::permission($f))), 403);
    }
}
