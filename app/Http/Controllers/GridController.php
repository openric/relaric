<?php

// RelaRiC - the grid and its bulk edits (roadmap 25c); the work is GridService's.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Description\Bcp47;
use App\Description\GridService;
use App\Models\BulkEdit;
use App\Models\RecordResource;
use App\Relations\EntityKinds;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class GridController extends Controller
{
    public function __construct(private GridService $grid) {}

    public function show(Request $request): View
    {
        $scope = $this->scope($request);
        [$units, $more] = $this->grid->units($request->user(), $scope['scope'], $scope['fonds'], $scope['q']);
        $fields = $this->grid->fields();
        $columns = array_values(array_intersect((array) $request->query('columns', ['identifier', 'title']), array_keys($fields))) ?: ['identifier', 'title'];

        return view('grid.show', ['scope' => $scope, 'units' => $units, 'more' => $more, 'fields' => $fields, 'columns' => $columns,
            'language' => $scope['language'], 'grid' => $this->grid, 'recent' => $this->grid->recent($request->user()),
            'fonds' => $scope['scope'] === 'fonds' ? $units->first() : null]);
    }

    /** One cell, saved only if it still holds what the grid showed; else 409 with what it holds now. */
    public function cell(Request $request): JsonResponse
    {
        $data = $request->validate(['record' => ['required', 'uuid'], 'field' => ['required', Rule::in(array_keys($this->grid->fields()))],
            'language' => ['required', 'string', fn ($a, $v, $fail) => Bcp47::valid((string) $v) || $fail(__('Give a BCP 47 language tag, such as en or af.'))],
            'was' => ['nullable', 'string', 'max:65535'], 'value' => ['nullable', 'string', 'max:65535']]);
        $unit = RecordResource::whereKey($data['record'])->whereNull('deleted_at')->first();
        abort_unless($unit !== null && EntityKinds::readable($request->user(), $unit), 404);
        abort_unless($this->grid->mayChange($request->user(), $unit, $data['field'], $data['language']), 403);
        try {
            $now = $this->grid->save($request->user(), $unit, $data['field'], $data['language'], $data['was'] ?? null, $data['value'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => Str::ucfirst($e->getMessage()).'.'], 422);
        }
        if ($now !== null) {
            return response()->json(['message' => __('Someone changed this meanwhile; your text was not saved. It now reads: :now', ['now' => $now === '' ? __('(empty)') : $now]), 'current' => $now], 409);
        }

        return response()->json(['message' => __('Saved.')]);
    }

    /** A bulk edit: previewed first, then carried out from the preview. */
    public function bulk(Request $request): View|RedirectResponse
    {
        $scope = $this->scope($request);
        $data = $request->validate(['operation' => ['required', Rule::in(GridService::OPERATIONS)],
            'field' => ['required_unless:operation,sort', 'nullable', Rule::in(array_keys($this->grid->fields()))],
            'find' => ['required_if:operation,replace', 'nullable', 'string', 'max:2000'], 'replace' => ['nullable', 'string', 'max:2000'],
            'value' => ['nullable', 'string', 'max:65535'], 'pattern' => ['required_if:operation,rename', 'nullable', 'string', 'max:2000'],
            'seen' => ['array'], 'seen.*' => ['nullable', 'string']]);
        [$units] = $this->grid->units($request->user(), $scope['scope'], $scope['fonds'], $scope['q']);
        $field = (string) ($data['field'] ?? 'title');
        $params = array_map(fn ($v) => (string) $v, array_intersect_key($data, array_flip(['find', 'replace', 'value', 'pattern'])));
        $back = route('records.grid', [...$scope, 'columns' => (array) $request->input('columns', [])]);
        if (! $request->boolean('apply')) {
            return view('grid.preview', ['rows' => $this->grid->preview($request->user(), $units, $data['operation'], $field, $scope['language'], $params),
                'scope' => $scope, 'data' => $data, 'field' => $field, 'fields' => $this->grid->fields(), 'back' => $back, 'columns' => (array) $request->input('columns', [])]);
        }
        try {
            [$id, $changed, $skipped] = $this->grid->apply($request->user(), $units, $data['operation'], $field, $scope['language'], $params, $data['seen'] ?? []);
        } catch (InvalidArgumentException $e) {
            return redirect($back)->withErrors(['bulk' => __('Nothing was changed: :reason', ['reason' => Str::ucfirst($e->getMessage()).'.'])]);
        }
        $status = trans_choice('{0} Nothing was changed.|{1} One value changed.|[2,*] :count values changed.', $changed, ['count' => $changed]);
        if ($skipped !== []) {
            $status .= ' '.__('Not changed, because they were edited after the preview: :titles', ['titles' => implode(', ', $skipped)]);
        }

        return redirect($back)->with('status', $status)->with('bulk', $id);
    }

    public function undo(Request $request, BulkEdit $bulk): RedirectResponse
    {
        // Another institution's bulk edit is not found; an account that may change no description undoes nothing.
        abort_unless($bulk->institution_id === $request->user()->institution_id, 404);
        abort_unless($request->user()->mayAnywhere('update', 'description'), 403);
        try {
            [$back, $kept] = $this->grid->undo($request->user(), $bulk->id);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['bulk' => $e->getMessage()]);
        }

        return back()->with('status', __('Undone: :back put back.', ['back' => $back]).($kept ? ' '.__(':kept kept as they are, because they were edited since or are no longer yours to change.', ['kept' => $kept]) : ''));
    }

    /** @return array{scope: string, fonds: ?string, q: string, language: string} */
    private function scope(Request $request): array
    {
        $data = $request->validate(['scope' => ['required', Rule::in(['fonds', 'clipboard', 'search'])], 'fonds' => ['required_if:scope,fonds', 'nullable', 'uuid'],
            'q' => ['nullable', 'string', 'max:500'], 'language' => ['nullable', 'string', fn ($a, $v, $fail) => Bcp47::valid((string) $v) || $fail(__('Give a BCP 47 language tag, such as en or af.'))]]);

        return ['scope' => $data['scope'], 'fonds' => $data['fonds'] ?? null, 'q' => (string) ($data['q'] ?? ''), 'language' => (string) ($data['language'] ?? app()->getLocale())];
    }
}
