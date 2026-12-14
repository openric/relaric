<?php

// OpenRiC Workspace - a lens's definition: what it starts from, which relations it follows, how far, and which assertions count (ADR 0026; OpenRiC CDKR Document 02, section 3). Checked against its JSON Schema, then against what the Workspace knows: an unknown field, relation type or kind is refused, never ignored.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Discovery\Lens;

use App\Description\Edtf;
use App\Models\Institution;
use App\Relations\RelationTypes;
use App\Support\Vocab;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

final class LensDefinition
{
    public const VERSION = '1';

    /** One with a condition on time or place (ADR 0029): what reads only version 1 refuses it, and does not drop the condition. */
    public const VERSION_SCOPED = '2';

    /** The ontology the predicates are checked against, and its namespace. */
    public const ONTOLOGY = 'RiC-O 1.1';

    public const RICO = 'https://www.ica.org/standards/RiC/ontology#';

    public const OPENRICX = 'https://openric.org/ns/ext/v1#';

    /** How a unit is arranged and held: kept on the unit itself, with no relation of its own. */
    public const INCLUDED_IN = self::RICO.'isOrWasIncludedIn';

    public const HELD_BY = self::RICO.'hasOrHadHolder';

    /** Terms RiC-O 1.2 is expected to add; refused as unsupported until it is released and the Workspace takes it up. */
    private const RICO_1_2 = ['hasOrHadActivityOfType', 'isOrWasActivityTypeOf', 'performanceWithRole', 'creationUsingLanguage', 'hasOrHadMainLanguage'];

    /** A RiC-O class => the class it is a kind of, so a lens for rico:Agent selects a person. */
    private const BROADER = ['rico:Person' => 'rico:Agent', 'rico:Group' => 'rico:Agent', 'rico:Family' => 'rico:Group', 'rico:CorporateBody' => 'rico:Group', 'rico:Position' => 'rico:Agent',
        'rico:Mechanism' => 'rico:Agent', 'rico:Record' => 'rico:RecordResource', 'rico:RecordSet' => 'rico:RecordResource', 'rico:RecordPart' => 'rico:RecordResource',
        'rico:Mandate' => 'rico:Rule', 'rico:Activity' => 'rico:Event'];

    /** Every class a lens may select, broadest first, and what people call it. */
    public const ENTITY_TYPES = ['rico:RecordResource' => 'Units of description', 'rico:RecordSet' => 'Record sets', 'rico:Record' => 'Records', 'rico:RecordPart' => 'Record parts',
        'rico:Agent' => 'Agents', 'rico:Person' => 'People', 'rico:Family' => 'Families', 'rico:CorporateBody' => 'Corporate bodies', 'rico:Position' => 'Positions',
        'rico:Activity' => 'Activities', 'rico:Rule' => 'Rules and mandates', 'rico:Place' => 'Places', 'rico:Instantiation' => 'Instantiations', 'rico:Concept' => 'Subjects and other terms'];

    /** @param  array<string, mixed>  $data */
    private function __construct(public readonly array $data) {}

