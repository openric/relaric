---
title: Sources of imported description
category: Import and export
order: 25
staff: true
routes: sources.*
---

# Sources of imported description

Many archives keep part of their description in another system for a while: a legacy catalogue being retired slowly, a records management system that sends its exports, a partner that publishes RDF. RelaRiC keeps each of these apart as a **source**, so you can always tell what came from where, bring in what changed there, and choose whether it may be edited here.

It is a Preview module, `sources`, off until an administrator turns it on (see Modules). What it records is recorded from the moment the release is installed, so turning it on later shows the sources of earlier imports too.

## What a source is

Every import already names its source, in the **Source** field of the import page (left empty, the file name is used). Importing again with the same source name updates the entries it made the first time instead of making them again. The sources page, **Import and export**, **Sources** (`/import-sources`), lists every source your committed imports have used, with:

| Column | What it counts |
|---|---|
| Imports | The committed imports of this source |
| Entries | The descriptions, authority records and other entries its imports made or updated |
| Statements | The names, values, dates, identifiers and relations its imports wrote |
| Changed here | Those statements someone has changed in RelaRiC since |
| Not in its latest import | Entries an earlier import had that the latest did not |
| Read-only here | Whether the source may be edited here |

## Badges on the record page

On a record page, and on the pages of authority records, places, activities and instantiations, each name, value, date, identifier and relation an import wrote has a small badge, **Source:** and the source's name; hover over it for the date it was imported. A statement changed here afterwards says **changed here** beside it. A statement with no badge was made in RelaRiC. Badges are shown to staff only, never in the public catalogue.

## Keeping a source read-only

Open a source and tick **Keep this source read-only here**. From then on, what its imports wrote can be changed only in the other system and imported again; an edit here is refused, with a message that names the source. Anything you add yourself, such as a new value or a relation, stays yours and can be edited as usual. Untick it to allow edits here again.

## Importing a source again, whole

On a source's page, **Import it again, whole** takes a new export of the whole source. It is read with the format and the choices of the source's latest import (repository, unit it goes inside, language and the rest), as a dry run first, exactly like any import: read the report, then import it. Entries the source had before are updated, not made again, and their statements' badges show the source again, even where they had been changed here.

An import never removes a value, so a value taken out in the other system is not removed here. And an entry the new export no longer has is not deleted: it is listed under **Not in its latest import**, for you to decide on. An entry the latest import refused is listed there too.

The idea comes from FieldArchive, a RiC-O data-entry tool; none of its code is used.
