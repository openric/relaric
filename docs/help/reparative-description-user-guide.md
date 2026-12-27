---
title: Reparative description review
category: Describing
order: 60
staff: true
routes: reparative.*
---

# Reparative description review

Older descriptions often use words the institution would not choose today: outdated names for peoples, colonial framing, ableist or gendered language. Reparative description review finds those words, puts them in front of a reviewer, and records what was decided. Nothing is changed by itself and nothing is deleted.

## Guideline packs

A scan looks for the terms in the institution's guideline packs, under **Wording to review**, **Guideline packs** (`/reparative/guidelines`). Adding or switching off a pack needs the right to manage the institution.

Each term in a pack says why it is listed, gives alternatives and a source, and has a severity (high, medium or low). Packs use the MicroPasts guideline format, as JSON or as a CSV table, which Heratio's packs share. A pack exported from RelaRiC, Heratio or the MicroPasts Cultural Sensitivity Auditor imports into the others unchanged.

- **Add the starter pack** loads the MicroPasts starter pack: 31 English terms with explanations and sources, under the MIT licence.
- **Add a pack** takes a `.json` or `.csv` file. A pack with a broken rule (no term, or a regular expression that does not work) is refused whole, with the rule named.
- **Stop using** takes a pack out of later scans. The decisions already made with it stay.

A pack is a starting point, not a judgement. Write the institution's own packs with the communities the records describe.

## Scanning

On a unit of description, **Scan the wording** reads its titles and every description field. **Scan it and everything inside it** does the same for up to 2000 units below it. On an authority record, the button reads its names and description. For a larger scan, an operator runs:

```
php artisan relaric:reparative-scan curator@example.org --record=<unit id> --agents
```

Without `--record` the whole institution is scanned; `--agents` adds the authority records.

A term is **not** listed when it is inside quotation marks, after "formerly known as", "originally titled:", "the outdated term" and the like, followed by [sic], or in a context the rule itself names. A quoted historical title is evidence and stays as it was. Scanning again replaces the terms still waiting; a term kept as is with a reason is not listed again.

## Reviewing

**Wording to review** (`/reparative`) lists what was found, highest severity first, with counts by severity and category. It needs the right to review proposals. Open a term to see it in context, why it is listed, the alternatives and the source. Then choose:

- **Revise the wording**: edit the field and give a reason. The change is an ordinary edit, so the field goes back to draft for review and publication like any other, and the record's version history keeps the earlier wording. The decision records the versions before and after.
- **Keep as is**: only with a reason, such as a community's own wish to keep a term in that context.
- **Put off**: leave it for later; the next scan lists it again.

For a unit of description you can add a **content note for the public**, which is added to its Note (ISAD(G) 3.6.1) and shown once the description is published.

Every decision records who made it, when, the reason, and the rule used: the pack's name, its version and the rule's id.

## A model's suggestion

When the institution has switched AI on, **Ask a model for a suggestion** asks a model, through the AI gateway, for revised wording. The suggestion is shown on the term and is never applied by itself: check every fact before you use any of it. With AI off (the default) the button is not shown and no model is called. The service is listed in the AI register as "Suggesting revised wording", where it can be halted.

## In exports

The RiC-O (JSON-LD) export of a revised record carries each revision as a `rico:Activity` and `prov:Activity` that generated the later version, with `prov:wasRevisionOf` pointing to the earlier version and `prov:hadPlan` naming the pack, version and rule. The reviewer's name and the reason stay inside RelaRiC.
