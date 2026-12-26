<?php

// RelaRiC - checks the file of an import against its own standard: EAD, EAC-CPF and EAC-F against their published
// schemas (resources/schemas/eas), a spreadsheet against the shape its columns ask for. It informs and never refuses:
// the readers take many files that break a rule, and the dry run says what becomes of each entry.
// Dublin Core against OAI's oai_dc.xsd or DCMI's qualified DC schemas (copied beside the others, imports made local).
// RiC-O is checked in the browser, by the validator of openric.org (resources/views/imports/_check.blade.php).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Exchange\Import;

use App\Exchange\Ead;
use DOMDocument;

final class FileCheck
{
    /** Different problems listed, and places listed for each; the count is of all of them. */
    private const PROBLEMS = 100;

    private const PLACES = 20;

    private const EAC_CPF = 'urn:isbn:1-931666-33-4';

    private const EAC_F = 'https://standards.openpreservation.org/eaf/v1';

    /** @var array<string, array{count: int, places: list<string>}> */
    private array $problems = [];

    private int $total = 0;

    /** @return ?array{standards: list<string>, total: int, problems: list<array{message: string, count: int, places: list<string>}>} null for RiC-O */
    public function check(string $format, string $content): ?array
    {
        $this->problems = [];
        $this->total = 0;
        $standards = match ($format) {
            'ead' => [$this->xml($content, 'ead', '')],
            'dublin-core' => array_map(fn (array $file) => $this->dublinCore($file[1], $file[0]), DublinCoreReader::files($content)),
            'eac-cpf', 'eac-f' => $this->files($content, $format),
            'csv' => [$this->table($content, 'title', 'AtoM ISAD(G) CSV')],
            'authority-csv' => [$this->table($content, 'authorizedFormOfName', 'AtoM ISAAR(CPF) CSV')],
            'repository-csv' => [$this->table($content, 'authorizedFormOfName', 'AtoM ISDIAH CSV')],
            default => null,
        };
        if ($standards === null) {
            return null;
        }
        $problems = [];
        foreach (array_slice($this->problems, 0, self::PROBLEMS, true) as $message => $found) {
            $problems[] = ['message' => (string) $message, ...$found];
        }

        return ['standards' => array_values(array_unique($standards)), 'total' => $this->total, 'problems' => $problems];
    }

    /** @return list<string> */
    private function files(string $content, string $format): array
    {
        if (! str_starts_with(ltrim($content), '[')) {
            return [$this->xml($content, $format, '')];
        }

        return array_map(fn (array $file) => $this->xml((string) $file['content'], $format, $file['name'].', '), json_decode($content, true, 512, JSON_THROW_ON_ERROR));
    }

