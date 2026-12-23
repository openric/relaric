<?php

// RelaRiC - one result of a lens as RiC-O-side Linked Data, in the lens terms of OpenRiC specification v0.64.0
// (openricx:Lens, openricx:LensExecution, openricx:LensResult; openric/spec#84, CDKR Document 02; roadmap 28h).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Built from the manifest alone, as every other way of showing a result is: IRIs only, no description copied, and the
// lens not run again. The lens, its run and its result are application objects, so none is given a rico: class, and
// what the lens selected is openricx:selects, never rico:includesOrIncluded. Each statement it followed is given as an
// rdf:Statement, not asserted: an inferred or disputed relation stays a statement about the catalogue, with its
// assertion kind and review status, and points to the relation it was read from.

namespace App\Discovery\Lens;

use App\Api\JsonLd;
use App\Models\LensEdition;
use App\Models\LensExecution;
use App\Models\Relation;

final class LensRdf
{
    /** The grammar the specification publishes; version 1 has no published schema, so it is not named. */
    private const GRAMMARS = [LensDefinition::VERSION_SCOPED => 'https://openric.org/schemas/lens-definition-2.schema.json'];

    private const KIND = 'https://openric.org/vocab/lens-assertion-kind/';

    private const STATUS = 'https://openric.org/vocab/lens-review-status/';

    /**
     * @param  LensExecution  $execution  a result already checked for its reader (LensView)
     * @param  LensEdition|null  $edition  when the result is a frozen one, which is then its identifier
     * @param  string  $manifestUrl  where the manifest it was built from can be read
     */
    public static function document(LensExecution $execution, ?LensEdition $edition, string $manifestUrl): array
    {
        $manifest = $execution->result->manifest;
        $definition = $execution->revision->definition;
        $lensIri = $manifest['definition']['id'];
        $grammar = self::GRAMMARS[(string) ($definition['schemaVersion'] ?? '')] ?? null;

        $lens = ['@id' => $lensIri, '@type' => 'openricx:Lens']
            + ($edition === null && $execution->lens->title ? ['rdfs:label' => $execution->lens->title] : [])
            + ($grammar ? ['openricx:definitionGrammar' => ['@id' => $grammar]] : []);
        $run = ['@id' => $manifest['execution'], '@type' => 'openricx:LensExecution', 'prov:used' => ['@id' => $lensIri],
            'openricx:lensRevision' => ['@value' => (string) $manifest['definition']['revision'], '@type' => 'xsd:positiveInteger'],
            'prov:endedAtTime' => ['@value' => $manifest['executedAt'], '@type' => 'xsd:dateTime']];
        $ids = fn (array $iris) => array_map(fn ($iri) => ['@id' => $iri], $iris);
        $result = ['@id' => $edition?->iri ?? $manifest['id'], '@type' => 'openricx:LensResult', 'prov:wasGeneratedBy' => ['@id' => $manifest['execution']],
            'openricx:selects' => $ids($manifest['selected']), 'openricx:includesAsContext' => $ids($manifest['contextOnly']),
            'rdfs:seeAlso' => ['@id' => $manifestUrl]]
            + ($edition === null ? [] : ['dcterms:title' => $edition->title, 'dcterms:creator' => $edition->creator]);

        $statements = array_map(fn (array $e) => ['@type' => 'rdf:Statement', 'rdf:subject' => ['@id' => $e['subject']],
            'rdf:predicate' => ['@id' => $e['predicate']], 'rdf:object' => ['@id' => $e['object']],
            'openricx:assertionKind' => ['@id' => self::KIND.$e['kind']], 'openricx:reviewStatus' => ['@id' => self::STATUS.$e['status']]]
            // A relation of the catalogue is a thing of its own; how a unit is arranged (the unit above it) is said about the unit.
            + (str_contains($e['id'], '/'.Relation::IRI_SEGMENT.'/') ? ['prov:wasDerivedFrom' => ['@id' => $e['id']]] : []), $manifest['assertions']);

        return ['@context' => JsonLd::CONTEXT + ['rdf' => 'http://www.w3.org/1999/02/22-rdf-syntax-ns#'],
            '@graph' => [$lens, $run, $result, ...$statements]];
    }
}
