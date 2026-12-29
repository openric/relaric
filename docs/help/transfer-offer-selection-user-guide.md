---
title: Transfer offers and selection
category: Accessions and storage
order: 25
staff: true
routes: transfers.*
adapted_from: transfer-offer-selection-user-guide.md
---

# Transfer offers and selection

From 2.0.0. A government department, or any other transferring body, usually offers an archive more than the archive wants. RelaRiC lets the department send its list first, lets the archive tick the items it will take on, and moves only those items. What arrives is checked against what was chosen, and the items received become one accession with their descriptions, their files and a preservation package (AIP). Items the archive does not take on go back to the department's disposal process, so no record is left without a decision.

It works for any national, provincial or state archive: the workflow carries no country's rules. The offer and decision documents are the same as Heratio's, so a department on Heratio can transfer to an archive on RelaRiC, and the other way round.

## The steps

1. **The department offers a manifest.** No files are sent. Each line carries the reference, title, dates, extent, format, disposal authority or schedule code, access restrictions and condition. The offer is kept at once as an accession in intake, *Submitted*, with the department as its donor, so it appears in the intake queue and in **Accessions > Offers and their outcomes**.
2. **The archive decides line by line.** Each line is marked *Take on*, *Do not take on* or *Query*. *Do not take on* needs a reason from the list and can carry a note (the reason *Other* needs one). A query needs the question written down. RelaRiC keeps who decided each line and when.
3. **The archive sends the selection.** Every line must have a decision first. The department then sees the outcome of each line. The accession moves on with it: accepted when any line is taken on, or rejected with the reasons when none is. If the institution asks for an agreement or a completed appraisal before an accession is accepted, the selection cannot be sent until the accession has them.
4. **Lines not taken on go back to the department.** A line that names one of the department's records on this installation starts a disposal of type *Review* in records management, where the department retains or destroys the record under its disposal authority. A line from an outside system is returned in the decision document instead. If a disposal of that record is already under way, the line says so.
5. **A query is answered.** The department writes its answer on the line; the archive then decides that line, even after the selection was sent.
6. **The selected items are packaged and sent.** Only lines marked *Take on* go into the package, each with a SHA-256 checksum, with the master files of any record the line names on this installation. Lines still under query wait. The department, or the archive for it, downloads the package and marks it as sent. A department on another system sends its own package instead.
7. **The archive checks the receipt.** Upload the package that came (tar, tar.gz or zip), or leave the field empty to check the one built here. RelaRiC compares what arrived with what was selected and lists three kinds of problem: selected but not received, received but not selected, and checksum failed. A package built elsewhere is checked against the checksums in its own manifest. The receipt cannot be closed while any problem has no recorded resolution.
8. **Ingest.** The items received become the offer's accession. Its CAAIS fields are filled from the manifest: the custodial history, the scope and the list of items, the extent, the appraisal, the physical and legal transfer events with the disposal authority, and the rights statement and access restrictions as a right. RelaRiC makes one description for the transfer (a series in the destination's repository) and one file beneath it for each item, each resulting from the accession, so its archival history and source are proposed to it (see *Accessions*). The files received become each item's instantiations, and an AIP is built from the whole. If the AIP cannot be built, the ingest still completes and says so; build it from the description under **Preservation**.

## Who does what

- **Departmental records officers** sign in to the archive's RelaRiC. An administrator names them as officers of their transferring body. They can submit offers, see the decisions, answer queries, withdraw an offer not yet decided, and package and send the selected items, for their own body only. They need no other permission.
- **Archive staff**, anyone who may change accessions, see every offer, decide lines, send the selection, check receipts, record resolutions and ingest. Ingest also needs the right to create descriptions.

## Where to find it

- **Manage > Transfer offers** in the staff menu: the list, filtered by status.
- **Submit an offer:** fill in the offer and either upload a manifest (CSV or JSON) or type up to ten lines.
- **One offer:** the manifest with each line's decision, the next step, and any receipt problems. **Decision document (JSON)** downloads the decision.
- **Report:** offers by body and status, the take-on rate, reasons for not taking on, transfers overdue after selection (90 days from the decision), and receipts with discrepancies.

## Manifest file

A CSV manifest has a header row with these columns, one line a row: `reference`, `title`, `dates`, `extent`, `format`, `disposal_authority`, `schedule_code`, `access_restrictions`, `condition`, `record_id`. Reference and title are required. `record_id` is the department's own record on this installation, by its UUID or IRI, when there is one.