    /**
     * The definition, checked; @throws LensError.
     *
     * @param  array<string, mixed>  $data
     */
    public static function parse(array $data, Institution $institution): self
    {
        // An empty JSON object arrives as an empty PHP array, which would be read as a list.
        if (($data['limits'] ?? null) === []) {
            unset($data['limits']);
        }
        $result = (new Validator)->validate(json_decode((string) json_encode($data)), file_get_contents(resource_path('schemas/lens-definition'.(($data['schemaVersion'] ?? null) === self::VERSION_SCOPED ? '-2' : '').'.schema.json')));
        if (! $result->isValid()) {
            $where = array_key_first((new ErrorFormatter)->format($result->error(), false));
            $unknown = array_diff(array_keys($data), ['schemaVersion', 'id', 'revision', 'creator', 'title', 'purpose', 'seeds', 'predicates', 'direction', 'depth', 'entityTypes', 'assertionKinds', 'reviewStatuses', 'catalogues', 'limits', ...(($data['schemaVersion'] ?? null) === self::VERSION_SCOPED ? ['temporal', 'spatial'] : [])]);
            throw new LensError(LensError::INVALID, $unknown !== [] ? __('A lens has no field :name.', ['name' => mb_substr((string) reset($unknown), 0, 60)])
                : __('The lens is not valid at :place.', ['place' => trim((string) $where, '/') ?: '/']));
        }

        $known = self::predicates($institution->id);
        foreach ($data['predicates'] as $iri) {
            if (isset($known[$iri])) {
                continue;
            }
            if (in_array(substr($iri, strlen(self::RICO)), self::RICO_1_2, true) && str_starts_with($iri, self::RICO)) {
                throw new LensError(LensError::UNSUPPORTED, __('This relation comes with a later version of RiC-O than the Workspace follows: :iri', ['iri' => $iri]));
            }
            throw new LensError(LensError::INVALID, __('The Workspace has no relation :iri', ['iri' => $iri]));
        }
        foreach ([['direction', [$data['direction']], 'lens-direction'], ['assertionKinds', $data['assertionKinds'], 'assertion-kind'], ['reviewStatuses', $data['reviewStatuses'], 'review-status']] as [$field, $values, $vocabulary]) {
            if (array_diff($values, Vocab::notations($vocabulary)) !== []) {
                throw new LensError(LensError::INVALID, __('The lens is not valid at :place.', ['place' => $field]));
            }
        }
        self::checkScope($data, $institution);
        foreach ($data['entityTypes'] ?? [] as $iri) {
            if (! isset(self::ENTITY_TYPES[self::prefixed($iri)])) {
                throw new LensError(LensError::INVALID, __('A lens cannot select entities of the type :iri', ['iri' => $iri]));
            }
        }
        // A lens reads this institution's catalogue alone; another's would be a federated run, which is not offered.
        if (array_diff($data['catalogues'] ?? [], [$institution->base_iri]) !== []) {
            throw new LensError(LensError::UNSUPPORTED, __('A lens reads only the catalogue of :name.', ['name' => $institution->name]));
        }

        $data['title'] = trim($data['title']);
        $data['purpose'] = trim($data['purpose'] ?? '');
        $data['entityTypes'] ??= [];
        $data['catalogues'] = [$institution->base_iri];
        $data['limits'] ??= [];
        // Kept with the revision by the server, never taken from what was sent.
        unset($data['id'], $data['revision'], $data['creator']);

        return new self($data);
    }

    /** One kept before, checked when it was kept. */
    public static function kept(array $data): self
    {
        return new self($data);
    }

    /**
     * The relations a lens may follow: each property IRI the Workspace writes, how it reads from its subject, the
     * relation types it stands for, and whether it is the same from both ends.
     *
     * @return array<string, array{phrase: string, types: list<string>, kinds: list<string>, symmetric: bool}>
     */
    public static function predicates(?string $institutionId): array
    {
        $found = [self::INCLUDED_IN => ['phrase' => __('is or was included in'), 'types' => [], 'kinds' => [], 'symmetric' => false],
            self::HELD_BY => ['phrase' => __('is or was held by'), 'types' => [], 'kinds' => [], 'symmetric' => false]];
        foreach (RelationTypes::all($institutionId) as $type) {
            if ($type['ric_property'] === null) {
                continue;
            }
            $iri = self::iri($type['ric_property']);
            $phrase = RelationTypes::phrase($type, true);
            $found[$iri] ??= ['phrase' => $phrase, 'types' => [], 'kinds' => [], 'symmetric' => $type['symmetric']];
            $found[$iri]['types'][] = $type['concept_id'];
            $found[$iri]['kinds'][] = $type['kind'];
            if (! $type['local'] && ! str_contains($found[$iri]['phrase'], $phrase)) {
                $found[$iri]['phrase'] .= ' / '.$phrase;
            }
        }

        return $found;
    }

