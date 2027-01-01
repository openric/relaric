# RelaRiC: the 1.10 line and the road to 2.0.0

**Status: approved by Dr Johan Pieterse on 23 December 2026, with `3d` kept as Preview; #54 to #64 added with his approval on 26 December 2026; #66 to #70 (3D presentation) added with his approval on 27 December 2026, #68 and #69 as stretch; #72 (reparative description review) added with his approval on 27 December 2026.** The features listed under "In scope" may be built on `relaric-2` without a separate approval for each; anything not listed still needs his yes.

This follows his decision of 23 December 2026: stop at the current version, keep `main` as the stable line, and do all new work on a branch `relaric-2` (called `next` until 23 December 2026) that is released at the end of March 2027 as RelaRiC 2.0.0.

## Order of work

Set by Dr Johan Pieterse on 27 December 2026:

1. #72 reparative description review, #64 transfer offer and selection, #63 community and Indigenous vocabularies, #59 AI history panel and evidence bundle.
2. Then #60 decision records (decided 29 December 2026: built in both products, RelaRiC leads), #66 3D presentation and #70 headset mode, #67 depth pop-out (needs the AI gateway).
3. Stretch, moved past 2.0.0 if not done by 1 March 2027: #61, #62, #68, #69; #28 waits for a real Mimsy XG export.
4. From 1 March 2027: #40, the proof for 2.0.0 and its release.

## Progress

