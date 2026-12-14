# ADR 0029: time and place in a contextual lens

- Status: accepted
- Date: 2026-12-14
- Deciders: Dr Johan Pieterse
- Roadmap: phase 28, 28g. Framework: OpenRiC CDKR Document 02, section 3.1, https://openric.org/cdkr/

## Context

"Minutes from 1914 to 1918, near Riverside" sounds like one question. It hides at least four. Which date: when the minutes were written, or when the council existed? Wholly in those years, or partly? What of minutes with no date? And is Riverside where they were written, or what they are about? The framework requires a lens to answer each of these and not to guess.

## Decision

**A lens may carry a condition on time, on place, or on both.** Such a definition is version 2 and has a JSON Schema of its own. A lens without either stays version 1. Software that reads only version 1 refuses a version 2 lens, so a condition is never dropped in silence.

**Time** names the date role, the period, the mode and what to do with the unknown. The roles are creation, accumulation, existence, and the years a relation held. The mode is overlap or containment. The period has a start, an end or both, each a year, a month or a day.

**A condition asks only what has such a date.** A lens for records created in 1914 does not drop the people who created them. An arrangement carries no date of its own, so the years a relation held never cut a unit from its fonds.

**The answer is yes, no, or not known.** The comparison uses the first and last day a recorded date can mean. Where an end is missing, the date still counts when what is known settles it, and is "not known" otherwise. A person with a birth date alone is not taken to be alive for ever, nor to have died.

**Place** names places of the catalogue, whether those inside them count, and the relations that must lead there. There is no circle on a map and no distance: the catalogue records how something is related to a place, and that is what can be defended. The relation and the place that met the condition join the result as context, so it shows its reason, and the check on what each reader may read covers them too.

**The unknown is kept or left out, as the maker chooses, and counted on the result either way.** The count is in the manifest. It covers only what that reader may read.

**A condition selects and does not block the way.** What fails it may still be kept as context when a selected entity lies beyond it, as with the types of entity a lens selects. The exception is the years a relation held: a relation outside them is not followed.

**Timeline and map** are two more ways to show a result. Neither selects anything. The timeline has every date as it was recorded, marks those that are not certain, and lists the entities with none. The map has only coordinates recorded for a place itself, and lists places without coordinates and entities related to no place. Both are tables first; the bars and the map repeat them.

## Not decided here

Combining conditions with "or" and "not" needs an expression tree (the same section of the framework) and is not built. Other calendars are kept as written and compared on their normalised value. Shapes and distances are not used. Map tiles come from OpenStreetMap, as on the institution's own pages.

## Evidence

`tests/Feature/LensTimeAndPlaceTest.php`, with A15 of Document 02 section 11.