    /** The terms, dates and place relations a condition on time or place names are ones the Workspace knows. */
    private static function checkScope(array $data, Institution $institution): void
    {
        $terms = isset($data['temporal']) ? [['temporal/role', 'lens-date-role'], ['temporal/mode', 'lens-date-mode'], ['temporal/unknown', 'lens-unknown']] : [];
        foreach ([...$terms, ...(isset($data['spatial']) ? [['spatial/unknown', 'lens-unknown']] : [])] as [$place, $vocabulary]) {
            if (! in_array(data_get($data, str_replace('/', '.', $place)), Vocab::notations($vocabulary), true)) {
                throw new LensError(LensError::INVALID, __('The lens is not valid at :place.', ['place' => $place]));
            }
        }
        [$from, $to] = [$data['temporal']['from'] ?? null, $data['temporal']['to'] ?? null];
        foreach (array_filter([$from, $to]) as $date) {
            if (! Edtf::valid($date)) {
                throw new LensError(LensError::INVALID, __('There is no such date: :date', ['date' => $date]));
            }
        }
        if ($from !== null && $to !== null && Edtf::bounds($from)[0] > Edtf::bounds($to)[1]) {
            throw new LensError(LensError::INVALID, __('The period ends before it starts.'));
        }
        $roles = self::placeRoles($institution->id);
        foreach ($data['spatial']['roles'] ?? [] as $iri) {
            if (! isset($roles[$iri])) {
                throw new LensError(LensError::INVALID, __('That relation does not relate anything to a place: :iri', ['iri' => $iri]));
            }
        }
    }

    /**
     * The relations that relate something to a place, each with the kinds at its other end. Where a container is kept
     * is not one of them, nor is one place lying in another.
     *
     * @return array<string, array{phrase: string, kinds: list<string>}>
     */
    public static function placeRoles(?string $institutionId): array
    {
        $predicates = self::predicates($institutionId);
        $found = [];
        foreach (RelationTypes::all($institutionId) as $type) {
            if ($type['ric_property'] === null || $type['kind'] === 'location') {
                continue;
            }
            foreach ($type['pairs'] as [$source, $target]) {
                if (($source === 'place') !== ($target === 'place')) {
                    $iri = self::iri($type['ric_property']);
                    $found[$iri] ??= ['phrase' => $predicates[$iri]['phrase'], 'kinds' => []];
                    $found[$iri]['kinds'][] = $source === 'place' ? $target : $source;
                }
            }
        }

        return $found;
    }

    /** A prefixed term as a full IRI. */
    public static function iri(string $term): string
    {
        return str_replace(['rico:', 'openricx:'], [self::RICO, self::OPENRICX], $term);
    }

    /** A full IRI as a prefixed term. */
    public static function prefixed(string $iri): string
    {
        return str_replace([self::RICO, self::OPENRICX], ['rico:', 'openricx:'], $iri);
    }

    /** Does the lens select an entity of this RiC-O class? With no types named, it selects every one. */
    public function selects(string $class): bool
    {
        if ($this->data['entityTypes'] === []) {
            return true;
        }
        for ($c = $class; $c !== null; $c = self::BROADER[$c] ?? null) {
            if (in_array(self::iri($c), $this->data['entityTypes'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The limits it runs under: what it asks, never more than the institution's, nor those than the ceiling.
     *
     * @return array{nodes: int, edges: int, seconds: int}
     */
    public function limits(Institution $institution, bool $public): array
    {
        $limits = [];
        foreach (config('workspace.lenses.ceiling') as $key => $ceiling) {
            $limits[$key] = (int) min(array_filter([$ceiling, $institution->lens_limits[$key] ?? null, $this->data['limits'][$key] ?? null, $public ? config("workspace.lenses.public.$key") : null]));
        }

        return $limits;
    }
}
