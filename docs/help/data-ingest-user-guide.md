---
title: Importing
category: Import and export
order: 10
routes: imports.*
adapted_from: data-ingest-user-guide.md
---

# Importing

Most institutions arrive at RelaRiC with descriptions already written, in AtoM, in spreadsheets or in EAD finding aids. The import takes them in, and shows you what it will do before it does anything.

The screens are under **Import and export**, **Imports** (`/imports`).

## What it reads

| Format | Becomes |
|---|---|
| CSV in AtoM's ISAD(G) columns | Archival descriptions |
| EAD 2002 or EAD3 | Archival descriptions, with the hierarchy of the finding aid |
| CSV in AtoM's ISAAR(CPF) columns | Authority records |
| CSV in AtoM's ISDIAH columns | Repositories |
| EAC-CPF, one file or a ZIP of files | Authority records |
| EAC-F, one file or a ZIP of files | Activities |
| RiC-O in JSON-LD, Turtle or RDF/XML | Records, with the authority records and repositories the file describes |
| Dublin Core: oai_dc (one record or an OAI-PMH answer), simple or qualified DC XML, one file or a ZIP of files, or a CSV of Dublin Core columns | Archival descriptions, each element read through the OpenRiC crosswalk |

A CSV import also reads an Excel or OpenDocument spreadsheet, as its first sheet, and a ZIP holding one CSV or spreadsheet together with the files its rows name in `digitalObjectPath`, which come in as the records' digital copies. A file may be up to 20 MB, in UTF-8.

From an EAC-CPF file, the rules and conventions a name follows are read as written. AtoM writes a short code there (*conventionDeclaration*) that points to a declaration in the file's control section; the import reads that declaration's text, such as *ISAAR(CPF), 2nd edition*, rather than the code.

Importing AtoM data as a whole? Import the repositories first, then the authority records, then the archival descriptions, each with the same source, so the descriptions find their holders and creators.

## The steps

1. **New import.** Choose the format and the file, the language it is written in (from a list, the most used first), and its **source**, such as *AtoM, Riverside, 2026*. Importing again from the same source updates what it made rather than making it twice.
2. **Choices.** For archival descriptions, choose the repository that holds the top-level units, what to do with units that have no level of description (AtoM allows that; RelaRiC does not, because the level decides whether a unit is a record set, a record or a record part), whether to classify what it creates, and whether to create subjects, places, occupations and documentary forms not yet in the vocabularies.
3. **Mapping.** Column headings the import does not know are shown for you to map to a field, or to leave out.
4. **Dry run.** Uploading always makes a dry run: the import is made and rolled back, and its report says what each entry would become and every field that cannot be taken as given, row by row. Nothing is written.
5. **Validation.** The same page says whether the file is valid by the rules of its own format, and lists each problem with the lines it is on. See below.
6. **Import.** Once you have read the report, choose **Import**. Every entry is made as a draft.

Every import stays listed with its report, run or not.

## Is the file valid?

Every file is checked against its own standard when it is uploaded:

| Format | Checked against |
|---|---|
| EAD 2002 | The published schema, or the DTD where the file has no namespace, as AtoM writes it |
| EAD3 | The published schema, version 1.1.1 |
| EAC-CPF | The published schema, 2010 as revised in 2018 |
| EAC-F | The published schema, version 1.0.0 |
| RiC-O | The rules of the OpenRiC specification and the terms of RiC-O 1.1, as at openric.org/validate |
| Dublin Core | oai_dc against the OAI schema; other XML against the DCMI schema for qualified Dublin Core; a CSV for headings that are Dublin Core terms |
| CSV and spreadsheets | Its headings and rows: headings missing or given twice, rows with too many or too few cells, rows without a title or name, a `legacyId` used twice, and a `parentId` that is not in the file |

A problem does not stop the import. Many files that break a rule still read well, and the dry run says what becomes of each entry. The list is useful when a field did not arrive as you expected, and for the people or the system the file came from. A valid file is a well-formed one: the check cannot say whether the description is right.

RiC-O is checked in your own browser, so the result appears a moment after the page. Nothing is sent to another site.

## Dublin Core

Dublin Core says less than ISAD(G), and in other words, so it is read through the OpenRiC crosswalk from Dublin Core to RiC-O, the copy published with specification 0.64.0. The crosswalk says for each Dublin Core term how near it comes to a RiC-O property: a close match, or a broader, narrower or only related one.

- A close match RelaRiC holds is read as it stands: `title` as the title, `creator` as a creator, `subject` as a subject, `description` as the general note, `date` and `created` as dates, `identifier` as the identifier, `extent` as the extent, `provenance` as the archival history, `accessRights` as the conditions governing access.
- A broader, narrower or related match is read only where RelaRiC holds its target, and the report says which statement was used and that the meaning differs: `coverage` becomes a subject, `spatial` a place, `rights` the conditions governing reproduction. Check those values after the import.
- A term RelaRiC has no place for, such as `publisher`, `type` or `format`, is kept with its term in the general note (for example *dcterms:publisher: Riverside Archives*), and the report says so. Nothing in the file is lost without the report saying where it went.

The report lists, for every Dublin Core term in the file, the crosswalk statement it was read by. In a CSV, the headings may be written `title`, `dc:title`, `dc.title` or `dcterms:title`, with several values in one cell divided by `|`; other columns are not read, and the report names them.

Dublin Core does not say what kind of agent a creator is, so choose the **agent type** when you import, or creators who are not yet authority records are left out (the report lists them). A record with an `identifier` keeps it as its reference code, and importing it again from the same source updates it; a record without one is matched only when it is read again unchanged.

An oai_dc file RelaRiC wrote itself, from its OAI-PMH feed, reads back in the same way. Dublin Core carries no hierarchy, so every record comes in at the top level unless `isPartOf` gives the address of a unit already here.

## Matching what is there

An import does not make a second copy of what already exists. Units are matched by their identifier under the same parent; authority records and repositories by their authorised name. A match is updated rather than duplicated.

An entry a file names by an IRI (a web address, as RiC-O, EAC-CPF and EAD from RelaRiC and many other systems give) is found again by that IRI in any later import, whatever the later file is called. So you can bring the authority records in from EAC-CPF first and the records from RiC-O afterwards, or a fonds and its series in separate files: the records find their creators and the series finds its fonds. The same file uploaded again under another name updates what it made, rather than making it twice. RelaRiC gives what it imports addresses of its own, and keeps the file's IRI only to find the entry again.

## Undoing an import

**Undo** deletes what an import made, children before their parents, each as any entity is deleted, so its IRI is kept and answers as deprecated. An entry anyone has changed since, or that holds something the import did not make, is kept and named in the report, so undoing never loses later work. What the import only updated is not put back; the audit log keeps what it was. Agents, places and terms the import made for access points stay.

## Rows in a grid

**Enter rows in a grid** is for a handful of units typed in by hand: a spreadsheet-like page with a row a unit, checked and imported the same way.

## The package it came in

**Bag** downloads the import as a BagIt 1.0 bag: the file as it was uploaded, the master files the import kept, and a list of every entry in the file with what became of it and its persistent IRI, all with their SHA-256 checksums. It is the form an OAIS submission package is usually exchanged in.
