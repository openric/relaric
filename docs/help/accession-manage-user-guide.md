---
title: Accessions
category: Accessions and storage
order: 10
routes: accessions.*
adapted_from: accession-manage-user-guide.md
---

# Accessions

An accession records a body of material arriving at the institution: what came, from whom, when, on what terms, and what became of it. In RelaRiC an accession is a RiC activity, a `rico:Activity` of acquisition, whose donor is an authority record and whose agreement is a record of its own. It is described in the terms of CAAIS, the Canadian Archival Accession Information Standard, and can be exported as CAAIS.

The screens are under **Manage**, **Accessions** (`/accessions`).

## Recording an accession

1. Choose **New**.
2. Give its **accession number**. Leave it empty to take the next one from the numbering sequence.
3. Give what arrived: its title, scope, extent and quantity, the resource type, and the digital file formats where there are any.
4. Give how it arrived: the acquisition type, the date, and the **related donor record**, an authority record for the person or body it came from, with their primary contact information.
5. Save.

Creation and revision dates and who made them (CAAIS 7.2) are recorded on every save. Events, such as a receipt, a transfer or a review, are added as rows with their type, date and agent.

## Intake

Each accession moves through an intake status: draft, submitted, under review, then accepted, rejected or returned. The **queue** (`/accessions/queue`) lists the accessions still being taken in, with their priority and who they are assigned to.

On the accession's page, **Intake** holds:

- its intake status, processing status and processing priority;
- the person it is assigned to;
- an **intake checklist**, from the institution's template, each item ticked off with who did it and when;
- intake notes and attachments: inventories, photographs, correspondence.

An institution can require that an accession is accepted only once a donor agreement documents it.

An offer that is not taken in can end in one of two further ways. **Refer elsewhere** names the repository it is referred to and why: both are kept on the timeline. **Offer withdrawn** records that the one who made it took it back, with the reason if one was given. A rejection, a referral and a withdrawal are all final.

Material appraised out of an accepted accession is recorded under **Appraisal**: a recommendation of *partial* or *reject*, the appraiser, the criteria used and the summary.

### Offers and their outcomes

**Offers and their outcomes** (`/accessions/offers`, linked from the queue) lists every decision on an offer: accepted, rejected, referred, withdrawn or returned, with its date, the reason, who decided and the donor. Narrow it by outcome, by period, by donor or by words in the reason. A declined offer stays findable here years later, when the same donor offers again. **Export as CSV** gives the same list for a report.

## Appraisal and valuation

**Appraisal** records the appraiser's judgement: its significance (low, medium, high, exceptional or of national significance) and a recommendation (accept, reject, partial or defer), with notes. An appraisal template brings its criteria, each with a weight, to score against.

**Valuation** records what it is worth over time, monetary, insurance or replacement value, by a method and in a currency. The latest valuation is its current value, for heritage asset reporting under GRAP 103 and IPSAS 45. The **valuation report** (`/accessions/valuation-report`) lists them all.

## Containers and rights

**Containers** lists the boxes, folders and other containers the accession arrived in, each with its barcode and where it is kept. See [Storage](/help/article/storage-manage-user-guide).

Rights recorded on the accession, such as copyright held by the donor or a restriction on access, can be carried over to the descriptions made from it.

## From accession to description

When the material is processed, **Create an archival description from this accession** makes a unit of description from it, taking the accession title (or number), the number as its reference code and its scope and content, at the level of description you choose. The unit and the accession stay joined, so either leads to the other.

The accession's custodial history (CAAIS 2.2) is then **proposed** as the description's archival history (ISAD(G) 3.2.3), and its source of material and method of acquisition (CAAIS 2.1 and 1.5) as its immediate source of acquisition (3.2.4). Nothing is written into the description: the proposals wait in the review queue, where you accept, edit or decline them, and who did so and when is kept.

**Offer its provenance to the descriptions made from it** does the same for descriptions linked to the accession by hand. When the accession's custodial history or source changes later, the new text is offered again by itself, so a waiting proposal is the sign that a description's provenance may be out of date. A text a description already has, or one already waiting, is not offered twice.

## Deaccessions

A deaccession records material that leaves the collection: all of an accession or part of it, when, why and by whose authority.

## Exporting

**Export CAAIS** gives one accession as CAAIS XML; **CAAIS** on the list gives them all. **Export CSV** gives the list as a spreadsheet.

## Settings

**Accession settings** (`/settings/accessions`) sets the accession and agreement numbering masks and sequences, the default priority, the default checklist template and the checklist and appraisal templates, whether a new accession is assigned to whoever records it, and whether an agreement is required before acceptance.