A JSON manifest uses Heratio's format `heratio-transfer-manifest/1`:

```json
{
  "format": "heratio-transfer-manifest/1",
  "body": "DEPT-WORKS",
  "destination": "NAT-ARCHIVE",
  "reference": "DW/2026/7",
  "title": "Works files 1990-1995",
  "custodial_history": "Created and kept by the departmental registry.",
  "rights_statement": "Government copyright.",
  "disposal_authority": "DA-12",
  "lines": [
    {"reference": "DW/1", "title": "Roads planning", "dates": "1990-1992", "extent": "2 boxes"}
  ]
}
```

A package is a folder with `manifest.json` (format `heratio-transfer-package/1`, listing each item's path and SHA-256) and `items/<reference>/`, holding `metadata.json` and the item's `files/`.

## API

A department running Heratio, RelaRiC or another records system can exchange offers and decisions with an API key:

- `POST /api/ric/v1/transfer/offers` submits a JSON manifest (the `write` scope).
- `GET /api/ric/v1/transfer/offers` lists the offers the caller may see.
- `GET /api/ric/v1/transfer/offers/{reference}` returns the decision (`heratio-transfer-decision/1`): each line's decision, reason, who decided and when, the department's answer, and what happened to lines not taken on. Decisions appear only once the archive has sent the selection.
- `POST /api/ric/v1/transfer/offers/{reference}/lines/{line number}/answer` answers a query, with `answer` in the body.

The caller must act for the transferring body: a key the archive has bound to that body, a key of one of its records officers, or of archive staff. Heratio serves the same documents under `/api/v2/transfer/offers`.

## Setting up

Administrators who may manage the institution set this up under **Transfer offers > Bodies and destinations**:

- **Transferring bodies:** code (used in manifests), name, jurisdiction, the API key of the department's own system, and its records officers. The body becomes an authority record (a corporate body) the first time it offers, and is the donor of its accessions.
- **Destinations:** code, name, level (national, provincial or other), jurisdiction, and the repository that holds what is taken on. An offer with no destination goes to the first one set up. Ingest needs a repository on the destination or on the accession.

Statuses, decisions, receipt problems, destination levels and reasons for not taking on are vocabularies under **Vocabularies**; their codes are those of the exchange format.

## From SharePoint or Microsoft 365

An organisation's current records often sit in SharePoint document libraries. Archive staff can offer a SharePoint folder as a transfer: open **Transfer offers**, choose **Offer from SharePoint**, give the site address (such as `https://example.sharepoint.com/sites/Registry`), the library (empty for Documents) and the folder (empty for the whole library), then choose the transferring body and give the offer a title.

Every file in the folder and its subfolders becomes one line of the offer. Its path in the folder is the reference, the library's Title column (or the file name) is the title, and its size, type and created and modified dates fill the rest. No file is copied at this point.

The archive then decides line by line, as for any offer. When the offer is packaged, only the files of the lines taken on are copied from SharePoint. Each is checked against the size and checksum (QuickXorHash) SharePoint gave when the folder was offered. A file changed in SharePoint since then is refused with a message naming it: offer it again. A download that SharePoint sends to a host that is not Microsoft's is refused too.

The library's other columns travel in the package with each item. On ingest, SharePoint's Description (or Comments) column is offered to the item's description as a proposal, to accept or decline under **Proposals**; it is never written into the description by itself.

### Setting up a SharePoint connection

Nothing is read from SharePoint until an administrator adds an active connection under **Transfer offers > Bodies and destinations > SharePoint connections**. It needs the organisation's own app registration in Microsoft Entra ID:

1. Register an application in Microsoft Entra ID and create a client secret for it.
2. Give it the Microsoft Graph application permission **Sites.Selected**, and grant it read access on each site to transfer from. **Sites.Read.All** also works, but lets the connection read every site in the tenant.
3. Enter the tenant (its directory ID or its onmicrosoft.com name), the application's client ID and the secret, tick **Active** and choose **Save and test**. RelaRiC asks Microsoft for a token and says whether it was given one.

The secret is kept encrypted and is never shown again; leave the field empty to keep it when changing anything else. Offering from SharePoint is for archive staff only, since a connection can read every site it is granted.