    /** Validate one document; the name of the standard it was checked against. */
    private function xml(string $content, string $format, string $where): string
    {
        $schemas = resource_path('schemas/eas/');
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        // Whatever a file names, only the published schemas are opened while it is checked.
        libxml_set_external_entity_loader(fn (?string $public, ?string $system) => $this->schema((string) $system));
        try {
            // Read as the import reads it: no network, and no entity replaced by a file's contents.
            $document = new DOMDocument;
            $loaded = $document->loadXML($content, LIBXML_NONET);
            $root = $document->documentElement;
            [$name, $namespace, $file] = match ($format) {
                'eac-cpf' => ['EAC-CPF 2010', self::EAC_CPF, 'eac-cpf-2010.xsd'],
                'eac-f' => ['EAC-F 1.0.0', self::EAC_F, 'eaf-1.0.0.xsd'],
                default => $root?->namespaceURI === Ead::EAD3 || ($root?->namespaceURI === null && $root?->getElementsByTagName('control')->length)
                    ? ['EAD3 1.1.1', Ead::EAD3, 'ead3-1.1.1.xsd'] : ['EAD 2002', Ead::EAD2002, 'ead-2002.xsd'],
            };
            if (! $loaded || $root === null) {
                $this->collect($where);

                return $name;
            }
            libxml_clear_errors();
            if ($root->namespaceURI === null) {
                if ($file === 'ead-2002.xsd') {
                    // EAD 2002 without a namespace is the DTD's form, as AtoM writes it. The file's own document type is
                    // left out, so nothing it names is loaded; its lines stay where they were.
                    [$doctype, $length, $start] = $this->prolog($content);
                    $body = $doctype === null ? $content : substr_replace($content, str_repeat("\n", substr_count(substr($content, $doctype, $length), "\n")), $doctype, $length);
                    $start -= $length - ($doctype === null ? 0 : substr_count(substr($content, $doctype, $length), "\n"));
                    $body = substr_replace($body, '<!DOCTYPE ead SYSTEM "'.$schemas.'ead-2002.dtd">', $start, 0);
                    (new DOMDocument)->loadXML($body, LIBXML_NONET | LIBXML_DTDVALID);
                    $this->collect($where);

                    return $name.' (DTD)';
                }
                // The import reads a file without a namespace, so its elements are checked as if it had one.
                $this->add('The file gives no namespace; it should be '.$namespace, $where.'line '.$root->getLineNo());
                $start = $this->prolog($content)[2] + 1 + strlen((string) $root->nodeName);
                $document->loadXML(substr_replace($content, ' xmlns="'.$namespace.'"', $start, 0), LIBXML_NONET);
                libxml_clear_errors();
            }
            $document->schemaValidate($schemas.$file);
            $this->collect($where);

            return $name;
        } finally {
            libxml_set_external_entity_loader(null);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Dublin Core (openric/relaric#29): each oai_dc record against OAI's oai_dc.xsd, and each record of other XML against
     * DCMI's qualified DC container, which takes the elements of dc: and dcterms:. A CSV is checked for Dublin Core headings.
     */
    private function dublinCore(string $content, string $where): string
    {
        if (! str_starts_with(ltrim($content), '<')) {
            $header = str_getcsv(strtok(preg_replace('/^\xEF\xBB\xBF/', '', $content) ?: '', "\r\n") ?: '', ',', '"', '');
            $terms = array_filter($header, fn ($h) => isset(DublinCoreReader::crosswalk()[(string) preg_replace('/^(dcterms|dc)[:.]/i', '', trim((string) $h))]));
            if ($terms === []) {
                $this->add('No heading is a Dublin Core term', $where.'row 1');
            }

            return 'Dublin Core terms (CSV headings)';
        }
        $schemas = resource_path('schemas/eas/');
        $previous = libxml_use_internal_errors(true);
        libxml_set_external_entity_loader(fn (?string $public, ?string $system) => $this->schema((string) $system));
        try {
            $document = new DOMDocument;
            if (! $document->loadXML($content, LIBXML_NONET)) {
                $this->collect($where);

                return 'Dublin Core';
            }
            $oai = false;
            foreach (DublinCoreReader::recordElements($document) as $n => $record) {
                libxml_clear_errors();
                $one = new DOMDocument;
                if ($record->namespaceURI === DublinCoreReader::OAI_DC) {
                    $oai = true;
                    $one->appendChild($one->importNode($record, true));
                    $one->schemaValidate($schemas.'oai_dc.xsd');
                } else {
                    $box = $one->appendChild($one->createElement('qualifieddc'));
                    foreach ($record->childNodes as $child) {
                        if ($child instanceof \DOMElement && in_array($child->namespaceURI, [DublinCoreReader::DC, DublinCoreReader::DCTERMS], true)) {
                            $box->appendChild($one->importNode($child, true));
                        }
                    }
                    $one->schemaValidate($schemas.'qualifieddc.xsd');
                }
                foreach (libxml_get_errors() as $error) {
                    $this->add(rtrim(preg_replace('/\{[^{}\s]*\}/', '', trim($error->message)), '.'), $where.'record '.($n + 1).', line '.$record->getLineNo());
                }
            }

            return $oai ? 'Dublin Core (oai_dc, OAI-PMH 2.0)' : 'Dublin Core (DCMI qualified DC)';
        } finally {
            libxml_set_external_entity_loader(null);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Where a well-formed file's document type and root element start: past the XML declaration, comments and processing
     * instructions, which may themselves mention a document type or the root's name (#52).
     *
     * @return array{0: ?int, 1: int, 2: int} the document type's offset (null if none) and length, and the root's offset
     */
    private function prolog(string $content): array
    {
        $skip = '(?:\s+|<\?.*?\?>|<!--.*?-->)*';
        $quoted = '(?:"[^"]*"|\'[^\']*\')';
        preg_match('/\A(?:\xEF\xBB\xBF)?'.$skip.'/s', $content, $before);
        $at = strlen($before[0]);
        $doctype = null;
        $length = 0;
        if (preg_match('/\G<!DOCTYPE\s(?:[^\[>"\']|'.$quoted.')*(?:\[(?:<!--.*?-->|[^\]"\']|'.$quoted.')*\]\s*)?>/s', $content, $found, 0, $at)) {
            [$doctype, $length] = [$at, strlen($found[0])];
            preg_match('/\G'.$skip.'/s', $content, $after, 0, $at + $length);
            $at += $length + strlen($after[0]);
        }

        return [$doctype, $length, $at];
    }

    /** The path of one of the published schemas, or null for anything else, which the parser then does not open. */
    private function schema(string $system): ?string
    {
        $path = realpath((string) preg_replace('#^file://#', '', $system));

        return $path !== false && dirname($path) === realpath(resource_path('schemas/eas')) ? $path : null;
    }

    private function collect(string $where): void
    {
        foreach (libxml_get_errors() as $error) {
            // {urn:isbn:1-931666-22-9}unitid says no more to an archivist than unitid.
            $this->add(rtrim(preg_replace('/\{[^{}\s]*\}/', '', trim($error->message)), '.'), $where.'line '.$error->line);
        }
    }

    /** What the reader takes in silence: headings given twice, rows that do not fit them, entries without a name, parents not in the file. */
    private function table(string $content, string $name, string $standard): string
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $content));
        rewind($stream);
        $header = array_map(fn ($h) => trim((string) $h), fgetcsv($stream, escape: '') ?: []);
        foreach (array_count_values($header) as $heading => $times) {
            if ($heading !== '' && $times > 1) {
                $this->add("The heading $heading is given $times times; only the last column under it is read", 'row 1');
            }
        }
        if (in_array('', $header, true)) {
            $this->add('A column has no heading', 'row 1');
        }
        if (! in_array($name, $header, true)) {
            $this->add("The heading $name is missing", 'row 1');
        }
        $columns = array_flip($header);
        $named = $ids = $parents = [];
        for ($line = 2; ($row = fgetcsv($stream, escape: '')) !== false; $line++) {
            if ($row === [null] || implode('', $row) === '') {
                continue;
            }
            if (count($row) > count($header)) {
                $this->add('The row has more cells than there are headings; the extra cells are not read', "row $line");
            } elseif (count($row) < count($header)) {
                $this->add('The row has fewer cells than there are headings', "row $line");
            }
            $cell = fn (string $column) => trim((string) ($row[$columns[$column] ?? -1] ?? ''));
            $id = $cell('legacyId');
            // A second row under one legacyId is a translation, and may leave the name out.
            if (isset($columns[$name]) && $cell($name) === '' && ($id === '' || ! isset($ids[$id]))) {
                $this->add("The row has no $name", "row $line");
            }
            if ($id !== '') {
                $culture = $cell('culture');
                if (isset($named[$id][$culture])) {
                    $this->add('The legacyId was given to an earlier row in the same language', "row $line ($id)");
                }
                $named[$id][$culture] = $ids[$id] = true;
            }
            if (($parent = $cell('parentId')) !== '') {
                $parents[$line] = $parent;
            }
        }
        fclose($stream);
        foreach ($parents as $line => $parent) {
            if (! isset($ids[$parent])) {
                $this->add('The parentId is not the legacyId of a row in this file; its parent must have been imported before, from the same source', "row $line ($parent)");
            }
        }

        return $standard;
    }

    private function add(string $message, string $place): void
    {
        $this->total++;
        $this->problems[$message] ??= ['count' => 0, 'places' => []];
        $this->problems[$message]['count']++;
        if (count($this->problems[$message]['places']) < self::PLACES) {
            $this->problems[$message]['places'][] = $place;
        }
    }
}
