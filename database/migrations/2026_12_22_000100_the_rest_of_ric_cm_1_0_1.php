<?php

// RelaRiC - what RiC-CM 1.0.1 names and RelaRiC did not (docs/conformance/2026-12-21-ric-cm-1.0.1-names.md): eighteen
// relations, four kinds of vocabulary for types (demographic group, family, representation, mandate), four notes and
// extents as fields, and an activity's date of occurrence.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use App\Vocabulary\SkosImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const VOCAB = 'https://workspace.openric.org/vocab/';

    /** The kinds a record resource or a carrier of it comes from, to an agent. */
    private const FROM_BOTH = [['record', 'agent'], ['instantiation', 'agent']];

    /** RiC-O 1.1 gives some relations to a record or part of one, not to a record set. */
    private const ONE = 'record:Record|RecordPart';

    /** notation => [pairs, forward, inverse, the same in Afrikaans, class, property, inverse property, the kind of vocabulary its target is in] */
    private const TYPES = [
        // The broad one first: a disputed relation read from its class alone is then the broad one.
        'provenance' => [self::FROM_BOTH, 'has as its provenance', 'is the provenance of', 'het as herkoms', 'is die herkoms van', 'rico:OrganicProvenanceRelation', 'rico:hasOrganicProvenance', 'rico:isOrganicProvenanceOf'],
        'sender' => [self::FROM_BOTH, 'was sent by', 'sent', 'is gestuur deur', 'het gestuur', 'rico:OrganicProvenanceRelation', 'rico:hasSender', 'rico:isSenderOf'],
        'addressee' => [self::FROM_BOTH, 'was addressed to', 'is the addressee of', 'is gerig aan', 'is die geadresseerde van', 'rico:OrganicProvenanceRelation', 'rico:hasAddressee', 'rico:isAddresseeOf'],
        'receiver' => [self::FROM_BOTH, 'was received by', 'received', 'is ontvang deur', 'het ontvang', 'rico:AccumulationRelation', 'rico:hasReceiver', 'rico:isReceiverOf'],
        'collector' => [self::FROM_BOTH, 'was collected by', 'collected', 'is versamel deur', 'het versamel', 'rico:AccumulationRelation', 'rico:hasCollector', 'rico:isCollectorOf'],
        'authorship' => [[['record:Record', 'person'], ['record:Record', 'group'], ['record:Record', 'position']], 'has as its author', 'is the author of', 'het as outeur', 'is die outeur van', 'rico:AuthorshipRelation', 'rico:hasAuthor', 'rico:isAuthorOf'],
        'constituent' => [[[self::ONE, self::ONE]], 'has or had as a constituent', 'is or was a constituent of', 'het of het gehad as bestanddeel', 'is of was \'n bestanddeel van', 'rico:WholePartRelation', 'rico:hasOrHadConstituent', 'rico:isOrWasConstituentOf'],
        'component' => [[['instantiation', 'instantiation']], 'has or had as a component', 'is or was a component of', 'het of het gehad as komponent', 'is of was \'n komponent van', 'rico:WholePartRelation', 'rico:hasOrHadComponent', 'rico:isOrWasComponentOf'],
        'draft' => [[[self::ONE, self::ONE]], 'is a draft of', 'has as a draft', 'is \'n konsep van', 'het as konsep', 'rico:RecordResourceGeneticRelation', 'rico:isDraftOf', 'rico:hasDraft'],
        'reply' => [[['record', 'record']], 'was answered by', 'is a reply to', 'is beantwoord deur', 'is \'n antwoord op', 'rico:RecordResourceToRecordResourceRelation', 'rico:hasReply', 'rico:isReplyTo'],
        'migration' => [[['instantiation', 'instantiation']], 'was migrated into', 'was migrated from', 'is gemigreer na', 'is gemigreer van', 'rico:MigrationRelation', 'rico:migratedInto', 'rico:migratedFrom'],
        'main-subject' => [[['record', 'concept'], ['record', 'place'], ['record', 'agent'], ['record', 'activity']], 'is or was mainly about', 'is or was the main subject of', 'gaan of het gegaan hoofsaaklik oor', 'is of was die hoofonderwerp van', 'rico:Relation', 'rico:hasOrHadMainSubject', 'rico:isOrWasMainSubjectOf', 'subject'],
        'temporal-order' => [[['record', 'record'], ['activity', 'activity'], ['agent', 'agent'], ['instantiation', 'instantiation'], ['rule', 'rule']], 'comes before, in time,', 'comes after, in time,', 'kom in tyd voor', 'kom in tyd na', 'rico:TemporalRelation', 'rico:precedesInTime', 'rico:followsInTime'],
        'authority' => [[['agent', 'agent'], ['agent', 'place'], ['agent', 'activity'], ['agent', 'record'], ['agent', 'rule']], 'has or had authority over', 'is or was under the authority of', 'het of het gehad gesag oor', 'is of was onder die gesag van', 'rico:AuthorityRelation', 'rico:hasOrHadAuthorityOver', 'rico:isOrWasUnderAuthorityOf'],
        'event-association' => [[['activity', 'record'], ['activity', 'agent'], ['activity', 'place'], ['activity', 'rule'], ['activity', 'instantiation']], 'is an event associated with', 'is associated with the event', 'is \'n gebeurtenis wat verband hou met', 'hou verband met die gebeurtenis', 'rico:EventRelation', 'rico:isEventAssociatedWith', 'rico:isAssociatedWithEvent'],
        'jurisdiction' => [[['place', 'agent']], 'is or was the jurisdiction of', 'has or had jurisdiction over', 'is of was die jurisdiksie van', 'het of het gehad jurisdiksie oor', 'rico:PlaceRelation', 'rico:isOrWasJurisdictionOf', 'rico:hasOrHadJurisdiction'],
        'adjacency' => [[['place', 'place']], 'is or was next to', 'is or was next to', 'is of was langs', 'is of was langs', 'rico:PlaceRelation', 'rico:isOrWasAdjacentTo', 'rico:isOrWasAdjacentTo'],
        'overlap' => [[['place', 'place']], 'overlaps or overlapped', 'overlaps or overlapped', 'oorvleuel of het oorvleuel met', 'oorvleuel of het oorvleuel met', 'rico:PlaceRelation', 'rico:overlapsOrOverlapped', 'rico:overlapsOrOverlapped'],
        // Types, each a concept of the institution's own vocabulary of that kind.
        'demographic-group' => [[['person', 'concept'], ['group', 'concept']], 'belongs or belonged to the demographic group', 'is or was the demographic group of', 'behoort of het behoort aan die demografiese groep', 'is of was die demografiese groep van', 'rico:Relation', 'rico:hasOrHadDemographicGroup', 'rico:isOrWasDemographicGroupOf', 'demographic-group'],
        'family-type' => [[['agent:family', 'concept']], 'is a family of the type', 'is the family type of', 'is \'n familie van die tipe', 'is die familietipe van', 'rico:Relation', 'rico:hasFamilyType', 'rico:isFamilyTypeOf', 'family-type'],
        'representation-type' => [[['instantiation', 'concept']], 'represents its content as', 'is the representation type of', 'stel sy inhoud voor as', 'is die voorstellingstipe van', 'rico:Relation', 'rico:hasRepresentationType', 'rico:isRepresentationTypeOf', 'representation-type'],
        'mandate-type' => [[['rule:Mandate', 'concept']], 'is or was a mandate of the type', 'is or was the mandate type of', 'is of was \'n mandaat van die tipe', 'is of was die mandaattipe van', 'rico:Relation', 'rico:hasOrHadMandateType', 'rico:isOrWasMandateTypeOf', 'mandate-type'],
    ];

    public function up(): void
    {
        foreach (['concept-scheme-kind', 'date-property', 'description-element', 'relation-type'] as $name) {
            app(SkosImporter::class)->import(file_get_contents(resource_path("vocabularies/$name.ttl")));
        }
        foreach (self::TYPES as $notation => $type) {
            [$pairs, $forward, $inverse, $forwardAf, $inverseAf, $class, $property, $back] = $type;
            $scheme = $type[8] ?? null;
            $id = $this->concept("relation-type/$notation");
            DB::table('relation_types')->insert(['concept_id' => $id, 'self_reciprocal' => $property === $back, 'access_point' => $scheme !== null && $scheme !== 'subject',
                'ric_class' => $class, 'ric_property' => $property, 'ric_inverse' => $back, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('relation_type_pairs')->insert(array_map(fn ($p) => ['relation_type_id' => $id, 'source_kind' => $p[0], 'target_kind' => $p[1]], $pairs));
            if ($scheme !== null) {
                DB::table('relation_type_schemes')->insert(['relation_type_id' => $id, 'scheme_kind_id' => $this->concept("concept-scheme-kind/$scheme")]);
            }
            foreach (['en' => [$forward, $inverse], 'af' => [$forwardAf, $inverseAf]] as $language => [$from, $to]) {
                DB::table('relation_type_phrases')->insert(['id' => (string) Str::uuid7(), 'relation_type_id' => $id, 'language' => $language,
                    'forward' => $from, 'inverse' => $to, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $ids = array_map(fn ($n) => $this->concept("relation-type/$n"), array_keys(self::TYPES));
        foreach (['relation_type_phrases', 'relation_type_schemes', 'relation_type_pairs'] as $table) {
            DB::table($table)->whereIn('relation_type_id', $ids)->delete();
        }
        DB::table('relation_types')->whereIn('concept_id', $ids)->delete();
    }

    private function concept(string $path): string
    {
        return DB::table('concepts')->where('iri', self::VOCAB.$path)->value('id');
    }
};