Each item links to its issue on GitHub, which holds its requirements; the badge shows whether the issue is open or closed now. Updated with each piece of work. **Done** items are built and tested on `relaric-2` and reach installations with 2.0.0, unless a release is named. Last updated 26 December 2026.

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
| Record AI history panel, a portable evidence bundle and a stand-alone verifier, built on the signed audit log; receipt and bundle formats kept identical with Heratio, so one verifier works for both (heratio#1850) | [#59 ![issue 59: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/59)](https://github.com/openric/relaric/issues/59) | Done | 29 December 2026 |
| Decision records: capture, classify and keep automated decisions made by other systems, with a review bundle (heratio#1851) | [#60 ![issue 60: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/60)](https://github.com/openric/relaric/issues/60) | Done | Built in both products, RelaRiC leading (Dr Pieterse, 29 December 2026). The `decisions` module: capture API at `/api/ric/v1/decision-records`, outcomes classified against a vocabulary, a signed hash chain, review bundles that verify offline, legal holds, disposal, handover as an accession, RiC-O with PROV-O checked by SHACL. |
| Cross-language search and reviewed translations (heratio#1852) | [#61 ![issue 61: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/61)](https://github.com/openric/relaric/issues/61) | Done | `relaric-2`; Preview module `cross-language`; checked against a faked gateway, the live gateway check waits for GPU hours |
| Listen to descriptions and transcriptions: text-to-speech (heratio#1853) | [#62 ![issue 62: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/62)](https://github.com/openric/relaric/issues/62) | Done | `relaric-2`; Preview module `listen`; checked against a faked gateway; the gateway's `/ai/v1/tts` (Piper) exists, the live check with a real voice waits for GPU hours and a key |
| Community and Indigenous vocabularies, ICIP-aware, building on community consent from 1.3.0 (heratio#1854) | [#63 ![issue 63: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/63)](https://github.com/openric/relaric/issues/63) | Done | 29 December 2026 |
| Transfer offer and selection: a transferring body's manifest offered first, the archive selects item by item with reasons, only selected items are transferred, receipt checked against the selection; same offer and decision exchange format as Heratio (heratio#1855) | [#64 ![issue 64: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/64)](https://github.com/openric/relaric/issues/64) | Done | 29 December 2026 |
| 3D presentation: a floating presentation mode, scroll-in, and View in your room (AR) on a desktop through a QR code; only what RelaRiC's 3D support (Preview) does not already do (heratio#1856) | [#66 ![issue 66: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/66)](https://github.com/openric/relaric/issues/66) | Done | Floating presentation (bob, turn, a floor shadow that softens as it rises, Pause motion), scroll-in, and on a computer a QR code that opens the published model straight into AR on a phone; settings per model and as institution defaults; `?mode=` on the embed; still with reduced motion. Headset mode is #70. |
| Depth pop-out for photographs: depth maps made by AI through the gateway, and a 2.5D parallax view; it suits archival photographs (heratio#1857) | [#67 ![issue 67: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/67)](https://github.com/openric/relaric/issues/67) | Done | `relaric-2`; Preview module `depth`; checked against a faked gateway that answers Heratio's depth contract; the live gateway has no depth route yet (404 on 30 December 2026), so maps stay queued until it does |
| Kiosk window mode: a head-tracked view, worked out on the device only, so an object seems to come out of the screen (heratio#1858). Stretch: after the rest, as RelaRiC is archival only | [#68 ![issue 68: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/68)](https://github.com/openric/relaric/issues/68) | Done | Window mode for a model or splat from its record, and 3D kiosks with calibration, playlist and idle attract loop: with the visitor's permission the browser's camera follows their head (on-device face detection, MediaPipe 0.10.21, no telemetry) and the view uses an off-axis projection; the page may connect to no other site; touch or mouse without a camera. |
| Hologram export: Pepper's ghost, pyramid and LED fan turntable videos, and export for light-field displays (heratio#1859). Stretch: after the rest, as RelaRiC is archival only | [#69 ![issue 69: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/69)](https://github.com/openric/relaric/issues/69) | Done | Hologram export of a 3D model: Pepper's ghost, four-sided pyramid and LED fan videos that loop whole turns on pure black, and a light-field quilt image; Blender on the CPU and FFmpeg on the files queue; refused where the record's rights do not allow copies; every export carries the credit line. Not tried on display hardware. |
| Immersive headset mode (WebXR) for 3D models and Gaussian splats at true scale (heratio#1860) | [#70 ![issue 70: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/70)](https://github.com/openric/relaric/issues/70) | Done | View in headset for 3D models and Gaussian splats (WebXR immersive-vr, and immersive-ar where offered), shown only in browsers that report WebXR; life-size from the extent, grab, turn, resize, walk around, hotspots as labels. Lighter copies of large models wait for glTF-Transform on the server. |
| Reparative description review: guideline packs (MicroPasts JSON/CSV, same format as Heratio's), a deterministic harmful-language scan into the review queue, original kept, decisions recorded with reviewer, reason and rule, a public content note, RiC-O and PROV-O export of each revision; AI suggestion through the gateway only, off by default (heratio#1862) | [#72 ![issue 72: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/72)](https://github.com/openric/relaric/issues/72) | Done | 27 December 2026 |
| Interface in the Portuguese of Brazil (pt-BR), beside the Portuguese of Portugal; added at Dr Johan Pieterse's request; also released on main as 1.10.15 | [#73 ![issue 73: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/73)](https://github.com/openric/relaric/issues/73) | Done | 27 December 2026 |
| SAML 2.0 sign-on beside OpenID Connect, for SAFIRE and other Shibboleth federations; off until an identity provider is added (added 29 December 2026) | [#75 ![issue 75: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/75)](https://github.com/openric/relaric/issues/75) | Done | `relaric-2`, 29 December 2026; hardened 1 January 2027 |
| Transfer from SharePoint or Microsoft 365 into an accession, through the transfer offer and selection of #64, copied from Heratio's ahg-sharepoint; off until the institution's app registration is set up (added 29 December 2026) | [#76 ![issue 76: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/76)](https://github.com/openric/relaric/issues/76) | Done | 29 December 2026 |
| Lenses, intake and offline catalogues moved from Preview to Stable, each after a test on representative data, the accessibility scan and help (added 29 December 2026) | [#78 ![issue 78: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/78)](https://github.com/openric/relaric/issues/78) | Done | `relaric-2`, 29 December 2026 |
| ISAD(G) fields from an Archivematica AIP METS filled in on the unit its DIP was kept with, under the conflict rules of the community metaIsadSyncPlugin; unknown terms kept for review, never made (twin of PSIS's support; approved by Dr Johan Pieterse 30 December 2026) | [#81 ![issue 81: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/81)](https://github.com/openric/relaric/issues/81) | Done | 2.0.0 |
| Duplicate matching: a changed or new rule previewed before it is saved, against the pairs found and the archivists' earlier decisions (an idea from FieldArchive; approved for 2.0.0 by Dr Johan Pieterse on 31 December 2026) | [#84 ![issue 84: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/84)](https://github.com/openric/relaric/issues/84) | Done | 2.0.0 |
| A relation written as a described relation (its own rico:Relation node) or as its direct property, chosen in the editor; turning it into the property warns first of each value it drops (an idea from FieldArchive; approved for 2.0.0 by Dr Johan Pieterse on 31 December 2026) | [#82 ![issue 82: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/82)](https://github.com/openric/relaric/issues/82) | Done | 2.0.0 |
| Ask the graph: a question in words written as a SPARQL query through the AHG AI gateway, run only when the person chooses; corrected queries kept per institution as examples for later questions (an idea from FieldArchive; approved for 2.0.0 by Dr Johan Pieterse on 31 December 2026) | [#85 ![issue 85: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/85)](https://github.com/openric/relaric/issues/85) | Done | `relaric-2`; Preview module `sparql-questions`; checked against a faked gateway and triple store, the live gateway check waits for GPU hours |
| Sources of imported description: each import source kept apart, a badge with the source of each statement, a source kept read-only here, and a source imported again whole from a new export (an idea from FieldArchive; approved for 2.0.0 by Dr Johan Pieterse on 31 December 2026) | [#83 ![issue 83: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/83)](https://github.com/openric/relaric/issues/83) | Done | `relaric-2`; Preview module `sources`; a value removed in the other system is not removed on re-import (imports never remove values) |
| Right-to-left screens and an Arabic interface: dir="rtl" from CLDR, logical properties, code and IRIs kept left to right; Arabic from PSIS, Heratio and the RIC-01-AR course terms (added and approved for main and relaric-2 by Dr Johan Pieterse on 1 January 2027) | [#86 ![issue 86: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/86)](https://github.com/openric/relaric/issues/86) | Done on `main` (4f6b8c8b), merged into `relaric-2`; Arabic filled by machine and the graph, explorer and IIIF checks in RTL to follow | main, for the next release |
| Digital asset management | [#45 ![issue 45: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/45)](https://github.com/openric/relaric/issues/45) | Planned | 2.1.0, May 2027 |
| View switch: RiC view first, a button for the ISAD(G) layout | [#88 ![issue 88: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/88)](https://github.com/openric/relaric/issues/88) | Planned | After 2.1.0 |
| Museum: objects, Spectrum procedures, loans and a CIDOC CRM export | [#43 ![issue 43: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/43)](https://github.com/openric/relaric/issues/43) | Planned | 2.2.0, July 2027 |
| Gallery: artworks, their display, artwork requests and exhibitions | [#44 ![issue 44: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/44)](https://github.com/openric/relaric/issues/44) | Planned | 2.3.0, September 2027 |
| Library: catalogue, BIBFRAME and FRBR, exchange of published material | [#42 ![issue 42: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/42)](https://github.com/openric/relaric/issues/42) | Planned | 2.4.0, November 2027 |
| Proof for 2.0.0 and its release | [#40 ![issue 40: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/40)](https://github.com/openric/relaric/issues/40) | Outstanding | |

## 1. The 1.10 line

The feature line stops at 1.10.3. `main` stays the stable line that the demonstration and any installation run, and takes only defect, security, hardening and conformance fixes, under the existing freeze gate. The first of these is already out: 1.10.4 (23 December 2026, conformance) declares OpenRiC specification v0.64.0, after the specification's probe passed 76 checks with none failed.

### Stable, Preview, Deprecated

Nothing shipped in 1.10 is removed. RelaRiC already has the switch this needs: `app/Support/Modules.php` and `MODULES.md`, made after the external audit of 8 November 2026 (finding F08). A module that is off answers 404 and leaves the menus; turning it off never deletes what was made with it.

**Stable (always on).** The work V1.0 is for, as `MODULES.md` lists it under Supported:

| Area | What it covers |
|---|---|
| Description | Record sets, records and record parts with their tree, versions, dates, identifiers, names and relations; authority records; activities and functions; rules and mandates; places; repositories; instantiations and their files |
| Management | Accessions, donors and agreements; vendors; containers and storage; condition reports; rights; embargoes; records management (file plan, retention and disposal); duplicates; alternative text; the review queue |
| Workflow | Tasks, pools, queues, publish gates and the publication rules of 1.10.0 |
| Import and export | EAD 2002, EAD3, EAC-CPF, EAC-F, CSV, Dublin Core (export), MODS, METS, PREMIS, RiC-O; spreadsheets with column mapping; every import checked against its own standard |
| Reports | Overview, data quality, usage statistics, the report builder |
| Public catalogue | Search, records, authority records, places, activities, the ways in, OAI-PMH and the OpenRiC API, ResourceSync, sitemaps, static and landing pages, the accessibility statement |
| Privacy and jurisdiction | Privacy, security clearance, and the jurisdiction packs an institution chooses |
| Preservation | The object store (OCFL), fixity, PREMIS events, file formats, packages |
| Administration | Accounts, roles, sign-in and two-factor, email, the audit log, operations and monitoring, display, dropdowns, own fields and form templates, labels, settings |

: Stable modules of 1.10

**Preview (off by default, switched on per installation).** The modules `MODULES.md` calls experimental, named in `RELARIC_MODULES`: `research`, `repatriation`, `heritage`, `scholarship`, `federation`, `archivematica`, `sword`, `dois`, `3d`, `webhooks`, `dashboards`, `articles` and `iiif-extras` (lenses, intake and offline catalogues moved to the supported core in 2.0.0, #78). With them, the modules that have their own switch: AI (off until the installation has a gateway key and the institution turns it on), SPARQL and Sparnatural, single sign-on and WhatsApp staff notices. The proposal is to rename "Experimental" to "Preview" in `MODULES.md` and the admin screens, a wording change on `main`.

**Deprecated (to be removed in 2.0, with notice).** Proposed: `shop` (orders, the cart and PayFast). Taking payment is not an archive's work, and `MODULES.md` already says so. It stays available as Preview until 2.0.0; from the first 1.10 release after approval its admin page and `MODULES.md` say it will be removed in 2.0.0. `3d` is not deprecated: it stays as Preview, and every object view (images, documents, audio and video, 3D) stays as it is (Dr Pieterse, 23 December 2026).

The rule "anything an installation already uses stays on" holds: no institution runs RelaRiC yet, only the demonstration (which runs with every module on, on synthetic data). If an institution installs 1.10 before 2.0.0 and uses `shop`, its removal is reconsidered.

### Future (2.0)

What `relaric-2` builds is listed in section 2. Beyond it, and not in 2.0.0:

- **GLAM and DAM, in releases after 2.0.0** (Dr Johan Pieterse, 23 December 2026). The gallery, library, museum and digital asset management parts are to be added in later releases, copied from Heratio as the archives functions were, each on RiC with its own module switch. This takes up the rest of phase 21 (parked on 9 November 2026). Each GLAM or DAM release gets its own plan and approval.
  All four stay in RelaRiC, on these dates (Dr Johan Pieterse, 29 December 2026, [#79](https://github.com/openric/relaric/issues/79)); loans and the Spectrum procedures come with the museum, artwork requests and exhibitions with the gallery, BIBFRAME and FRBR with the library.
  One part per minor release, two months apart, starting with DAM (Dr Johan Pieterse, 24 December 2026). Each has a [milestone](https://github.com/openric/relaric/milestones) with its date:

  | Release | Part | Issue | Planned |
  | --- | --- | --- | --- |
  | 2.1.0 | Digital asset management | [#45 ![issue 45: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/45)](https://github.com/openric/relaric/issues/45) | End of May 2027 |
  | After 2.1.0 | View switch, the reverse of Heratio's: a RiC view first, with a button for the ISAD(G), ISAAR(CPF), ISDIAH or ISDF layout, remembered for each record (Dr Johan Pieterse, 1 January 2027) | [#88 ![issue 88: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/88)](https://github.com/openric/relaric/issues/88) | Not dated yet |
  | 2.2.0 | Museum, with a CIDOC CRM export | [#43 ![issue 43: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/43)](https://github.com/openric/relaric/issues/43) | End of July 2027 |
  | 2.3.0 | Gallery | [#44 ![issue 44: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/44)](https://github.com/openric/relaric/issues/44) | End of September 2027 |
  | 2.4.0 | Library | [#42 ![issue 42: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/42)](https://github.com/openric/relaric/issues/42) | End of November 2027 |

- The Heratio migration check (phase 4, parked on 27 October 2026), a marketplace, and C2PA.

## 2. The road to 2.0.0, January to March 2027

The world plan's advice stands: a week of evidence is worth more than a week of features. Each month therefore pairs features with proof, and March is for proof only.

| Month | Objectives | Done when |
|---|---|---|
| Late December 2026 | Approval of this plan. Then `relaric-2` is created from `main`, its `VERSION` set to 2.0.0-dev, and the tooling of section 4 put in. | `relaric-2` exists, CI passes on it, and the merge-forward check runs |
| January 2027 | Working with the tree and the grid: drag and drop in the arrangement tree (roadmap 25b) and bulk editing in the grid, after Heratio's (25c). Show what is recorded but never shown (after-the-freeze item 10): where a requested record now stands, and who classified it, marked it endangered, gave its disposal class or deprecated it. The Deprecated notice for `shop`. | Each with its tests and help, on `relaric-2`, CI green |
| February 2027 | Import of standard Dublin Core through the OpenRiC dcterms crosswalk (#29), then Mimsy XG on top of it (#28), once a real Mimsy XG export is in hand. Contextual lenses: their exports with the lens terms of specification v0.64.0 (the rest of 28h) and the next step of contextual discovery (28i). Graph ideas for the explorer (after-the-freeze item 19). | Each with its tests and help; the lens exports pass the specification's shapes |
| March 2027 | No new features after 1 March. The assistant over large collections (after-the-freeze item 9) only if it is finished by then. Proof for 2.0.0: the full suite, the specification's probe at its current version, a timed restore, a capacity measurement, a security pass over everything new since 1.10, the automated accessibility scan, the upgrade from 1.10 to 2.0.0 run on a copy of the demonstration, and the help brought up to date. Release at the end of the month. | 2.0.0 released, with a conformance report, and the demonstration upgraded |

: Monthly objectives for relaric-2

### In scope

- Roadmap 25b (tree drag and drop) and 25c (grid bulk editing).
- After-the-freeze items 9 (assistant over large collections, only if finished by 1 March), 10 (recorded but never shown) and 19 (explorer graph ideas), from the list in openric/service `docs/plans/2026-11-29-after-the-freeze.md`.
- Phase 28: the lens exports of 28h with the specification's lens terms, and 28i.
- #29: standard Dublin Core import through the dcterms crosswalk; then #28: Mimsy XG import, built on #29.
- The Deprecated notice for `shop`, and its removal in 2.0.0.
- A review path for the five languages translated by machine in 1.8.0, so a native reader can correct them.
- Passkeys and security keys (WebAuthn) as a second factor, beside authenticator-app codes (#41; added by Dr Pieterse on 23 December 2026).
- 3D presentation, twins of Heratio 2.0.0's (added by Dr Pieterse on 27 December 2026): #66 presentation mode and View in your room, #67 depth pop-out for photographs (needs the AI gateway), #70 headset mode (WebXR); #68 kiosk window mode and #69 hologram export as stretch, built after the rest or moved past 2.0.0. Each builds only what the existing 3D support (Preview) lacks.
- Reparative description review, twin of Heratio 2.0.0's (added by Dr Pieterse on 27 December 2026): #72. It builds on what RelaRiC already has (version history, the review queue, the privacy scanner, AI through the gateway) and adds only the gap.

### Mimsy XG: whom it serves

Mimsy XG is a museum collections system, and Axiell ends its support on 31 December 2026. Its museum users, and their objects, are Heratio's market today. RelaRiC's share in 2.0.0 is the archives some of those institutions keep in Mimsy XG beside their objects: an institution that wants a dedicated, RiC-native archival system for those holdings when it leaves Mimsy XG. The 2.0.0 import therefore takes archival records, and reports objects as left out, naming them. When the museum part comes in a release after 2.0.0, the same import is extended to take the objects. Whether Mimsy XG exports carry Dublin Core, and how they mark archives apart from objects, is the first thing #28 must find out.

### Deferred

An operator screen to add an institution to an installation ([#77](https://github.com/openric/relaric/issues/77)) waits until a hosting offer for several small archives on one installation is decided (Dr Johan Pieterse, 29 December 2026).

### Kept on main, not on relaric-2

RelaRiC also moves when the RiC programme releases something: support for RiC-O 1.2 (its activity-type and language terms) is conformance work on `main` when 1.2 is published, and is merged forward. The same holds for any new OpenRiC specification release. #25 (the screen reader test of the main tasks) stays on `main`.

### Risks

| Risk | What reduces it |
|---|---|
| Too much: the list is wide for one quarter | March takes no new features; anything not done by 1 March moves past 2.0.0 rather than delaying it |
| `main` and `relaric-2` drift apart | The merge-forward rule of section 3, checked by CI on `relaric-2` |
| No Mimsy XG export arrives in time | The Dublin Core import (#29) is built first; the Mimsy mapping follows the export, or moves past 2.0.0 |
| Evidence one release behind | March is for proof, and 2.0.0 ships with its own conformance report, restore time and capacity figures |
| No outside proof: no outside installer, archivist or security tester is on record | Approaching outside people is Dr Pieterse's to do; the installer and tester packs are ready |
| The test suite is long (16 to 26 minutes on GitHub) and only one run may go at a time on this host | GitHub runs the full suite on every push; local runs are of the classes a change touches |
| RiC-O 1.2 is released mid-quarter | Done on `main` as conformance work and merged forward, as for any fix |

: Risks to 2.0.0

## 3. Merging main into relaric-2

- **Every commit on `main` is merged into `relaric-2` the same day**, once `main`'s CI has passed: `git merge main` on `relaric-2`, never a rebase or a cherry-pick, so the history shows each fix arriving.
- **`relaric-2` is never merged into `main` before 2.0.0.** Nothing from `relaric-2` reaches the demonstration or an institution before then.
- **Conflicts are settled on `relaric-2`.** When a fix on `main` touches code `relaric-2` has changed, the fix is redone there in the merge commit, with its test.
- **Migrations keep their order.** A migration added on `main` keeps its date, so it runs before `relaric-2`'s newer migrations on an upgrade.
- **CI on `relaric-2` fails when `main` has a commit `relaric-2` lacks**, so a missed merge is seen within a day.
- **At 2.0.0** `main` is merged into `relaric-2` a last time, then `relaric-2` into `main` as a fast forward, and 2.0.0 is released from `main`. A branch `release-1.10` is kept from the last 1.10 tag for any installation still on 1.10, for security fixes only, until the end of June 2027.

## 4. Tooling

Changes to RelaRiC's own files, made on `relaric-2` (or on `main` where they guard `main`) once this plan is approved:

- **CI:** a job on `relaric-2` that fails when `origin/main` is not an ancestor of `relaric-2` (section 3).
- **`bin/release`:** it already releases only from `main`. It gains a refusal of any `VERSION` whose major number is not 1 until 2.0.0 is approved, so `relaric-2` cannot reach the demonstration by an early merge.
- **`MODULES.md` and `app/Support/Modules.php`:** "Experimental" becomes "Preview", and a list of Deprecated modules with the release that removes them, shown on their admin pages.
- **`VERSION` on `relaric-2`:** 2.0.0-dev, so a build of `relaric-2` can never be taken for a release.

**Shared workbench tooling: no change proposed.** `release-freeze-check` gates releases, and `relaric-2` makes none before 2.0.0, so it needs no branch awareness now. For 2.0.0 the freeze is lifted for that one release, as for any feature release under the freeze. If that is not wanted, a branch-aware check is a change to shared tooling and needs Dr Pieterse's yes first.

## 5. Fewer major versions

Dr Pieterse decided on 23 December 2026 that RelaRiC should have fewer major versions in future.

- **A major version only when something is taken away or stops working as before:** a module removed (as `shop` is in 2.0.0), a change to the API or the import and export formats that breaks existing use, or a database change that cannot be undone. New features never make a major version by themselves.
- **New features after 2.0.0 come in minor releases** (2.1, 2.2 and so on), switched off as Preview until they are ready. GLAM and DAM therefore arrive in 2.x, not as 3.0.0.
- **Removals are gathered:** each is announced as Deprecated at least one minor release ahead, and they are made together, so a major version comes rarely, at most once a year.
- **Branches on GitHub:** only `main` and the branch of the major version in progress, named for the product and that version (`relaric-2` now, `relaric-3` only when one is approved). Work in progress lives in local branches or pull requests and is deleted once merged. Older branches were kept on 23 December 2026 under `refs/archive/`, which GitHub does not list. After 2.0.0 is released, `relaric-2` is deleted.

## 6. Wishes

Anyone can ask for something RelaRiC does not do yet with the **Wish** form on GitHub ([new wish](https://github.com/openric/relaric/issues/new?template=wish.yml)); it lands on the [wish list](https://github.com/openric/relaric/issues?q=is%3Aopen+label%3Awishlist), labelled `wishlist`, where others can add their support. Wishes are sorted against this roadmap: one that is already in scope is linked to its item and built on `relaric-2`; one that is not stays on the list until Dr Pieterse adds it to a roadmap. A wish is never a promise or a date.

## 7. What approval covers

Approving this plan approves: creating `relaric-2`; building the items under "In scope" on it; the tooling changes in section 4; the Preview wording; and marking `shop` Deprecated. It does not approve releasing 2.0.0 (that is approved when it is ready), any item not listed, or any change to shared workbench tooling. `3d` is kept.

## 8. After 2.0.0

Added by Dr Johan Pieterse on 30 December 2026 for minor releases after 2.0.0 (2.1 onwards), each switched off as Preview until ready. They were not part of 2.0.0 and not covered by the approval in section 7. On 31 December 2026 Dr Johan Pieterse approved building all four now, for 2.0.0; their progress is in the table above. The four ideas come from FieldArchive, a RiC-O data-entry tool announced on the Records in Contexts users list on 20 December 2026. It has no licence, so only the ideas are taken, never its code.

| Item | Issue | Note |
| --- | --- | --- |
| Switch between a described relation and its direct property | [#82 ![issue 82: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/82)](https://github.com/openric/relaric/issues/82) | In the editor; warns before dropping values a direct property cannot keep. |
| Source badges: each import kept apart and re-syncable | [#83 ![issue 83: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/83)](https://github.com/openric/relaric/issues/83) | Read-only imported sources, re-imported whole; a badge names each statement's source. |
| Duplicate matching: preview new settings against past decisions | [#84 ![issue 84: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/84)](https://github.com/openric/relaric/issues/84) | Shows how proposals change and how many earlier decisions the settings reproduce. |
| AI questions to SPARQL that learn from corrected queries | [#85 ![issue 85: open or closed](https://img.shields.io/github/issues/detail/state/openric/relaric/85)](https://github.com/openric/relaric/issues/85) | With phase 17; through the AHG AI gateway only. |
