---
title: Archivematica
category: Preservation
order: 70
staff: true
routes: archivematica.*
adapted_from: archivematica-integration.md
---

# Archivematica

Archivematica is a widely used open-source digital preservation system. An institution that runs one can use it beside RelaRiC: RelaRiC describes, Archivematica preserves, and each knows what the other did.

The screen is under **Admin**, **Archivematica** (`/archivematica`), set up by an operator.

## Setting it up

Give the addresses and API keys of the Archivematica Dashboard and Storage Service, and the transfer source location: a folder that both Archivematica and RelaRiC's server can reach. **Ping** checks that both answer.

## Sending a unit

From a unit, send it as a **transfer**. RelaRiC puts its files and metadata in the transfer source, starts the transfer through the Dashboard's API, and follows it through Archivematica's processing until its AIP is stored. The job, its steps and their outcomes are listed, and the AIP's identifier is kept with the unit.

## Taking DIPs in

DIPs that Archivematica made can be fetched from the Storage Service and taken in, their files becoming the unit's instantiations. Archivematica can also upload a DIP into RelaRiC by SWORD, as it does into AtoM; see [Information packages](/help/article/dp-oais-packages).

A DIP is refused, and nothing of it kept, if it holds a symbolic or hard link, names a file outside itself, or would unpack to more files or bytes than the server allows. Archivematica makes none of these; a package that has one has been altered.

## ISAD(G) fields from the AIP

A DIP brings only Dublin Core. When an archivist fills in `isad.` columns in Archivematica's `metadata.csv` (for example `isad.scopeAndContent`, `isad.archivalHistory`, `isad.subjectAccessPoints`), Archivematica keeps them in the AIP's METS, and RelaRiC fills them in on the unit the DIP is kept with. The column names are those of AtoM's ISAD(G) CSV template, so a `metadata.csv` prepared for AtoM serves RelaRiC too. This follows the community metaIsadSyncPlugin for AtoM by Tatiana Canelhas.

- **What is read.** The `isad.` columns of the row for the `objects/` folder, or of the one file that has any. After a metadata-only reingest in Archivematica, the newest version is read, and a column that the version before it had and the new one lacks counts as emptied in Archivematica.
- **The rules,** under **ISAD(G) fields from the AIP** in the settings: when a value differs (keep RelaRiC's value, the default, or update from Archivematica); when a field is empty in RelaRiC (fill, the default, or do not fill); when a value was emptied in Archivematica (keep RelaRiC's value, the default, or clear in RelaRiC). A column not in `metadata.csv` is never touched. A level of description named there always replaces the unit's, as in the plugin.
- **Nothing is made.** A subject, genre, place or name (including the event actors) that RelaRiC has exactly one of is linked to the unit. One it does not have, or has more than one of, is listed under **Terms from Archivematica to review**: add the term, place or authority record and sync again, or **Set aside**.
- **Not synced:** identifiers, the repository, dates and event types, the publication status, the files and the physical storage columns. Dates come from the unit's own description.
- **What happened** is shown with each package under **Packages from Archivematica**: how many fields were filled, updated, cleared or kept, how many terms were linked and how many wait for review.

To sync again, for instance after a metadata-only reingest, an operator runs `php artisan relaric:archivematica:isad-sync <DIP or AIP UUID>` (or `--all`). It reads the AIP's current METS from the Storage Service on its own, without downloading the AIP, within the **Wait for an answer** time in the settings. `--mets=<file>` reads a METS file instead, and `--on-different=update|keep`, `--on-empty=fill|skip` and `--on-emptied=clear|keep` change the rules for that run only. The sync can be switched off in the settings.

## Processing configuration

Archivematica's own processing configuration decides what it does with a transfer. RelaRiC does not ship one; an operator can supply the institution's.

## Testing the connection

`php artisan relaric:archivematica:ping` asks the Dashboard and the Storage Service whether they answer, and prints one line for each. An operator runs it on the server after changing an address or a key.
