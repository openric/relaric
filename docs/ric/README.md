# RelaRiC and RiC: the crosswalk

[`crosswalk.csv`](crosswalk.csv) is one machine-readable table of how RelaRiC carries Records in Contexts. Each row pairs a part of RiC-CM 1.0.1 with the RiC-O 1.1 term that implements it and the place in RelaRiC that keeps it. RiC-CM parts with nothing in RelaRiC are listed too, with the RelaRiC columns empty.

| Column | Holds |
|---|---|
| `ric_cm_code` | The RiC-CM code, such as RiC-E03, RiC-A22 or RiC-R027; empty for a term with no RiC-CM counterpart, such as an `openricx:` extension |
| `ric_cm_component` | entity, attribute or relation |
| `ric_cm_name` | Its RiC-CM name |
| `ric_o_term` | The RiC-O 1.1 term (or `openricx:` term) |
| `in_ric_o_1_1` | yes, or extension for an `openricx:` term |
| `relaric_vocabulary` | Where RelaRiC keeps it: `entity kind`, `description-element` (a field), `relation-type`, `date-property` or another vocabulary |
| `relaric_term` | The term's notation in that vocabulary |
| `relaric_label` | Its English label |

: Columns of crosswalk.csv

An inverse relation (RiC-R027i) is listed under its relation (RiC-R027). A RelaRiC term can appear on several rows, one for each RiC-O term its scope note names: a relation type is a class, its shortcut property and the inverse.

## How it is made

`bin/ric-crosswalk` writes it from what is in the repository:

- RiC-CM's entities and relations, from the OpenRiC specification (`resources/ric/ric-cm-1.0.1.json`; RiC-CM 1.0.1, ICA Expert Group on Archival Description, CC BY 4.0);
- ICA-EGAD's lists of RiC-O 1.1 terms (`resources/ric/RiC-O_1-1_list-of-*.csv`, CC BY 4.0), whose column `rico:RiCCMCorrespondingComponent` names the RiC-CM part of each term; RiC-CM's attributes are named from there;
- RelaRiC's entity kinds (`app/Relations/EntityKinds.php`) and vocabularies (`resources/vocabularies/*.ttl`), whose English scope notes say which RiC-O term each field, relation type or concept is kept or exported as;
- the RiC-O terms the exports write for structure no vocabulary names, such as the hierarchy, instantiations, dates and coordinates (rows with `export` and the file that writes them).

CI runs the script and fails if the table is out of date, so a field or relation type added with its RiC term in its scope note appears here at once. The table is only as good as those notes and RiC-O's correspondences: where RiC-O names no RiC-CM component for a term, the row has no code.

## What it does not find

On 22 December 2026 the script found nothing in RelaRiC for these parts of RiC-CM:

- RiC-E01 Thing
- RiC-E14 Event
- RiC-A10 Content Type
- RiC-A12 Corporate Body Type
- RiC-A18 Event Type
- RiC-A36 Record Set Type
- RiC-A39 State
- RiC-A42 Date Type
- RiC-R034 is instantiation associated with instantiation
- RiC-R035 is functionally equivalent to
- RiC-R081 is or was creation date of
- RiC-R082 is or was creation date of
- RiC-R083 is or was creation date of
- RiC-R085 is within
- RiC-R086 intersects


Some may be carried in a way the script cannot see, such as a RiC-O term built in code rather than written out; the list is a starting point for a check, not a verdict.

## Deliberate choices

- **Authorship (RiC-R079).** RiC-CM 1.0.1 gives "has author" the domain Record or Record Part; RiC-O 1.1 gives `rico:hasAuthor` the domain `rico:Record` only. RelaRiC follows RiC-O, so that what it exports is valid RiC-O: an authorship relation starts from a unit of the Record class. A unit at a Record Part level takes authorship through the record it is part of. If a later RiC-O widens the domain, RelaRiC widens with it.
- **Date to date (RiC-R085 is within, RiC-R086 intersects).** RelaRiC keeps a date as a value of the entity it dates, not as an entity related to other dates, so these two have no carrier.
