<?php

// RelaRiC - reads Dublin Core into units of description, each element mapped to RiC-O through the OpenRiC dcterms to
// RiC-O crosswalk (openric/relaric#29), so the mapping comes from one published file and not from a table kept here.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Reads oai_dc (one record, or an OAI-PMH answer of many), any XML whose records are elements holding dc: or dcterms:
// elements (simple or qualified Dublin Core), and a CSV whose headings are Dublin Core terms (title, dc:title, dc.title,
// dcterms:title), several values in one cell divided by |; or a ZIP of such files. The fifteen elements of dc: are read as the dcterms: terms
// of the same name, as DCMI defines them.
//
// The crosswalk is a pinned copy (resources/crosswalks), named by the specification release it came with. For each
// term: its closeMatch, when RelaRiC holds that RiC-O property, is used as it stands. A broad, narrow or related match
// is never used silently: it is used only where RelaRiC holds its target, and the report says which statement was used
// and that the meaning differs. A term whose targets RelaRiC holds none of is kept, with its term, in the unit's general
// note, and the report says so. A mapping found wrong is raised on openric/spec#120 and changed there, not here.

namespace App\Exchange\Import;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;

final class DublinCoreReader
{
    public const SPEC = '0.64.0';

    public const DC = 'http://purl.org/dc/elements/1.1/';

    public const DCTERMS = 'http://purl.org/dc/terms/';

    public const OAI_DC = 'http://www.openarchives.org/OAI/2.0/oai_dc/';

    /**
     * What RelaRiC does with each RiC-O property the crosswalk names, in the order a choice prefers them: an ISAD(G)
     * element by notation, or a part of the unit (prefixed ':').
     */
    private const TARGETS = [
        'rico:title' => 'title', 'rico:scopeAndContent' => 'scope-and-content', 'rico:generalDescription' => 'note', 'rico:history' => 'archival-history',
        'rico:structure' => 'arrangement', 'rico:accruals' => 'accruals', 'rico:conditionsOfAccess' => 'conditions-governing-access',
        'rico:conditionsOfUse' => 'conditions-governing-reproduction', 'rico:hasExtent' => 'extent', 'rico:identifier' => ':identifier',
        'rico:hasOrHadLanguage' => ':language', 'rico:hasCreator' => ':creator', 'rico:isAssociatedWithPlace' => ':place', 'rico:hasOrHadSubject' => ':subject',
        'rico:hasCreationDate' => ':date-creation', 'rico:date' => ':date-associated',
        'rico:isAssociatedWithDate' => ':date-associated', 'rico:isOrWasIncludedIn' => ':parent', 'rico:isRelatedTo' => ':related',
        'rico:isRecordResourceAssociatedWithRecordResource' => ':related',
    ];

    /** @var array<string, list<array{match: string, target: string}>> dcterms term => its statements, in the file's order */
    private static array $crosswalk = [];

    private Report $report;

    /** @return list<UnitDraft> */
    public function read(string $content, string $language, Report $report): array
    {
        $this->report = $report;
        $records = [];
        foreach (self::files($content) as [$where, $file]) {
            foreach (str_starts_with(ltrim($file), '<') ? $this->xmlRecords($file) : $this->csvRecords($file) as [$location, $values]) {
                $records[] = [$where.$location, $values];
            }
        }
        if ($records === []) {
            throw new InvalidArgumentException(__('The file holds no Dublin Core: no element of dc: or dcterms:, and no column named by a Dublin Core term.'));
        }
        $drafts = [];
        foreach ($records as [$location, $values]) {
            $drafts[] = $this->draft($location, $values, $language);
        }

        return $drafts;
    }

