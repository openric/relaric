<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="website/img/relaric-logo-horizontal-dark-background.svg">
    <img src="website/img/relaric-logo-horizontal.svg" alt="RelaRiC" width="420">
  </picture>
</p>

# RelaRiC

Formerly OpenRiC Workspace: renamed in version 1.4.0, December 2026. The website is [www.relaric.com](https://www.relaric.com/). Identifiers the demonstration published under workspace.openric.org keep working there.

An archival management application built on the International Council on Archives' Records in Contexts (RiC-CM 1.0.1, RiC-O 1.1), for an archive starting a digital environment of its own. Laravel 13 on PHP 8.3, with PostgreSQL 16 ([ADR 0002](architecture/adr/0002-laravel-and-postgresql.md)).

**Status: version 1.10.10, released 26 December 2026.** What is done and still outstanding on the road to 2.0.0 (end of March 2027) is in the [roadmap's progress table](docs/roadmap-2.md#progress), each item linked to its issue; all are labelled [roadmap-2](https://github.com/openric/relaric/labels/roadmap-2). What was checked before version 1.0.0 is in the [V1.0 plan](docs/plans/2026-12-15-v1.0.md). Two outside assessments in November 2026 found it ready for demonstrations and pilot preparation. Each release is tagged, tested and deployed to the demonstration at **[demo.relaric.com](https://demo.relaric.com/discover)**, which holds a seeded test dataset, is put back every second Sunday and takes no real records. An archive that uses it for its own records installs its own copy (`bin/install`) and keeps tested backups of it, apart from the server.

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
