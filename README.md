<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="website/img/relaric-logo-horizontal-dark-background.svg">
    <img src="website/img/relaric-logo-horizontal.svg" alt="RelaRiC" width="420">
  </picture>
</p>

# RelaRiC

Formerly OpenRiC Workspace: renamed in version 1.4.0, December 2026. The website is [www.relaric.com](https://www.relaric.com/). Identifiers the demonstration published under workspace.openric.org keep working there.

An archival management application built on the International Council on Archives' Records in Contexts (RiC-CM 1.0.1, RiC-O 1.1), for an archive starting a digital environment of its own. Laravel 13 on PHP 8.3, with PostgreSQL 16 ([ADR 0002](architecture/adr/0002-laravel-and-postgresql.md)).

**Status: version 1.14.0, released 31 December 2026.** What is done and still outstanding on the road to 2.0.0 (end of March 2027) is in the [roadmap's progress table](docs/roadmap-2.md#progress), each item linked to its issue; all are labelled [roadmap-2](https://github.com/openric/relaric/labels/roadmap-2). What was checked before version 1.0.0 is in the [V1.0 plan](docs/plans/2026-12-15-v1.0.md). Two outside assessments in November 2026 found it ready for demonstrations and pilot preparation. Each release is tagged, tested and deployed to the demonstration at **[demo.relaric.com](https://demo.relaric.com/discover)**, which holds a seeded test dataset, is put back every second Sunday and takes no real records. An archive that uses it for its own records installs its own copy (`bin/install`) and keeps tested backups of it, apart from the server.

## Roadmap to 2.0.0

RelaRiC 2.0.0 is planned for the end of March 2027. New work is built on the `relaric-2` branch; `main` takes fixes only. Each item links to its issue on GitHub, which holds its requirements, and the badge shows whether it is open or closed now. The full plan, with its reasons and risks, is in [docs/roadmap-2.md](docs/roadmap-2.md).

| Item | Issue on GitHub (open or closed) | Status | Where |
| --- | --- | --- | --- |
| Drag and drop in the arrangement tree, with a keyboard Move on every unit (roadmap 25b) | [#30 ![issue 30: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/30)](https://github.com/openric/relaric/issues/30) | Done | `relaric-2` |
| Bulk editing in a grid: cells edited by keyboard; find and replace, set, rename, sort; preview and undo (roadmap 25c) | [#31 ![issue 31: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/31)](https://github.com/openric/relaric/issues/31) | Done | `relaric-2` |
| Show what is recorded but never shown: where a requested record stands; who classified it, marked it endangered, gave its disposal class or withdrew it (after-the-freeze item 10, as named here) | [#32 ![issue 32: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/32)](https://github.com/openric/relaric/issues/32) | Done | `relaric-2` |
| Deprecated notice for `shop` | [#33 ![issue 33: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/33)](https://github.com/openric/relaric/issues/33) | Done | Released in 1.10.5 |
| Contextual lens exports with the lens terms of specification v0.64.0 (28h) | [#34 ![issue 34: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/34)](https://github.com/openric/relaric/issues/34) | Done | `relaric-2` |
| Next step of contextual discovery (28i) | [#35 ![issue 35: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/35)](https://github.com/openric/relaric/issues/35) | Done | `relaric-2` |
| Graph ideas for the explorer (after-the-freeze item 19) | [#36 ![issue 36: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/36)](https://github.com/openric/relaric/issues/36) | Done | `relaric-2` |
| Standard Dublin Core import through the dcterms crosswalk | [#29 ![issue 29: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/29)](https://github.com/openric/relaric/issues/29) | Done | `relaric-2` |
| Mimsy XG import, on top of the Dublin Core import | [#28 ![issue 28: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/28)](https://github.com/openric/relaric/issues/28) | Waiting for a real Mimsy XG export | |
| Passkeys and security keys (WebAuthn) as a second factor | [#41 ![issue 41: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/41)](https://github.com/openric/relaric/issues/41) | Done | `relaric-2` |
| A review path for the five languages translated by machine in 1.8.0 | [#37 ![issue 37: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/37)](https://github.com/openric/relaric/issues/37) | Done | `relaric-2` |
| The assistant over large collections (after-the-freeze item 9) | [#38 ![issue 38: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/38)](https://github.com/openric/relaric/issues/38) | Done | `relaric-2` |
| Removal of `shop` | [#39 ![issue 39: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/39)](https://github.com/openric/relaric/issues/39) | Done | `relaric-2` |
| Functions as one entity: the file plan class, the ISDF function and the RiC activity type; a function's page lists its file plan places, records, retention and agents (Heratio parity, heratio#1845) | [#54 ![issue 54: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/54)](https://github.com/openric/relaric/issues/54) | Done | 26 December 2026 |
| Accession provenance proposed into the description: ISAD(G) 3.2.3 and 3.2.4 from the accession, confirmed by the archivist (heratio#1846) | [#55 ![issue 55: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/55)](https://github.com/openric/relaric/issues/55) | Done | 26 December 2026 |
| Places: name types of their own, a GeoNames or Wikidata match chosen by the archivist, the name in use at the time of a record (heratio#1847) | [#56 ![issue 56: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/56)](https://github.com/openric/relaric/issues/56) | Done | 26 December 2026 |
| Mandates linked rather than written: an agent's mandate text made a link to a mandate, and starter lists of legislation in the jurisdiction packs (heratio#1848) | [#57 ![issue 57: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/57)](https://github.com/openric/relaric/issues/57) | Done | 26 December 2026 |
| Declined offers and appraisal-out decisions kept as records, with outcome, reason and decision-maker, and a report of offers by outcome (heratio#1849) | [#58 ![issue 58: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/58)](https://github.com/openric/relaric/issues/58) | Done | 26 December 2026 |
| Record AI history panel, a portable evidence bundle and a stand-alone verifier, built on the signed audit log; receipt and bundle formats kept identical with Heratio, so one verifier works for both (heratio#1850) | [#59 ![issue 59: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/59)](https://github.com/openric/relaric/issues/59) | Outstanding |  |
| Decision records: capture, classify and keep automated decisions made by other systems, with a review bundle (heratio#1851) | [#60 ![issue 60: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/60)](https://github.com/openric/relaric/issues/60) | Waiting | Whether this ships as a Heratio module, a RelaRiC module or a stand-alone product is still Dr Pieterse's open decision; nothing is built until he decides. |
| Cross-language search and reviewed translations (heratio#1852) | [#61 ![issue 61: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/61)](https://github.com/openric/relaric/issues/61) | Stretch | Needs the AI gateway (phase 17); later than 2.0.0 if it is not finished by 1 March. |
| Listen to descriptions and transcriptions: text-to-speech (heratio#1853) | [#62 ![issue 62: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/62)](https://github.com/openric/relaric/issues/62) | Stretch | Needs a speech service behind the AI gateway; later than 2.0.0 if it is not finished by 1 March. |
| Community and Indigenous vocabularies, ICIP-aware, building on community consent from 1.3.0 (heratio#1854) | [#63 ![issue 63: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/63)](https://github.com/openric/relaric/issues/63) | Outstanding |  |
| Transfer offer and selection: a transferring body's manifest offered first, the archive selects item by item with reasons, only selected items are transferred, receipt checked against the selection; same offer and decision exchange format as Heratio (heratio#1855) | [#64 ![issue 64: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/64)](https://github.com/openric/relaric/issues/64) | Outstanding |  |
| 3D presentation: a floating presentation mode, scroll-in, and View in your room (AR) on a desktop through a QR code; only what RelaRiC's 3D support (Preview) does not already do (heratio#1856) | [#66 ![issue 66: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/66)](https://github.com/openric/relaric/issues/66) | Outstanding |  |
| Depth pop-out for photographs: depth maps made by AI through the gateway, and a 2.5D parallax view; it suits archival photographs (heratio#1857) | [#67 ![issue 67: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/67)](https://github.com/openric/relaric/issues/67) | Outstanding |  |
| Kiosk window mode: a head-tracked view, worked out on the device only, so an object seems to come out of the screen (heratio#1858). Stretch: after the rest, as RelaRiC is archival only | [#68 ![issue 68: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/68)](https://github.com/openric/relaric/issues/68) | Stretch |  |
| Hologram export: Pepper's ghost, pyramid and LED fan turntable videos, and export for light-field displays (heratio#1859). Stretch: after the rest, as RelaRiC is archival only | [#69 ![issue 69: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/69)](https://github.com/openric/relaric/issues/69) | Stretch |  |
| Immersive headset mode (WebXR) for 3D models and Gaussian splats at true scale (heratio#1860) | [#70 ![issue 70: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/70)](https://github.com/openric/relaric/issues/70) | Outstanding |  |
| Reparative description review: guideline packs (MicroPasts JSON/CSV, same format as Heratio's), a deterministic harmful-language scan into the review queue, original kept, decisions recorded with reviewer, reason and rule, a public content note, RiC-O and PROV-O export of each revision; AI suggestion through the gateway only, off by default (heratio#1862) | [#72 ![issue 72: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/72)](https://github.com/openric/relaric/issues/72) | Done | 27 December 2026 |
| Interface in the Portuguese of Brazil (pt-BR), beside the Portuguese of Portugal; added at Dr Johan Pieterse's request; also released on main as 1.10.15 | [#73 ![issue 73: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/73)](https://github.com/openric/relaric/issues/73) | Done | 27 December 2026 |
| Proof for 2.0.0 and its release | [#40 ![issue 40: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/40)](https://github.com/openric/relaric/issues/40) | Outstanding | |

After 2.0.0, the digital asset management, museum, gallery and library parts follow one per minor release, two months apart: DAM in 2.1.0 (May 2027), museum in 2.2.0 (July), gallery in 2.3.0 (September) and library in 2.4.0 (November), each copied from Heratio onto RiC with its own plan and approval. See the [milestones](https://github.com/openric/relaric/milestones) and the issues labelled [future](https://github.com/openric/relaric/labels/future).

## What it does

An archivist describes and arranges holdings, links records to the people, families, organisations, activities, places and rules around them, each link a dated statement of its own with its evidence, attaches files, and publishes what may be published. Around that: accessions, donors and agreements; rights statements, embargoes, retention and disposal; security classification and community protocols; preservation in an OCFL storage root with PREMIS events, format identification, normalisation and scheduled fixity; full-text search with close matches and regular expressions; a public catalogue with a IIIF viewer; reports; research services; and an audit log in which every change is chained and signed. RiC-CM and RiC-O are its model ([logical model](architecture/logical-model.md)); ISAD(G), ISAAR(CPF), ISDIAH, ISDF, EAD and EAC-CPF are views of it and formats in and out, with OAI-PMH, ResourceSync, a documented API and an optional SPARQL endpoint. Its [OpenRiC profiles](conformance/) are tested in every release, and its pages for WCAG 2.2 AA.

What is supported and what is experimental, off until named, is in [MODULES.md](MODULES.md).

## Install

- On a server of its own: clone, then `sudo bin/install` ([INSTALL.md](INSTALL.md)).
- In Docker, with PostgreSQL beside it: [docker/README.md](docker/README.md).
- Back up with `bin/backup`, restore and verify with `bin/restore` ([deploy/runbooks/restoring.md](deploy/runbooks/restoring.md)).

## In this repository

- [ROADMAP.md](ROADMAP.md): every release, what each phase brought, and what is left;
- [SPECIFICATION.md](SPECIFICATION.md): the functional requirements, WS-001 onwards;
- [architecture/adr/](architecture/adr/): the architecture decisions;
- [governance/HERATIO-PARITY.md](governance/HERATIO-PARITY.md): area by area, what RelaRiC does of Heratio's functions, and what is parked;
- [governance/CODE_PROVENANCE.md](governance/CODE_PROVENANCE.md): the ledger of code taken from elsewhere;
- [docs/capacity/](docs/capacity/): the capacity test at 100,000 units of description;
- [deploy/](deploy/): releasing, deploying (a deploy refuses a release whose CI jobs did not all pass, or whose tag is not signed), and the runbooks.

## How it relates to the rest of OpenRiC

- **The OpenRiC specification** ([openric/spec](https://github.com/openric/spec), [openric.org](https://openric.org)) is independent of this application. RelaRiC implements its published, versioned profiles and takes any gap to openric/spec first; its needs do not redefine the standard. Implementation began before the Standard Acceptance Gate, by decision ([ADR 0003](architecture/adr/0003-implementation-before-the-s-gate.md)). Every decision is also published at [openric.org/application/decisions](https://openric.org/application/decisions/).
- **Heratio** ([heratio.theahg.co.za](https://heratio.theahg.co.za)) is a separate GLAM platform with RiC built in. Much of RelaRiC's code is Heratio's, copied and rewritten onto RiC, each file recorded in the provenance ledger; RelaRiC has its own schema and never depends on Heratio at run time. Both have the same copyright holder and licence, so the reuse changes neither. A migration from Heratio is parked until an export with a full sample exists.

How we use AI: see [AI-STATEMENT.md](AI-STATEMENT.md).

## Licence

AGPL-3.0-or-later; see [LICENSE](LICENSE). Third-party code that comes with Heratio's is checked file by file before it is brought in.

## Wishes

Something RelaRiC does not do yet? Ask with the [Wish form](https://github.com/openric/relaric/issues/new?template=wish.yml). Every wish goes on the [wish list](https://github.com/openric/relaric/issues?q=is%3Aopen+label%3Awishlist), where others can add their support, and is sorted against the [roadmap](docs/roadmap-2.md). A fault is a plain issue; a security problem goes by [SECURITY.md](SECURITY.md).

## Contact

Dr Johan Pieterse, The Archive and Heritage Digital Commons Group (Pty) Ltd - johan@theahg.co.za
