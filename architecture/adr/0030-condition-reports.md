# ADR 0030: condition reports

- Status: accepted
- Date: 2026-12-14
- Deciders: Dr Johan Pieterse
- Source: openric/workspace#20; after Heratio's `ahg-condition`

## Context

An archive needs to know what state its holdings are in, what harmed them, and what to look at next. Until now the Workspace kept only a free text on physical characteristics, which says how a thing is today and forgets what it was. Heratio has dated condition reports. RiC-O 1.1 has no class for a condition, a grade or a kind of damage.

## Decision

**A condition report is one examination: an activity that affects the unit, or one of its instantiations.** In RiC-O terms it is a `rico:Activity` with a date, performed by whoever examined it, and `rico:affectsOrAffected` the thing examined. Each report has a persistent IRI, `{base}/condition-report/{UUID}`. The carrier is named when one carrier was examined, since a volume and its microfilm do not age alike.

**The grade, priority, damage and advice stay fields of the Workspace**, shown as "not in RiC-O". They are not forced into a RiC-O property that means something else, and no extension term is minted for them until there is a second system to exchange them with.

**Reports are for staff and are not exported.** A report says where a record is weak and what is worth stealing or handling with care. Every page asks for the right to change the description. The public pages, the API, the RiC-O, EAD and other exports and the triplestore do not carry reports. An institution that wants to tell readers something about condition writes it in the description, under physical characteristics.

**A later examination is another report, never a change to the last.** A mistake in a report can be corrected, and the audit log keeps what it said. A report made by mistake is marked deleted, so its IRI is not given to anything else. When duplicate units are merged their reports go to the unit kept.

**What is due follows the last report on each unit and each carrier.** An earlier report's date for the next check stops counting once there is a later one.

## Not carried from Heratio

- The Spectrum condition check, its templates and workflow states: museum procedures, out of scope.
- Drawing on photographs, and comparing two side by side. A caption says what is shown and where.
- The check schedule by frequency: the date for the next check is set with each report.
- Choosing to show reports to the public. It can follow if an institution asks.

## Consequences

Five vocabularies are added (`condition-context`, `condition-priority`, `damage-type`, `damage-severity`, `condition-photo-type`); the grades are those of `condition-grade`, which existed. Damage types cover what archives hold, with brittleness, vinegar syndrome, bindings and carriers that no longer read added to Heratio's list.
