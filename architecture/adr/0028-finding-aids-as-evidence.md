# ADR 0028: finding aids kept as evidence

- Status: accepted
- Date: 2026-12-14
- Deciders: Dr Johan Pieterse
- Roadmap: phase 28, 28f. Framework: OpenRiC CDKR Document 02, CDKR-T11, https://openric.org/cdkr/

## Context

An EAD import reads a finding aid and lets it go. Its values become the units' descriptions, with nothing that says which inventory said so. A second inventory of the same records replaces what the first one said. For an archive whose old inventories are themselves records, made by somebody at a date, that loses evidence.

## Decision

**A choice on the EAD import**, "Keep the finding aid itself as a record". Without it an import does what it did before.

**The finding aid is a unit of description.** It gets the level item, the title, identifier and publication statement of its EAD header, and the documentary form *Finding aid*, a term of the institution's own vocabulary and not a new class. Its file is an instantiation with its checksum. A relation of a new type, `rico:describesOrDescribed`, leads from it to the unit at the top. Nobody publishes it by importing it: it is a draft, like everything an import makes.

**Which finding aid a file is** follows from the identity in its header (`eadid`, or `recordid` in EAD3), and without one from the checksum. The same file again is the same edition and makes nothing. A different file with the same identity is another edition of the same finding aid, and both files are kept.

**What each edition says is kept beside the description**, in `inventory_readings`: per unit, element and language, with the place in the file. A description value keeps one text for each element and language, as before, so a second voice needs a place of its own.

**Who may change the description.** A value the unit does not have yet is filled in. A value this finding aid gave earlier is corrected by a newer edition of it. Any other value, from another finding aid or written by a person, stays as it is. The unit's page then shows what the finding aid says, and whoever may edit the unit can take it over with one button. Identifier, level and dates follow the same rule. For dates, only the written form is kept beside.

**Relations gain evidence.** A relation read from a kept finding aid names it as evidence. One that exists already is not made twice; the second finding aid becomes further evidence of it.

**Readers.** What a finding aid says shows only to who may read the finding aid itself.

**A lens result as an inventory** is a third way to show the same result, beside the graph and the table. It lists the units the lens selected, by reference code, and says in which record sets each is arranged. It says that it is a selection and no arrangement, and carries the result's identifier and checksum. Printing it registers nothing. An institution that issues one adds it as a record, as it would any other document.

## Not decided here

Readings are not in the RiC-O export; the finding aid, its file, the relation and the evidence are. Other formats than EAD are not kept in this way: an AtoM CSV is an export, not a finding aid somebody issued. An authority record or a place an import matches is not given readings.

## Evidence

`tests/Feature/SourceInventoryTest.php`: A06 and A12 of Document 02 section 11, the reader who may not read the finding aid, undoing, and the printed inventory.
