<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="website/img/relaric-logo-horizontal-dark-background.svg">
    <img src="website/img/relaric-logo-horizontal.svg" alt="RelaRiC" width="420">
  </picture>
</p>

# RelaRiC

Formerly OpenRiC Workspace: renamed in version 1.4.0, December 2026. The website is [www.relaric.com](https://www.relaric.com/). Identifiers the demonstration published under workspace.openric.org keep working there.

An archival management application built on the International Council on Archives' Records in Contexts (RiC-CM 1.0.1, RiC-O 1.1), for an archive starting a digital environment of its own. Laravel 13 on PHP 8.3, with PostgreSQL 16 ([ADR 0002](architecture/adr/0002-laravel-and-postgresql.md)).

**Status: version 1.10.5, released 23 December 2026.** What is done and still outstanding on the road to 2.0.0 (end of March 2027) is in the [roadmap's progress table](docs/roadmap-2.md#progress), each item linked to its issue; all are labelled [roadmap-2](https://github.com/openric/relaric/labels/roadmap-2). What was checked before version 1.0.0 is in the [V1.0 plan](docs/plans/2026-12-15-v1.0.md). Two outside assessments in November 2026 found it ready for demonstrations and pilot preparation. Each release is tagged, tested and deployed to the demonstration at **[demo.relaric.com](https://demo.relaric.com/discover)**, which holds a seeded test dataset, is put back every second Sunday and takes no real records. An archive that uses it for its own records installs its own copy (`bin/install`) and keeps tested backups of it, apart from the server.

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
