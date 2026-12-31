# Modules of RelaRiC

What an installation offers, module by module, for a first institutional deployment. Made on 9 November 2026 after the external audit of 8 November (finding F08), which asked for each release to say what is supported, what is experimental and what is off, and for what is not supported to be off unless chosen.

- **Supported**: the archives work V1.0 is for (ROADMAP.md, Releases): accession, arrangement, description, authorities, digital objects, controlled publication, import and export, monitoring. Always on. Under test in every release, and part of what an outside archivist and security tester are asked to sign off.
- **Preview** (called Experimental before 23 December 2026): built and tested, but beyond V1.0, or depending on an outside service or on demand not yet shown. **Off unless the installation names it** in `RELARIC_MODULES` (comma-separated, or `all`). An experimental module that is off is not there: its addresses answer 404, and it leaves the menus and the pages that link to it (`App\Support\Modules`, `App\Http\Middleware\RequireModule`).
- **Own switch**: modules that were already off until something is given, a key, an address or a choice. They keep their own switch.

Turning an experimental module off hides it; it never deletes what was made with it. Its scheduled commands still run and find nothing new to do. The test suite and the accessibility check run with `all`.

## Supported

| Area | What it covers |
|---|---|
| Description | Archival descriptions (record sets, records, record parts) with their tree, versions, dates, identifiers, names and relations; authority records; activities and functions; rules and mandates; places; repositories; instantiations and their files, with viewing copies, IIIF manifests and the viewer; taxonomies and the vocabularies |
| Management | Accessions, donors and agreements; vendors; containers and physical storage; condition reports; rights; embargoes; records management (file plan, retention and disposal); duplicates; alternative text; the review queue of proposals |
| Workflow | Tasks, pools, queues, publish gates |
| Import and export | EAD 2002, EAD3, EAC-CPF, EAC-F, CSV, Dublin Core, MODS, METS, PREMIS, RiC-O; spreadsheets with column mapping |
| Reports | Overview, data quality, usage statistics, the report builder |
| Public catalogue | Search, records, authority records, places, activities, ways in by theme, place, people, kind and time, the OAI-PMH and OpenRiC API, ResourceSync, sitemaps, static pages and landing pages, the accessibility statement |
| Privacy and jurisdiction | Privacy, security clearance, and the jurisdiction packs an institution chooses in Settings |
| Preservation | The object store (OCFL), fixity, PREMIS events, file formats, packages |
| Contextual lenses | Chosen relations followed from a starting point, limited to a period or a place where asked, the result kept, shown as a graph, table, inventory, timeline or map, and frozen to be cited (phase 28; supported since 2.0.0, #78) |
| Intake | Watched folders and FTP drops into accessions (phase 22a; supported since 2.0.0, #78). Each folder is set up by an administrator; nothing is watched until one is |
| Offline catalogues | Offline catalogues for a unit and everything inside it (phase 11c; supported since 2.0.0, #78) |
| Administration | Accounts, roles, sign-in settings and two-factor, email, the audit log, operations and monitoring (`/metrics`), display, the dropdown manager, own fields and form templates, label templates, settings |

## Preview, off unless named

An address of a module that is not offered answers 404, as if it did not exist. Which module an address belongs to is decided by its route's name (`app/Support/Modules.php`); every route has a name, and one without is not offered at all. `ModulesTest` checks that every experimental address answers 404 with no module offered, and that no controller serves two modules, or a module and the supported core, unless that split has been reviewed.

| `RELARIC_MODULES` name | What it is | Why it is experimental |
|---|---|---|
| `research` | Reading rooms, researchers and their registration, bookings, reproductions, research projects and the rest of the research services (phase 19) | The largest module (about 80,000 lines), beyond V1.0; no institution has asked for it yet |
| `repatriation` | Repatriation claims, their dialogue, the public register and lodging (phase 17d2) | Needs an institution's policy before a claim is accepted publicly |
| `heritage` | Heritage at risk and displaced heritage (phase 17d3) | Network registers that depend on federation peers |
| `scholarship` | Discoveries, research leads, the languages of the collection, community transcriptions and translations (phase 17d4) | Public contributions need moderation an institution must staff |
| `federation` | Federation peers, federated and union search, harvesting (phase 16) | Depends on other installations |
| `archivematica` | The Archivematica connection (phase 15) | Depends on an outside Archivematica |
| `sword` | SWORD deposit (phase 15d) | Used only with Archivematica |
| `decisions` | Decision records of other systems: capture API, review bundles, legal holds, disposal and handover (relaric-2, #60) | New in 2.0.0, Preview; an institution turns it on when a decision system is ready to post to it |
| `cross-language` | Search in other languages too, Read in your language, and the translation coverage page, through the AI gateway, with names kept as written (relaric-2, #61) | New in 2.0.0, Preview; needs AI on and a gateway key |
| `depth` | Depth pop-out for photographs: depth maps made through the AI gateway in GPU hours or uploaded, reviewed by staff, and a Depth view beside the image (relaric-2, #67) | New in 2.0.0, Preview; AI maps need AI on, a gateway key and the gateway's depth route |
| `listen` | Listen to descriptions and transcriptions in a machine voice, one gateway voice for each language, only text the reader may see (relaric-2, #62) | New in 2.0.0, Preview; needs AI on, a gateway key and a voice for each language |
| `sparql-questions` | Ask the graph: a question in words written as a SPARQL query through the AI gateway, read and run only when the person chooses; queries the person corrected are kept for the institution and given to later questions as examples (relaric-2, #85) | New in 2.0.0, Preview; needs AI on and a gateway key, and the SPARQL endpoint to run a query |
| `sources` | Sources of imported description: each source an institution imports from kept apart, a badge with the source of each name, value, date, identifier and relation an import wrote, a source kept read-only here, and a source imported again whole from a new export (relaric-2, #83) | New in 2.0.0, Preview; what imports write is recorded whether it is on or off |
| `dois` | DOIs through DataCite, a record's DOI and funding panel, and the DataCite account in the research services' settings (phase 20c) | Needs a DataCite account; test service first |
| `3d` | 3D model settings, hotspots, saved views, the IIIF 3D manifest (phase 21, v0.0.141), presentation, headset and window mode, 3D kiosks and hologram exports (#66, #70, #68, #69); a model file still shows in the viewer without it | The rest of phase 21 is parked |
| `webhooks` | Outgoing webhooks (phase 22) | An integration point an institution sets up deliberately |
| `dashboards` | Personal dashboards | Convenience, beyond V1.0 |
| `articles` | Articles, their attachments and comments on the public site (phase 20) | Public comments need moderation |
| `iiif-extras` | IIIF collections, saved viewer layouts and IIIF validation (phase 14) | Beyond the manifest and viewer, which are supported |

## Deprecated

A deprecated module still works as a Preview module, and is removed in the release named here (docs/roadmap-2.md, approved by Dr Johan Pieterse on 23 December 2026). None is deprecated now.

## Removed

| `RELARIC_MODULES` name | Removed in | Why |
|---|---|---|
| `shop` | 2.0.0 | Taking payment is not an archive's work. The upgrade keeps past orders in a file: docs/help/upgrading-to-2.md |

Every object view (images, documents, audio and video, 3D) stays as it is; `3d` remains a Preview module.

## Own switch

| Module | Off until |
|---|---|
| AI: OCR, names, summaries, condition, translation, subjects, search by meaning, the assistant, the AI register (phase 17) | The installation has `AI_GATEWAY_KEY` and the institution switches AI on in Admin, AI; the public assistant also needs "Offer it in the public catalogue" |
| SPARQL and Sparnatural (phase 16e) | `RELARIC_SPARQL_URL` names the Fuseki dataset |
| Single sign-on (phase 12b) | An identity provider is added in Admin, Sign-in settings |
| WhatsApp staff notices | `WHATSAPP_ENABLED=true`, once Meta approves the template |
| Jurisdiction packs | Chosen in Settings |
| The virus scanner | On by default (`clamdscan`); `RELARIC_VIRUS_SCANNER=` empty turns it off, for development only |

## The demonstration instance

demo.relaric.com runs with `RELARIC_MODULES=all`, as a demonstration of everything, on synthetic data. A first institution starts with none named, and names each module it decides to take on.
