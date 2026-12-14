# ADR 0026: contextual lenses

- Status: accepted
- Date: 2026-12-14
- Deciders: Dr Johan Pieterse
- Roadmap: phase 28, 28b to 28e. Framework: OpenRiC CDKR Documents 01, 02 and 04, https://openric.org/cdkr/

## Context

The Workspace draws the relations around one entity, up to 40 of them, and lets a visitor build a SPARQL question over what is published. Neither keeps what was asked. Nobody can say "these are the relations I followed, from here, this far, counting only what a person described", hand that to a colleague, and have both know that a difference in the answer comes from what each may read.

CDKR describes a Contextual Lens for that. On 11 December 2026 Dr Johan Pieterse waived the feature freeze for this phase, asked for public lenses in the first release, and asked for the lens terms to be raised in openric/spec first.

## Decision

**Five application objects, none of them archival.** A lens is a definition; each run of it is an execution; a run that finds something keeps a result; the graph and the table are representations of that result; and provenance is what ties them together (the revision, who ran it, when, within which limits, and the audit chain's position). None is a RiC class, none enters the RiC-O export, and nothing a lens does writes to a description. What a lens selects is not a Record Set.

**What is kept, and what is worked out each time.**

| Kept | Worked out when it is shown |
| --- | --- |
| The definition, in numbered revisions that never change | Names, classes and links of entities |
| Each run: revision, reader, limits, status, the audit chain's position | Whether the reader may still read everything in the result |
| The result's manifest: IRIs selected, IRIs kept as context, the relations between them, completeness, SHA-256 over its RFC 8785 canonical JSON | The graph, the table, the evidence behind each relation |

: What a lens keeps

No name, title or text of an entity is copied into a result, so a result holds nothing that an embargo would have to reach into.

**The grammar** is `resources/schemas/lens-definition.schema.json`, the minimum exchange subset of Document 02 section 3. An unknown field is refused, not ignored. Which relation types, entity types, assertion kinds and review statuses exist is data: `LensDefinition` checks them against the institution's relation types and the vocabularies. A relation is named by its canonical RiC-O property; its inverse is not a second relation but the same one followed from the other end. Terms expected in RiC-O 1.2 are refused as unsupported until it is released.

**One read check.** `LensReader` decides nothing of its own. Units of description are asked of `ReadScope` and `PublicCatalogue` in SQL, every other kind of `ExportView::readable()`: the checks every page uses. It runs before an entity or relation is admitted, so what is withheld is never walked through, counted or mentioned.

- A relation proposed or rejected shows only to who may change one of its ends, as on the entity's own page.
- A relation only a model asserted is left out where the evidence it rests on may not be read.
- A result belongs to who ran it. Each time it is shown, everything it names is checked again; if anything may no longer be read, none of it is shown and the reader is asked to run the lens again. That is a blunt rule, chosen over showing what is left, because a gap in a result one has seen before says what was withdrawn.
- Sharing shares the title and the rules. The starting points a reader may not read are left off the page, and the definition itself, which names them, downloads only for its keeper.

**Limits.** At most 100 starting points, 100 relation types, 1,000 entities, 5,000 relations and 30 seconds, as Document 02 proposes. An institution may lower them (`institutions.lens_limits`), and a visitor gets 300, 1,000 and 10. Past a limit the result is partial and says which limit. A staff run is tried at once, and left to a background worker if it passes 300 entities or five seconds.

**The public** runs a public lens over what is published, as a visitor. A result is shown again until the lens is revised or the catalogue changes (a result up to five minutes old is kept through small changes), and only the last 20 are kept for each lens. Offering a lens to the public asks for the permission to publish descriptions.

## Where this differs from the plan

- **The existing graph keeps its own walk.** The plan had `Graph.php` call the new traversal. Its 40-entity picture depends on the order it meets relations, and the published Graph Traversal contract on that picture, so joining them would change what `/api/ric/v1/graph` answers for a large entity. The two share the drawing, and `GraphProfilesTest` is unchanged.
- **The public reads the database, not the triple store.** The plan allowed the store. Reading the database as the public keeps one read check, works where no Fuseki is installed, and is never minutes behind an embargo.
- **No share links.** A lens is private, for the institution's accounts, or public. A link with a token would be a fourth case that none of the acceptance tests needs.

## Why not Sparnatural's saved questions alone

They answer over what is published and nothing else, carry no assertion policy (a SPARQL pattern cannot say "only where a person described it" without knowing how assertions are kept), and have no result with an identity to show twice or check. They stay, for questions a lens cannot ask.

## Not decided here

Dates and places as conditions (28g), freezing and citing a result (28h, since decided in ADR 0027), exchange between installations (28i). The terms `openricx:Lens`, `openricx:LensExecution` and `openricx:LensResult` are raised in openric/spec; until they are agreed, the pages say a lens has no RiC term.

## Evidence

`tests/Feature/ContextualLensTest.php` covers A01 to A11, A13 and A17 of Document 02 section 11, as far as they concern what is built; A18 is in `tests/browser/`, and A20 is `GraphProfilesTest`, unchanged. A12 and A14 to A16 belong to later sub-phases; A19 is in ADR 0027.