    /**
     * The files of an import: one, or those of a ZIP, which the upload keeps as a JSON list of names and contents.
     *
     * @return list<array{0: string, 1: string}> the place to name in the report, and the file
     */
    public static function files(string $content): array
    {
        if (! str_starts_with(ltrim($content), '[')) {
            return [['', $content]];
        }

        return array_map(fn (array $file) => [$file['name'].', ', (string) $file['content']], json_decode($content, true, 512, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, list<array{match: string, target: string}>> */
    public static function crosswalk(): array
    {
        if (self::$crosswalk === []) {
            preg_match_all('/^dcterms:([A-Za-z]+) skos:([a-z]+)Match rico:([A-Za-z]+) \.$/m', (string) file_get_contents(resource_path('crosswalks/dcterms-rico-'.self::SPEC.'.ttl')), $m, PREG_SET_ORDER);
            foreach ($m as [, $term, $match, $target]) {
                self::$crosswalk[$term][] = ['match' => $match, 'target' => 'rico:'.$target];
            }
        }

        return self::$crosswalk;
    }

    /**
     * The records of an XML file: each oai_dc:dc, else each element that holds Dublin Core elements.
     *
     * @return list<DOMElement>
     */
    public static function recordElements(DOMDocument $document): array
    {
        $oai = iterator_to_array($document->getElementsByTagNameNS(self::OAI_DC, 'dc'));
        if ($oai !== []) {
            return $oai;
        }
        $found = [];
        foreach ([self::DC, self::DCTERMS] as $namespace) {
            foreach ($document->getElementsByTagNameNS($namespace, '*') as $element) {
                $parent = $element->parentNode;
                if ($parent instanceof DOMElement && ! in_array($parent->namespaceURI, [self::DC, self::DCTERMS], true)) {
                    $found[spl_object_id($parent)] = $parent;
                }
            }
        }

        return array_values($found);
    }

    /** @return list<array{0: string, 1: list<array{term: string, value: string, language: ?string}>}> */
    private function xmlRecords(string $content): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            // No network, and no entity replaced by a file's contents.
            if (! $document->loadXML($content, LIBXML_NONET)) {
                throw new InvalidArgumentException(__('The file is not well-formed XML.'));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $records = [];
        foreach (self::recordElements($document) as $n => $record) {
            $values = [];
            foreach ($record->childNodes as $child) {
                if ($child instanceof DOMElement && in_array($child->namespaceURI, [self::DC, self::DCTERMS], true)) {
                    $lang = $child->getAttributeNS('http://www.w3.org/XML/1998/namespace', 'lang');
                    $values[] = ['term' => $child->localName, 'value' => trim($child->textContent), 'language' => $lang !== '' ? $lang : null];
                }
            }
            $records[] = ['record '.($n + 1).', line '.$record->getLineNo(), $values];
        }

        return $records;
    }

    /** @return list<array{0: string, 1: list<array{term: string, value: string, language: ?string}>}> */
    private function csvRecords(string $content): array
    {
        $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), preg_split('/\r\n|\n|\r/', trim($content)) ?: []);
        $terms = [];
        foreach (array_shift($rows) ?? [] as $i => $heading) {
            $term = (string) preg_replace('/^(dcterms|dc)[:.]/i', '', trim((string) $heading, " \t\xEF\xBB\xBF"));
            if (isset(self::crosswalk()[$term])) {
                $terms[$i] = $term;
            } elseif (trim((string) $heading) !== '') {
                $this->report->once((string) $heading, __('This column is not a Dublin Core term, so it was not read.'));
            }
        }
        if ($terms === []) {
            return [];
        }
        $records = [];
        foreach ($rows as $n => $cells) {
            $values = [];
            foreach ($terms as $i => $term) {
                foreach (explode('|', (string) ($cells[$i] ?? '')) as $value) {
                    $values[] = ['term' => $term, 'value' => trim($value), 'language' => null];
                }
            }
            $records[] = ['row '.($n + 2), $values];
        }

        return $records;
    }

    /** @param  list<array{term: string, value: string, language: ?string}>  $values */
    private function draft(string $location, array $values, string $language): UnitDraft
    {
        $draft = new UnitDraft;
        $draft->location = $location;
        $kept = [];
        foreach ($values as ['term' => $term, 'value' => $value, 'language' => $lang]) {
            if ($value === '') {
                continue;
            }
            $lang ??= $language;
            [$target, $statement] = $this->target($term);
            $action = $target === null ? null : self::TARGETS[$target];
            match (true) {
                $action === null => $kept[] = 'dcterms:'.$term.': '.$value,
                ! str_starts_with($action, ':') => $draft->value($lang, $action, $value),
                $action === ':identifier' => $this->identifier($draft, $value),
                $action === ':language' => $draft->value($lang, preg_match('/^[a-z]{2,3}$/', $value) ? 'languages-of-material-codes' : 'languages-of-material', $value),
                $action === ':creator' => $draft->creators[] = ['name' => $value, 'type' => null, 'iri' => null, 'relation' => 'creation', 'history' => null],
                $action === ':subject' => $draft->subjects[] = ['name' => $value, 'iri' => null],
                $action === ':place' => $draft->places[] = ['name' => $value, 'iri' => null],
                str_starts_with($action, ':date-') => $draft->dates[] = ['property' => substr($action, 6), 'normalized' => self::iso($value), 'expressed' => self::iso($value) === null ? $value : null, 'language' => $lang],
                $action === ':parent' && self::isIri($value) => $draft->parentIri = $value,
                $action === ':related' && self::isIri($value) => $draft->associated[] = $value,
                default => $draft->value($lang, $action === ':parent' ? 'note' : 'related-units', $action === ':parent' ? 'dcterms:'.$term.': '.$value : $value),
            };
            if ($statement !== null) {
                $this->report->once('dcterms:'.$term, $statement, 'note');
            }
        }
        if ($kept !== []) {
            $draft->value($language, 'note', implode("\n", $kept));
        }
        // A record without an identifier is keyed on what it says, so reading it again finds it and another record never does.
        $draft->key = $draft->identifier ?? 'dc:'.hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
        $draft->stableKey = $draft->identifier !== null;
        if ($draft->title() === null) {
            $this->report->issue($location, 'dcterms:title', null, __('The record has no title.'), 'note');
        }

        return $draft;
    }

    /**
     * The RiC-O property a term is read as, and what the report says of the statement used.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function target(string $term): array
    {
        $statements = self::crosswalk()[$term] ?? [];
        $cite = fn (array $s) => 'dcterms:'.$term.' skos:'.$s['match'].'Match '.$s['target'];
        foreach ($statements as $s) {
            if ($s['match'] === 'close' && isset(self::TARGETS[$s['target']])) {
                return [$s['target'], __('Read by the OpenRiC crosswalk (specification :spec): :statement.', ['spec' => self::SPEC, 'statement' => $cite($s)])];
            }
        }
        $held = array_values(array_filter($statements, fn ($s) => isset(self::TARGETS[$s['target']])));
        usort($held, fn ($a, $b) => array_search($a['target'], array_keys(self::TARGETS), true) <=> array_search($b['target'], array_keys(self::TARGETS), true));
        if ($held !== []) {
            return [$held[0]['target'], __('Read by the OpenRiC crosswalk (specification :spec): :statement. It is a :match match, not a close one, so the meaning differs: check these values.', ['spec' => self::SPEC, 'statement' => $cite($held[0]), 'match' => $held[0]['match'] === 'broad' ? __('broad') : ($held[0]['match'] === 'narrow' ? __('narrow') : __('related'))])];
        }
        $this->report->once('dcterms:'.$term, $statements === []
            ? __('This is not a Dublin Core term the crosswalk knows; its values are kept in the general note.')
            : __('RelaRiC holds none of what the crosswalk maps this term to (:targets); its values are kept in the general note.', ['targets' => implode(', ', array_unique(array_column($statements, 'target')))]), 'note');

        return [null, null];
    }

    private function identifier(UnitDraft $draft, string $value): void
    {
        // The first identifier that is not an address is the unit's own; the rest are kept as other identifiers.
        if ($draft->identifier === null && ! self::isIri($value)) {
            $draft->identifier = $value;
        } else {
            $draft->identifiers[] = ['type' => 'other', 'value' => $value];
        }
    }

    private static function isIri(string $value): bool
    {
        return (bool) preg_match('#^https?://\S+$#', $value);
    }

    /** An ISO 8601 date or interval as RelaRiC keeps it, or null when the value is written otherwise. */
    private static function iso(string $value): ?string
    {
        $part = '\d{4}(-\d{2}(-\d{2})?)?';

        return preg_match("#^$part(/$part)?$#", $value) ? $value : null;
    }
}
