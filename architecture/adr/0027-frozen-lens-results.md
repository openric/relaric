# ADR 0027: lens results frozen to be cited

- Status: accepted
- Date: 2026-12-14
- Deciders: Dr Johan Pieterse
- Roadmap: phase 28, 28h. Framework: OpenRiC CDKR Documents 01 and 02, https://openric.org/cdkr/

## Context

A lens's result (ADR 0026) belongs to who ran it, and goes with the lens or the account. The public's are kept for the last 20 runs. Neither can be cited. CDKR asks that a result can be frozen, keeps freezing, publishing and withdrawing apart, and says that a frozen result preserves what was selected, not a guarantee of access.

## Decision

**A table of its own, `lens_editions`.** Freezing copies the manifest, its checksum and the revision of the lens it ran, with a title and the name to cite. Keeping the run instead would have meant that no lens and no account could ever be deleted. The copy holds IRIs, as the result does, and no text of a description. The link to the lens and to the account empties when either goes.

**An IRI of its own**, `{base IRI}/lens-result/{UUID}`. It answers with a 303 to the page for an account, or to the public's.

**What was frozen never changes**, which a trigger in the database holds to, as it does for results. Three things about it can: the links that empty, who may see it (wider, never narrower) and its withdrawal, once.

**Today's rights, each time.** The page builds the frozen result as a run of the reader's own and gives it to `LensView`, the same check every result passes. What may not be read now is not shown, and then none of it is (A11). To show a result to the public, the one doing so must be allowed to publish descriptions, and the result must pass the same check as a visitor. A result made from what staff can read is therefore refused, not trimmed: the way to a public one is to freeze the public's own run of a public lens.

**Withdrawal is not deletion.** Others may have cited it, so its address answers with 410, the date and the reason. The title is left out as well, since the title may be what was wrong. Its manifest and citation answer 410 too, and nothing of it may be kept in a shared cache (A19). One that only its maker could see has no readers to leave behind, and can be deleted.

**The citation** comes from `Citations`, the class that cites records. It names the maker as given, the title, marked as a contextual lens result, the institution, the date it was frozen and its IRI. It names nothing the lens found, since a citation travels where the read check does not.

**What can be repeated** is stated as `manifest-only`, on the page and in the pack (A10). The checksum shows that the manifest is the one kept. It does not show what the catalogue held.

**The replication pack** takes the frozen results that a project's analysis results name as their data, by IRI. That needs no new table, and the analysis is where a project already says what it rests on. Each comes as its manifest, in the canonical form its checksum is over, with the rules of the lens and its citation. One that the person building the pack may not read is named as left out.

## Not decided here

The RiC-O and JSON-LD exports of a lens and its result wait for the terms in openric/spec issue 84. DOIs for frozen results: `Citations` and the DataCite service could give them, once somebody asks. An edition that replaces another is cited beside it, with no link between the two yet.

## Evidence

`tests/Feature/LensEditionTest.php`: A09, A10, A11 and A19 of Document 02 section 11, who may freeze, show, withdraw and delete, every citation format, and the pack.
