<?php

// RelaRiC - contextual lenses on the screen (roadmap phase 28, ADR 0026): an account's and its institution's lenses, made from a preset or from nothing, revised, shared and run, each result as a graph and a table; and the public's, in the public catalogue.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Api\Rdf;
use App\Audit\Crypto\JcsEncoder;
use App\Discovery\Lens\Editions;
use App\Discovery\Lens\LensDefinition;
use App\Discovery\Lens\LensError;
use App\Discovery\Lens\Lenses;
use App\Discovery\Lens\LensRdf;
use App\Discovery\Lens\LensReader;
use App\Discovery\Lens\LensView;
use App\Models\Concept;
use App\Models\LensDefinition as Lens;
use App\Models\LensEdition;
use App\Models\LensExecution;
use App\Models\RecordResource;
use App\Models\User;
use App\Relations\EntityKinds;
use App\Relations\RelationService;
use App\Research\Citations;
use App\Support\Vocab;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class LensController extends Controller
{
    /**
     * Where to begin: the relation types (RiC-O properties) each preset follows, which way and how far. The form shows
     * them all, so they can be changed.
     */
    public const PRESETS = [
        'governance' => ['direction' => 'both', 'depth' => 2, 'predicates' => ['rico:isOrWasPerformedBy', 'rico:authorizes', 'rico:regulatesOrRegulated', 'rico:issuedBy', 'rico:isOrWasEnforcedBy',
            'rico:hasOrHadSubordinate', 'rico:hasOrHadSubdivision', 'rico:hasSuccessor', 'rico:isOrWasControllerOf', 'rico:isOrWasLeaderOf', 'rico:hasOrHadMember', 'rico:existsOrExistedIn', 'rico:occupiesOrOccupied']],
        'relations' => ['direction' => 'both', 'depth' => 1, 'predicates' => ['rico:hasFamilyAssociationWith', 'rico:hasChild', 'rico:hasDescendant', 'rico:hasSibling', 'rico:hasOrHadSpouse', 'rico:knows', 'rico:knowsOf',
            'rico:hasOrHadCorrespondent', 'rico:hasOrHadStudent', 'rico:hasOrHadWorkRelationWith', 'rico:hasOrHadMember', 'rico:isAgentAssociatedWithAgent', 'rico:hasCreator', 'rico:hasAccumulator', 'rico:hasOrHadSubject']],
        'arrangement' => ['direction' => 'in', 'depth' => 3, 'predicates' => ['rico:isOrWasIncludedIn']],
    ];

    public function __construct(private Lenses $lenses, private Editions $editions) {}

    public function index(Request $request): View
    {
        return view('lenses.index', ['lenses' => $this->lenses->visible($request->user()->institution, $request->user())->paginate(50), 'purposes' => $this->choices('lens-purpose'),
            'editions' => $this->editions->visible($request->user()->institution, $request->user())->paginate(50, pageName: 'frozen')]);
    }

    public function create(Request $request): View
    {
        $preset = is_string($request->query('preset')) && isset(self::PRESETS[$request->query('preset')]) ? $request->query('preset') : null;
        $start = self::PRESETS[$preset ?? ''] ?? ['direction' => 'both', 'depth' => 1, 'predicates' => []];
        $definition = ['title' => '', 'purpose' => '', 'seeds' => $this->strings($request->query('seed')), 'predicates' => array_map(LensDefinition::iri(...), $start['predicates']),
            'direction' => $start['direction'], 'depth' => $start['depth'], 'entityTypes' => [], 'assertionKinds' => ['documented'], 'reviewStatuses' => ['accepted', 'disputed'], 'limits' => []];

        return $this->form($request, $definition, $preset ?? 'research', null);
    }

    /**
     * A lens definition from a JSON file, perhaps from another catalogue (28i): checked like a new lens and opened in the
     * form to be looked over and saved. It carries no rights: no identifier, keeper or sharing comes with it, and what
     * it starts from or names must be in this catalogue and readable by the one who imports it.
     */
    public function import(Request $request): View|RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:256'], 'purpose' => ['required', 'string', 'max:40']]);
        $purpose = in_array($request->input('purpose'), Vocab::notations('lens-purpose'), true) ? $request->input('purpose') : 'research';
        $data = json_decode((string) file_get_contents($request->file('file')->getRealPath()), true);
        if (! is_array($data) || array_is_list($data)) {
            return back()->withErrors(['file' => __('The file is not a lens definition in JSON.')]);
        }
        $institution = $request->user()->institution;
        $elsewhere = array_values(array_diff((array) ($data['catalogues'] ?? []), [$institution->base_iri]));
        $data['catalogues'] = [$institution->base_iri];
        try {
            $definition = LensDefinition::parse($data, $institution)->data;
        } catch (LensError $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $reader = new LensReader($institution, $request->user());
        $here = fn (array $iris) => array_values(array_intersect($iris, array_keys($reader->byIri($iris))));
        $seeds = $here($definition['seeds']);
        $places = $here($definition['spatial']['places'] ?? []);
        $notes = [__('Read from :file. Nothing is kept until you save it, and nothing comes with it but the definition: it will be yours, and private.', ['file' => $request->file('file')->getClientOriginalName()])];
        if ($elsewhere !== []) {
            $notes[] = __('It was made for another catalogue: :catalogue.', ['catalogue' => implode(', ', $elsewhere)]);
        }
        if (count($seeds) !== count($definition['seeds']) || isset($definition['spatial']) && count($places) !== count($definition['spatial']['places'])) {
            $notes[] = __(':seeds of its :all starting points and :places of its places are not in this catalogue, or you may not read them, and are left out. Choose others before you save it.',
                ['seeds' => count($definition['seeds']) - count($seeds), 'all' => count($definition['seeds']), 'places' => count($definition['spatial']['places'] ?? []) - count($places)]);
        }
        $definition['seeds'] = $seeds;
        if (isset($definition['spatial'])) {
            $definition['spatial']['places'] = $places;
        }

        return $this->form($request, $definition, $purpose, null, $notes);
    }

    public function edit(Request $request, Lens $lens): View
    {
        $this->mine($request, $lens);

        return $this->form($request, $lens->current()->definition, $lens->purpose->notation, $lens);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->keep($request, null);
    }

    public function update(Request $request, Lens $lens): RedirectResponse
    {
        $this->mine($request, $lens);

        return $this->keep($request, $lens);
    }

    /** A lens: what it follows, its runs by this reader, and what its keeper may do with it. */
    public function show(Request $request, Lens $lens): View
    {
        $this->visible($request, $lens);
        $user = $request->user();

        return view('lenses.show', $this->described($lens, new LensReader($lens->institution, $user)) + ['manages' => $this->lenses->manages($user, $lens),
            'mayPublish' => $user->mayAnywhere('publish', 'description'), 'sharings' => $this->choices('lens-sharing'),
            'revisions' => $lens->revisions()->with('creator')->get(), 'runs' => $lens->executions()->where('user_id', $user->id)->with('status.labels', 'revision')->limit(20)->get()]);
    }

    public function run(Request $request, Lens $lens): RedirectResponse
    {
        $this->visible($request, $lens);

        return redirect()->route('lenses.result', $this->lenses->run($lens, $request->user()));
    }

    public function share(Request $request, Lens $lens): RedirectResponse
    {
        $this->mine($request, $lens);
        try {
            $this->lenses->share($request->user(), $lens, (string) $request->validate(['sharing' => ['required', 'string', 'max:40']])['sharing']);
        } catch (LensError $e) {
            return back()->withErrors(['lens' => $e->getMessage()]);
        }

        return back()->with('status', __('Saved.'));
    }

    public function destroy(Request $request, Lens $lens): RedirectResponse
    {
        $this->mine($request, $lens);
        $this->lenses->delete($request->user(), $lens);

        return redirect()->route('lenses.index')->with('status', __('The lens and its results are deleted. Nothing in the catalogue changed.'));
    }

    /** The current revision as the exchange grammar writes it (resources/schemas/lens-definition.schema.json). It names the starting points, so only its keeper has it. */
    public function definition(Request $request, Lens $lens): JsonResponse
    {
        $this->mine($request, $lens);
        $definition = $lens->current()->definition;

        return response()->json(['id' => $lens->iri, 'revision' => $lens->current_revision, 'creator' => (string) $lens->user?->name] + ['limits' => (object) $definition['limits']] + $definition, 200,
            ['Content-Disposition' => 'attachment; filename="lens-'.$lens->id.'.json"', 'Cache-Control' => 'private, no-store'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    public function result(Request $request, LensExecution $execution): View|Response
    {
        $this->own($request, $execution);
        $this->visible($request, $execution->lens);

        return $this->represent($request, $execution, 'lenses.result', ['sharings' => $this->choices('lens-sharing')->reject(fn ($s) => $s->notation === 'public' && ! $request->user()->mayAnywhere('publish', 'description'))]);
    }

    /** The result's manifest, in the canonical form its checksum is made over. */
    public function manifest(Request $request, LensExecution $execution): Response
    {
        $this->own($request, $execution);
        $this->visible($request, $execution->lens);

        return $this->download($execution, $request->user(), 'lens-result-'.$execution->id);
    }

    /** The result as Linked Data in the lens terms of specification v0.64.0 (28h), under the same check as its manifest. */
    public function export(Request $request, LensExecution $execution): Response
    {
        $this->own($request, $execution);
        $this->visible($request, $execution->lens);

        return $this->linked($request, $execution, null, $request->user(), route('lenses.manifest', $execution), 'lens-result-'.$execution->id);
    }

    public function citedExport(Request $request, LensEdition $edition): Response
    {
        $edition = $this->reachable($request, $edition);
        abort_if($edition->withdrawn_at !== null, 410);

        return $this->linked($request, $edition->readBy($request->user()), $edition, $request->user(), route('lenses.cited.manifest', $edition), 'lens-result-'.$edition->id);
    }

    public function publicCitedExport(Request $request, string $id): Response
    {
        $edition = $this->published($request, $id);
        abort_if($edition->withdrawn_at !== null, 410);

        return $this->linked($request, $edition->readBy(null), $edition, null, route('discover.lenses.cited.manifest', $edition->id), 'lens-result-'.$edition->id);
    }

    private function linked(Request $request, LensExecution $execution, ?LensEdition $edition, ?User $user, string $manifestUrl, string $name): Response
    {
        [$format, $type, $extension] = match ((string) $request->query('format', 'jsonld')) {
            'jsonld' => ['jsonld', 'application/ld+json', 'jsonld'],
            'ttl' => ['turtle', 'text/turtle; charset=utf-8', 'ttl'],
            'rdf' => ['rdfxml', 'application/rdf+xml; charset=utf-8', 'rdf'],
            default => abort(404),
        };
        try {
            $view = new LensView($execution, $user);
        } catch (LensError $e) {
            abort($e->reason === LensError::POLICY_CHANGED ? 409 : 404, $e->getMessage());
        }
        $document = LensRdf::document($view->execution, $edition, $manifestUrl);
        $body = $format === 'jsonld' ? json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : Rdf::serialise($document, $format);

        return response($body, 200, ['Content-Type' => $type, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="'.$name.'.'.$extension.'"']);
    }

    private function download(LensExecution $execution, ?User $user, string $name): Response
    {
        try {
            $view = new LensView($execution, $user);
        } catch (LensError $e) {
            abort($e->reason === LensError::POLICY_CHANGED ? 409 : 404, $e->getMessage());
        }

        return response(JcsEncoder::encode($view->execution->result->manifest), 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="'.$name.'.json"', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function cancel(Request $request, LensExecution $execution): RedirectResponse
    {
        $this->own($request, $execution);
        $this->lenses->cancel($execution);

        return redirect()->route('lenses.show', $execution->lens_definition_id);
    }

    // The public catalogue.

    public function catalogue(Request $request): View
    {
        $institution = $request->attributes->get('institution');

        return view('discover.lenses', ['institution' => $institution, 'lenses' => $this->lenses->visible($institution, null)->paginate(50),
            'editions' => $this->editions->visible($institution, null)->whereNull('withdrawn_at')->paginate(50, pageName: 'frozen')]);
    }

    public function shown(Request $request, string $id): View|Response
    {
        $institution = $request->attributes->get('institution');
        $lens = $this->lenses->visible($institution, null)->find($id) ?? abort(404);

        return $this->represent($request, $this->lenses->forPublic($lens), 'discover.lens', ['institution' => $institution]);
    }

    // Results frozen to be cited (phase 28h, ADR 0027).

    public function freeze(Request $request, LensExecution $execution): RedirectResponse
    {
        $this->own($request, $execution);
        $this->visible($request, $execution->lens);

        return $this->frozen($request, $execution, null);
    }

    /** Freeze what the public sees of a public lens now. */
    public function freezePublic(Request $request, Lens $lens): RedirectResponse
    {
        $this->mine($request, $lens);
        abort_unless($lens->sharing->notation === 'public', 404);

        return $this->frozen($request, $this->lenses->forPublic($lens), 'public');
    }

    private function frozen(Request $request, LensExecution $execution, ?string $sharing): RedirectResponse
    {
        $given = $request->validate(['title' => ['required', 'string', 'max:500'], 'creator' => ['required', 'string', 'max:200'], 'sharing' => [$sharing === null ? 'required' : 'exclude', 'in:private,institution,public']]);
        try {
            $edition = $this->editions->freeze($request->user(), $execution, $given['title'], $given['creator'], $sharing ?? $given['sharing']);
        } catch (LensError $e) {
            return back()->withInput()->withErrors(['lens' => $e->getMessage()]);
        }

        return redirect()->route('lenses.cited', $edition)->with('status', __('The result is frozen. It can be cited by its address.'));
    }

    public function cited(Request $request, LensEdition $edition): View|Response
    {
        return $this->edition($request, $this->reachable($request, $edition), $request->user());
    }

    public function publicCited(Request $request, string $id): View|Response
    {
        return $this->edition($request, $this->published($request, $id), null);
    }

    public function citedManifest(Request $request, LensEdition $edition): Response
    {
        return $this->editionManifest($this->reachable($request, $edition), $request->user());
    }

    public function publicCitedManifest(Request $request, string $id): Response
    {
        return $this->editionManifest($this->published($request, $id), null);
    }

    public function citation(Request $request, LensEdition $edition): Response
    {
        return $this->cite($request, $this->reachable($request, $edition));
    }

    public function publicCitation(Request $request, string $id): Response
    {
        return $this->cite($request, $this->published($request, $id));
    }

    public function shareCited(Request $request, LensEdition $edition): RedirectResponse
    {
        return $this->change($request, $edition, fn (User $user) => $this->editions->share($user, $edition, $request->validate(['sharing' => ['required', 'in:private,institution,public']])['sharing']), __('Saved.'));
    }

    public function withdraw(Request $request, LensEdition $edition): RedirectResponse
    {
        return $this->change($request, $edition, fn (User $user) => $this->editions->withdraw($user, $edition, $request->validate(['reason' => ['required', 'string', 'max:1000']])['reason']), __('The result is withdrawn.'));
    }

    public function destroyCited(Request $request, LensEdition $edition): RedirectResponse
    {
        $done = $this->change($request, $edition, fn (User $user) => $this->editions->delete($user, $edition), __('The frozen result is deleted.'));

        return $edition->exists ? $done : redirect()->route('lenses.index')->with('status', __('The frozen result is deleted.'));
    }

    private function change(Request $request, LensEdition $edition, callable $work, string $said): RedirectResponse
    {
        $this->reachable($request, $edition);
        abort_unless($this->lenses->manages($request->user(), $edition), 403);
        try {
            $work($request->user());
        } catch (LensError $e) {
            return back()->withErrors(['lens' => $e->getMessage()]);
        }

        return back()->with('status', $said);
    }

    private function reachable(Request $request, LensEdition $edition): LensEdition
    {
        return $this->editions->visible($request->user()->institution, $request->user())->find($edition->id) ?? abort(404);
    }

    private function published(Request $request, string $id): LensEdition
    {
        return $this->editions->visible($request->attributes->get('institution'), null)->find($id) ?? abort(404);
    }

    /** A frozen result, under the rights its reader (null: the public) has now; a withdrawn one says only that, when and why. */
    private function edition(Request $request, LensEdition $edition, ?User $user): View|Response
    {
        $at = $user === null ? 'discover.lenses.' : 'lenses.';
        $more = ['edition' => $edition, 'at' => $at, 'layout' => $user === null ? 'layouts.public' : 'layouts.app', 'institution' => $edition->institution];
        if ($edition->withdrawn_at !== null) {
            return response(view('lenses.withdrawn', $more), 410);
        }
        $manages = $user !== null && $this->lenses->manages($user, $edition);

        return $this->represented($request, $edition->readBy($user), $user, 'lenses.cited', $more + ['manages' => $manages, 'mayPublish' => (bool) $user?->mayAnywhere('publish', 'description'),
            'sharings' => $this->choices('lens-sharing'), 'citation' => $this->editions->cite($edition, 'apa')]);
    }

    private function editionManifest(LensEdition $edition, ?User $user): Response
    {
        abort_if($edition->withdrawn_at !== null, 410);

        return $this->download($edition->readBy($user), $user, 'lens-result-'.$edition->id);
    }

    private function cite(Request $request, LensEdition $edition): Response
    {
        abort_if($edition->withdrawn_at !== null, 410);
        $format = (string) $request->query('format', 'bibtex');
        abort_unless(in_array($format, Editions::FORMATS, true), 404);

        return response($this->editions->cite($edition, $format), 200, ['Content-Type' => Citations::mime($format), 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="lens-result-'.$edition->id.'.'.Citations::extension($format).'"']);
    }

    /** One result, whichever way it is shown: both ways come from the same manifest, and neither runs the lens again. */
    private function represent(Request $request, LensExecution $execution, string $page, array $more = []): View|Response
    {
        $execution->load('lens.institution', 'lens.purpose.labels', 'revision', 'result', 'status.labels');

        return $this->represented($request, $execution, $execution->is_public ? null : $request->user(), $page, $more);
    }

    private function represented(Request $request, LensExecution $execution, ?User $user, string $page, array $more): View|Response
    {
        $shown = null;
        $problem = null;
        try {
            $shown = $execution->result ? new LensView($execution, $user) : null;
        } catch (LensError $e) {
            $problem = isset($more['edition']) ? __('The catalogue has changed since this result was frozen, or you may not read everything in it, so none of it is shown. The result itself is kept as it was frozen.') : $e->getMessage();
        }
        $view = view($page, $more + $this->described($execution->lens, new LensReader($execution->lens->institution, $user), $execution->revision->definition)
            + ['execution' => $execution, 'shown' => $shown, 'problem' => $problem, 'page' => max(1, (int) $request->query('page', 1)), 'as' => in_array($request->query('as'), Vocab::notations('representation-kind'), true) ? $request->query('as') : 'graph', 'representations' => $this->choices('representation-kind')]);

        return $problem === null ? $view : response($view, 409);
    }

    /** What a lens follows, in words; of its starting points, those this reader may read. */
    private function described(Lens $lens, LensReader $reader, ?array $definition = null): array
    {
        $definition ??= $lens->current()->definition;
        $predicates = LensDefinition::predicates($lens->institution_id);
        $words = fn (string $vocabulary, array $notations) => $this->choices($vocabulary)->whereIn('notation', $notations)->map(fn (Concept $c) => mb_strtolower((string) $c->label(Vocab::languages())))->values()->all();

        $time = $definition['temporal'] ?? null;
        $where = $definition['spatial'] ?? null;
        $roles = $where ? LensDefinition::placeRoles($lens->institution_id) : [];

        return ['lens' => $lens, 'definition' => $definition,
            'when' => $time ? ['role' => $words('lens-date-role', [$time['role']])[0] ?? '', 'mode' => $words('lens-date-mode', [$time['mode']])[0] ?? '', 'from' => $time['from'] ?? null, 'to' => $time['to'] ?? null,
                'unknown' => $words('lens-unknown', [$time['unknown']])[0] ?? ''] : null,
            'where' => $where ? ['places' => array_map(fn ($e) => (string) ($reader->view->label($e) ?? ($reader->user ? EntityKinds::label($e) : '')), $reader->byIri($where['places'])), 'within' => $where['within'],
                'roles' => array_map(fn ($iri) => $roles[$iri]['phrase'] ?? LensDefinition::prefixed($iri), $where['roles']), 'unknown' => $words('lens-unknown', [$where['unknown']])[0] ?? ''] : null,
            'seeds' => array_map(fn ($e) => (string) ($reader->view->label($e) ?? ($reader->user ? EntityKinds::label($e) : '')), $reader->byIri($definition['seeds'])),
            'follows' => collect($definition['predicates'])->mapWithKeys(fn ($iri) => [LensDefinition::prefixed($iri) => $predicates[$iri]['phrase'] ?? LensDefinition::prefixed($iri)])->sort()->all(),
            'types' => array_map(fn ($iri) => __(LensDefinition::ENTITY_TYPES[LensDefinition::prefixed($iri)]), $definition['entityTypes']),
            'direction' => $words('lens-direction', [$definition['direction']])[0] ?? '', 'kinds' => $words('assertion-kind', $definition['assertionKinds']), 'statuses' => $words('review-status', $definition['reviewStatuses'])];
    }

    private function form(Request $request, array $definition, string $purpose, ?Lens $lens, array $notes = []): View
    {
        $user = $request->user();
        $reader = new LensReader($user->institution, $user);
        $chosen = $this->strings(old('seeds', $definition['seeds']));
        $query = trim((string) old('find', ''));
        $found = $query === '' ? collect() : app(RelationService::class)->candidates($user, ['record', 'agent', 'repository', 'activity', 'rule', 'place'], mb_substr($query, 0, 200));
        // Two fonds may carry one title: the reference code tells them apart.
        $name = fn ($entity) => trim(($entity instanceof RecordResource ? $entity->referenceCode() : '').' '.EntityKinds::label($entity)).' ('.__(EntityKinds::noun($entity)).')';

        $place = trim((string) old('find_place', ''));
        $places = $this->strings(old('places', $definition['spatial']['places'] ?? []));
        $named = fn (array $iris) => array_map(fn ($e) => EntityKinds::label($e), $reader->byIri($iris));

        return view('lenses.form', ['roles' => $this->choices('lens-date-role'), 'modes' => $this->choices('lens-date-mode'), 'unknowns' => $this->choices('lens-unknown'),
            'placeRoles' => collect(LensDefinition::placeRoles($user->institution_id))->map(fn ($r) => $r['phrase'])->sort()->all(), 'placeQuery' => $place, 'places' => $named($places),
            'foundPlaces' => $place === '' ? [] : app(RelationService::class)->candidates($user, ['place'], mb_substr($place, 0, 200))->reject(fn ($e) => in_array($e->getAttribute('iri'), $places, true))
                ->mapWithKeys(fn ($e) => [$e->getAttribute('iri') => EntityKinds::label($e)])->all(),
            'lens' => $lens, 'definition' => $definition, 'purpose' => $purpose, 'purposes' => $this->choices('lens-purpose'), 'directions' => $this->choices('lens-direction'),
            'kinds' => $this->choices('assertion-kind'), 'statuses' => $this->choices('review-status'), 'query' => $query,
            'seeds' => array_map($name, $reader->byIri($chosen)), 'found' => $found->reject(fn ($e) => in_array($e->getAttribute('iri'), $chosen, true))->mapWithKeys(fn ($e) => [$e->getAttribute('iri') => $name($e)])->all(),
            'predicates' => collect(LensDefinition::predicates($user->institution_id))->map(fn ($p) => $p['phrase'])->sort()->all(),
            'ceiling' => LensDefinition::kept(['limits' => []])->limits($user->institution, false), 'notes' => $notes]);
    }

    private function keep(Request $request, ?Lens $lens): RedirectResponse
    {
        // The form's own button to look for a starting point: the form again, as it was filled in, with what was found.
        if (in_array($request->input('do'), ['find', 'find-place'], true)) {
            return back()->withInput();
        }
        $data = $request->validate(['title' => ['required', 'string', 'max:500'], 'question' => ['nullable', 'string', 'max:5000'], 'purpose' => ['required', 'string', 'max:40'],
            'seeds' => ['required', 'array', 'max:100'], 'seeds.*' => ['string', 'max:2000'], 'predicates' => ['required', 'array', 'max:100'], 'predicates.*' => ['string', 'max:2000'],
            'direction' => ['required', 'string', 'max:40'], 'depth' => ['required', 'integer', 'between:0,3'], 'types' => ['nullable', 'array', 'max:50'], 'types.*' => ['string', 'max:2000'],
            'kinds' => ['required', 'array'], 'kinds.*' => ['string', 'max:40'], 'statuses' => ['required', 'array'], 'statuses.*' => ['string', 'max:40'],
            'nodes' => ['nullable', 'integer', 'min:1', 'max:'.config('workspace.lenses.ceiling.nodes')], 'revision' => ['nullable', 'integer'],
            'date_role' => ['nullable', 'string', 'max:40'], 'date_from' => ['nullable', 'string', 'max:10'], 'date_to' => ['nullable', 'string', 'max:10'], 'date_mode' => ['nullable', 'string', 'max:40'],
            'date_unknown' => ['nullable', 'string', 'max:40'], 'places' => ['nullable', 'array', 'max:50'], 'places.*' => ['string', 'max:2000'], 'place_roles' => ['nullable', 'required_with:places', 'array', 'max:50'],
            'place_roles.*' => ['string', 'max:2000'], 'place_within' => ['nullable', 'boolean'], 'place_unknown' => ['nullable', 'string', 'max:40']],
            ['seeds.required' => __('Choose at least one starting point.'), 'predicates.required' => __('Choose at least one relation to follow.'),
                'kinds.required' => __('Choose at least one kind of assertion.'), 'statuses.required' => __('Choose at least one review status.'), 'place_roles.required_with' => __('Choose how something must be related to the place.')]);
        $list = fn (string $key) => array_values(array_unique($data[$key] ?? []));
        // A condition is there once its date role, or a place, is chosen; a lens with neither stays version 1.
        $scope = array_filter(['temporal' => ($data['date_role'] ?? null) === null ? null : array_filter(['role' => $data['date_role'], 'mode' => $data['date_mode'] ?? '', 'unknown' => $data['date_unknown'] ?? '',
            'from' => trim($data['date_from'] ?? ''), 'to' => trim($data['date_to'] ?? '')], fn ($v) => $v !== ''),
            'spatial' => $list('places') === [] ? null : ['places' => $list('places'), 'within' => $request->boolean('place_within'), 'roles' => $list('place_roles'), 'unknown' => $data['place_unknown'] ?? '']]);
        if (isset($scope['temporal']) && ! isset($scope['temporal']['from']) && ! isset($scope['temporal']['to'])) {
            return back()->withInput()->withErrors(['date_from' => __('Give the period a start, an end or both.')]);
        }
        try {
            $lens = $this->lenses->save($request->user(), $scope + ['schemaVersion' => $scope === [] ? LensDefinition::VERSION : LensDefinition::VERSION_SCOPED, 'title' => $data['title'], 'purpose' => (string) ($data['question'] ?? ''), 'seeds' => $list('seeds'),
                'predicates' => $list('predicates'), 'direction' => $data['direction'], 'depth' => (int) $data['depth'], 'entityTypes' => $list('types'), 'assertionKinds' => $list('kinds'),
                'reviewStatuses' => $list('statuses')] + (isset($data['nodes']) ? ['limits' => ['nodes' => (int) $data['nodes']]] : []), $data['purpose'], $lens, isset($data['revision']) ? (int) $data['revision'] : null);
        } catch (LensError $e) {
            return back()->withInput()->withErrors(['lens' => $e->getMessage()]);
        }

        return $request->input('do') === 'run' ? redirect()->route('lenses.result', $this->lenses->run($lens, $request->user())) : redirect()->route('lenses.show', $lens)->with('status', __('The lens is saved.'));
    }

    /** A lens this account may run; any other is not there. */
    private function visible(Request $request, Lens $lens): void
    {
        abort_unless($this->lenses->visible($request->user()->institution, $request->user())->whereKey($lens->id)->exists(), 404);
    }

    private function mine(Request $request, Lens $lens): void
    {
        $this->visible($request, $lens);
        abort_unless($this->lenses->manages($request->user(), $lens), 403);
    }

    private function own(Request $request, LensExecution $execution): void
    {
        abort_unless($execution->user_id === $request->user()->id, 404);
    }

    private function choices(string $vocabulary): Collection
    {
        return Concept::choices(Vocab::BASE.$vocabulary.'/')->get();
    }

    /** @return list<string> */
    private function strings(mixed $value): array
    {
        return array_values(array_unique(array_filter(is_array($value) ? $value : [], fn ($v) => is_string($v) && $v !== '')));
    }
}
