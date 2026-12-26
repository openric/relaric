<?php

// RelaRiC - what AtoM writes into its EAD and EAC-CPF exports is read where it belongs: its description control
// fields, written as odd notes, are not run into the general note, and a name's authorizedForm that names a
// conventionDeclaration by its abbreviation is read as that declaration's citation (found on 26 December 2026 in
// the learn-atom Riverside finding aid and its authority record for Priya Naidoo).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Exchange\Import\EacCpfReader;
use App\Exchange\Import\EadReader;
use App\Exchange\Import\Report;
use Tests\TestCase;

class AtomExportReadingTest extends TestCase
{
    public function test_atom_odd_notes_are_read_as_description_control_not_as_the_note(): void
    {
        $ead = '<ead><eadheader><eadid>RCS</eadid><filedesc><titlestmt><titleproper>t</titleproper></titlestmt></filedesc></eadheader>'
            .'<archdesc level="fonds"><did><unittitle>Riverside Choral Society records</unittitle></did>'
            .'<odd type="publicationStatus"><p>Published</p></odd><odd type="levelOfDetail"><p>Full</p></odd>'
            .'<odd type="statusDescription"><p>Final</p></odd><odd type="descriptionIdentifier"><p>RCA-D-001</p></odd>'
            .'<odd type="institutionIdentifier"><p>RCA</p></odd><odd><p>Accession register, entry 2003/014.</p></odd>'
            .'</archdesc></ead>';
        $report = new Report;
        $unit = app(EadReader::class)->read($ead, 'en', $report)[0];

        $this->assertSame('Accession register, entry 2003/014.', $unit->values['en']['note']);
        $this->assertSame('RCA', $unit->values['en']['institution-identifier']);
        $this->assertSame(['RCA-D-001', 'Final', 'Full'], [$unit->descriptionIdentifier, $unit->status, $unit->detail]);
        $this->assertSame(['publicationStatus'], array_column(array_filter($report->issues, fn ($i) => $i['kind'] !== 'created'), 'field'));
    }

    public function test_an_authorised_form_naming_a_convention_declaration_reads_its_citation(): void
    {
        $eac = fn (string $form, string $declaration) => '<eac-cpf xmlns="urn:isbn:1-931666-33-4"><control><recordId>naidoo-priya</recordId>'
            .$declaration.'</control><cpfDescription><identity><entityType>person</entityType>'
            .'<nameEntry><part>Naidoo, Priya</part><authorizedForm>'.$form.'</authorizedForm></nameEntry></identity></cpfDescription></eac-cpf>';
        $read = fn (string $xml) => app(EacCpfReader::class)->read($xml, 'en', new Report)[0]->values['en']['agent-rules-conventions'];

        // AtoM: the form names the declaration.
        $this->assertSame('ISAAR(CPF), 2nd edition', $read($eac('conventionDeclaration',
            '<conventionDeclaration><abbreviation>conventionDeclaration</abbreviation><citation>ISAAR(CPF), 2nd edition</citation></conventionDeclaration>')));
        // RelaRiC's own export: the form holds the rules themselves.
        $this->assertSame('ISAAR(CPF), 2nd edition', $read($eac('ISAAR(CPF), 2nd edition', '')));
    }
}
