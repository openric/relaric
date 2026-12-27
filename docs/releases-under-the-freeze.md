# Releases under the feature freeze, from 1.5.0

This page lists each RelaRiC release since 1.5.0 with its kind and, for a feature, the approval it was released under. Under the feature freeze, defect, security, hardening and conformance releases go out on the usual checks. A feature release needs Dr Johan Pieterse's own yes for that release. The kind is the one `bin/release` recorded (in the release's KM note and on its GitHub release).

| Release | Date | Kind | What | Approval |
|---|---|---|---|---|
| 1.5.0 | 21 Dec 2026 | feature | Every import is checked against its own standard | Exception approved by Dr Pieterse |
| 1.5.1 | 21 Dec 2026 | security | The file check opens only the published schemas | Not needed |
| 1.6.0 | 21 Dec 2026 | feature | A shop opened before the institution chose its currency uses the institution's | Released while the freeze lift of 18 December stood; the freeze came back later that day |
| 1.6.1 | 21 Dec 2026 | defect | 3D models show their colours | Not needed |
| 1.7.0 | 21 Dec 2026 | conformance | The attributes and relations RiC-CM 1.0.1 names | Accepted by Dr Pieterse after the release; the freeze was put back then |
| 1.8.0 | 21 Dec 2026 | feature | Five more languages, moving relationship graphs | Exception approved by Dr Pieterse, confirmed on 22 December |
| 1.8.1 | 21 Dec 2026 | security | Graph labels in 3D shown as plain text | Not needed |
| 1.8.2 | 22 Dec 2026 | security | league/commonmark past an advisory | Not needed |
| 1.8.3 | 22 Dec 2026 | feature | Example data for every optional module on the demonstration | Freeze lifted for it by Dr Pieterse |
| 1.8.4 | 22 Dec 2026 | security | Docker install hardening | Not needed |
| 1.9.0 | 22 Dec 2026 | feature | The RiC-first public record page; logo; a page for institutions | Freeze lifted for it by Dr Pieterse |
| 1.10.0 | 22 Dec 2026 | feature | Publication rules and the RiC table | Freeze lifted for it by Dr Pieterse, who ran the release |
| 1.10.1 | 22 Dec 2026 | hardening | Restore and the demonstration's outgoing connections | Not needed |
| 1.10.2 | 22 Dec 2026 | hardening | Deploy and backup checks | Not needed |
| 1.10.3 | 22 Dec 2026 | defect | Dates as written kept in the RiC-O export | Not needed |
| 1.10.4 | 23 Dec 2026 | conformance | Declares OpenRiC specification v0.64.0 | Not needed |
| 1.10.5 | 23 Dec 2026 | defect | The shop's Orders and Settings pages say it is removed in 2.0.0, as MODULES.md already said | Given by Dr Pieterse, 23 Dec 2026 |
| 1.10.6 | 24 Dec 2026 | defect | Short queries no longer wait on PostgreSQL's JIT compiling, which made lists and lenses slow on a large catalogue | Given by Dr Pieterse, 24 Dec 2026 |
| 1.10.7 | 25 Dec 2026 | defect | The RiC-O export (API, RiC-O and Turtle downloads) keeps a body that holds a unit by a holding relation, beside the unit's repository (#51) | Given by Dr Pieterse, 25 Dec 2026 |
| 1.10.8 | 26 Dec 2026 | defect | Day and month boundaries in the workspace timezone go into queries as UTC, no longer two hours late (#50); the import check of an XML file is no longer misled by a comment or processing instruction before its document type (#52) | Given by Dr Pieterse, 26 Dec 2026 |
| 1.10.9 | 26 Dec 2026 | defect | An interrupted run of the demonstration's module examples is finished by the next run instead of left half done (#47); the Docker install runs the converters in a container of their own (#46); the graph's Picture view uses the graph drawing convention's colours by RiC-O class (#53) | Given by Dr Pieterse, 26 Dec 2026; tagged but not deployed: its tag check failed on two Carbon advisories published that morning, so it went out in 1.10.10 |
| 1.10.10 | 26 Dec 2026 | security | nesbot/carbon 3.17.0 for two advisories on CPU time when parsing long localised dates and interval formats (GHSA-5cvh-686p-h46c, GHSA-3hfg-7jjg-93f8); carries the fixes of 1.10.9 (#47, #46, #53) | Given by Dr Pieterse, 26 Dec 2026 |
| 1.10.11 | 26 Dec 2026 | hardening | The audit log records refusals as a new action, refuse: publication refused by its gates (with the rules that failed), proposals refused at the API, and imports with rejected rows or refused whole (with a SHA-256 of the import report); refused reads are deliberately not logged (ADR 0031). Defects: pick-list names (bundled vocabulary labels) in the five machine-translated interface languages, which showed in English; AtoM EAD odd notes read into ISAD(G) 3.7 instead of the general note; AtoM EAC-CPF convention abbreviations read as the declaration's citation; a publication an entity does not yet meet (an activity with no date) answered with a server error instead of the reason on the page; the vocabulary import took one savepoint per label inside the migration and filled the database server's shared lock table (live answered errors from 17:42 to 18:28 UTC on 26 Dec 2026 while the test suite ran); the institution's heading, introduction, credits and footer text, and the demonstration's static pages, showed in English in the other interface languages (each text may now be written per language in Settings, and relaric:demo:pages adds the demonstration's machine translations) | Given by Dr Pieterse, 26 Dec 2026 |
| 1.10.12 | 27 Dec 2026 | defect | Words shown in English in the other interface languages, found recording the Spanish RIC-01 videos: a relation's phrase (the bundled relation types carry English wording only; it is now put through the interface's translations), a unit's level in the hierarchy tree, and month names in dates on the screens (85 places); relaric:demo:pages compares texts whatever their line endings, as a text saved through a browser has CR LF | Released 27 Dec 2026 |
| 1.10.13 | 27 Dec 2026 | defect | The graph explorer named its kinds and links in English only, so in another interface language it showed RiC-O class names such as CorporateBody and RecordSet; each kind and link is now named in every interface language; RiC-O and EAC-CPF imports find an entry an earlier import brought in by the IRI it was imported under, from any file: records find their creators, a series in its own file finds its fonds, EAC-CPF and RiC-O of the same agents no longer make them twice, and the same file under another name is not imported twice (#65); headings, standings and roles in the staff relations and dates sections (such as an accession's donor area) shown in the interface language | Released 27 Dec 2026 |
| 1.10.14 | 27 Dec 2026 | defect | The graph explorer froze the browser in French: it put back the word Tout where Sparnatural writes Tout, and the change woke its own watcher again without end; it now writes the reader's word only where it differs; the Portuguese label for The graph as a list read O gráfico (a chart) and now reads O grafo como lista | Waiting for his yes |

: RelaRiC releases from 1.5.0, their kind and approval

The demonstration runs 1.10.6. This was read on 24 December 2026 from the live installation's `VERSION` file, after the release deployed. Each release writes its own evidence of what was deployed to its GitHub release.
