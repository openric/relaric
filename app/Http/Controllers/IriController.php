<?php

// OpenRiC Workspace - persistent IRIs resolve: {base IRI}/{segment}/{UUID} (mapping section 5).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// A unit of description, agent or repository answers with a 303 to its
// OpenRiC JSON-LD in the read API, or, for a browser, to its public page,
// or its Workspace page for someone signed in. Activities, places and concepts are not yet in a profile the
// API declares, so their IRIs go to the page, behind sign-in; so do instantiations.

namespace App\Http\Controllers;

use App\Discovery\Links;
use App\Models\Accession;
use App\Models\Activity;
use App\Models\Agent;
use App\Models\Agreement;
use App\Models\Concept;
use App\Models\ConditionReport;
use App\Models\Instantiation;
use App\Models\LensDefinition;
use App\Models\LensEdition;
use App\Models\Place;
use App\Models\ProvenanceEntry;
use App\Models\RecordMembership;
use App\Models\RecordResource;
use App\Models\Repository;
use App\Models\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class IriController extends Controller
{
    /** IRI segment => [model, its page, its API representation or null]. */
    private const SEGMENTS = [
        RecordResource::IRI_SEGMENT => [RecordResource::class, 'records.show', 'api.record'],
        Agent::IRI_SEGMENT => [Agent::class, 'agents.show', 'api.agent'],
        Repository::IRI_SEGMENT => [Repository::class, 'repositories.show', 'api.repository'],
        Activity::IRI_SEGMENT => [Activity::class, 'activities.show', 'api.activity'],
        Rule::IRI_SEGMENT => [Rule::class, 'rules.show', 'api.rule'],
        Place::IRI_SEGMENT => [Place::class, 'places.show', 'api.place'],
        Concept::IRI_SEGMENT => [Concept::class, 'concepts.show', null],
        Instantiation::IRI_SEGMENT => [Instantiation::class, 'instantiations.show', 'api.instantiation'],
        // Staff only: the page asks for the accession permissions.
        Accession::IRI_SEGMENT => [Accession::class, 'accessions.show', null],
        Agreement::IRI_SEGMENT => [Agreement::class, 'agreements.show', null],
        // A step of a provenance chain: its record's provenance page, at the step.
        ProvenanceEntry::IRI_SEGMENT => [ProvenanceEntry::class, 'records.provenance', null],
        // A condition report, for staff only: its page checks who asks (ADR 0030).
        ConditionReport::IRI_SEGMENT => [ConditionReport::class, 'records.condition', null],
        // A unit's proxy in a record set besides its parent: the record set it stands in (roadmap phase 24).
        RecordMembership::IRI_SEGMENT => [RecordMembership::class, 'records.show', 'api.record'],
        // A contextual lens, which is no entity of the catalogue: its page (ADR 0026).
        LensDefinition::IRI_SEGMENT => [LensDefinition::class, 'lenses.show', null],
        // A lens's result frozen to be cited (ADR 0027).
        LensEdition::IRI_SEGMENT => [LensEdition::class, 'lenses.cited', null],
    ];

    public function resolve(Request $request, string $segment, string $id): RedirectResponse
    {
        [$class, $page, $api] = self::SEGMENTS[$segment] ?? abort(404);
        $entity = $class::where('iri', $request->url())->first() ?? $class::find($id) ?? abort(404);
        abort_unless($entity->getAttribute('iri') !== null && str_ends_with($entity->getAttribute('iri'), "/$segment/$id"), 404);
        $browser = in_array($request->getPreferredFormat(), ['html', null], true) && ! str_contains((string) $request->header('Accept'), 'json');
        // A proxy stands for a unit in a record set: the record set it stands in.
        if ($entity instanceof RecordMembership) {
            abort_if($entity->deleted_at !== null, 410);

            return redirect($browser ? ($request->user() !== null ? route('records.show', $entity->record_set_id) : route('discover.record', $entity->record_set_id))
                : route('api.record', $entity->record_set_id), 303)->header('Vary', 'Accept');
        }
        if ($entity instanceof LensDefinition) {
            return redirect($request->user() !== null ? route('lenses.show', $entity) : route('discover.lenses.show', $entity), 303);
        }
        if ($entity instanceof LensEdition) {
            return redirect($request->user() !== null ? route('lenses.cited', $entity) : route('discover.lenses.cited', $entity), 303);
        }
        // An activity described as a function is served as one (Digital Object Linkage; roadmap phase 24).
        if ($entity instanceof Activity && $entity->is_function) {
            $api = 'api.function';
        }
        // A provenance step and a condition report have no public page of their own (Links::page() does not know them and
        // threw for a signed-out visitor): they are always sent to their record's staff page.
        if ($entity instanceof ProvenanceEntry) {
            return redirect(route('records.provenance', $entity->record_resource_id).'#step-'.$entity->id, 303)->header('Vary', 'Accept');
        }
        if ($entity instanceof ConditionReport) {
            return redirect(route('records.condition.show', [$entity->record_resource_id, $entity->id]), 303)->header('Vary', 'Accept');
        }
        // A browser: the page for someone signed in, else the public page; a client asking for data: the JSON-LD.
        $target = match (true) {
            $browser && $request->user() !== null, $api === null && ! $browser => route($page, $entity),
            $browser => Links::page($entity) ?? route($page, $entity),
            default => route($api, $entity->getKey()),
        };

        return redirect($target, 303)->header('Vary', 'Accept');
    }
}
