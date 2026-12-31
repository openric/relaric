---
title: Getting started with RelaRiC
category: Getting started
order: 10
routes: home
adapted_from: core-user-guide.md
---

# Getting started with RelaRiC

RelaRiC is an archival description and management system built on Records in Contexts (RiC-CM 1.0.1 and the RiC-O 1.1 ontology). It covers an archive's work from intake to the public catalogue, and every record it keeps is a RiC entity with a persistent IRI, and everything it publishes can be read as RiC-O.

This guide is the map for a first day. The other guides go into each area. To set up RelaRiC on a server of your own, see [Installing RelaRiC](/help/article/installation-guide).

## What RelaRiC keeps

Everything you describe is one of a small number of entity kinds:

| Kind | RiC class | What it is |
|---|---|---|
| Unit of description | `rico:Record`, `rico:RecordSet`, `rico:RecordPart` | A fonds, series, file or item, at whatever level |
| Authority record | `rico:Person`, `rico:Family`, `rico:CorporateBody` | Who created, received or is named in the records |
| Repository | `rico:CorporateBody` | The institution or department that holds them |
| Place | `rico:Place` | Where things happened, with its coordinates |
| Activity | `rico:Activity` | What was done: creation, accumulation, an accession, a function |
| Rule | `rico:Rule` | A law, policy or mandate |
| Instantiation | `rico:Instantiation` | A copy of a record: a scan, a recording, a file |

They are joined by relations, each typed by a RiC-O property, with its own dates and evidence. Every field on a screen shows the RiC term it maps to, so you can always see what you are recording.

## Finding your way round

Once signed in, the menu at the top groups the work:

- **Describe**: units of description, authority records, repositories, places, activities, rules and vocabularies.
- **Manage**: accessions, donors and agreements, storage, vendors, rights and embargoes.
- **Workflow**: tasks, reviews, proposals and the file plan.
- **Import and export**: imports, watched folders, exports, labels.
- **Reports**: the report builder and the standard reports.
- **Research**: in four sections: **Reading room** (the desk, researchers, retrieval, reproductions, rooms, quotas and print templates), **Researchers' work** (submissions, analytics, ORCID and DataCite, discoveries and leads), **Access and heritage** (security clearance, feedback, share links, repatriation and heritage at risk) and **Shop**.
- **Public site**: static pages, articles and landing pages.
- **Admin**: users, roles, settings, preservation, federation and the audit log.

Two tabs hang at the left edge of every page: **Favourites**, once you have signed in, and **Feedback**, for everyone. On the page of a record, Feedback is about that record. Both are also in the menu under your own initial, at the top right; what others send is under **Feedback received**. On a narrow screen both stand above the footer.

A long menu opens in columns, so it always ends inside the window. Your own pages are under the round button with your initial, at the top right: **My account** (profile, jobs, favourites, access requests, orders), and, where research services are on, **My research**, **Research tools** and **Messages**, with **Log out** at the foot. What you see depends on your role. A contributor describes; an editor also publishes; an administrator runs the institution. The **Help** link opens the guide for the screen you are on, in a new tab.

## Draft, then published

Nothing reaches the public until it is published. Each name, value, date and relation has its own state, so you can publish a description and keep one sensitive note as a draft. The public catalogue, the API, OAI-PMH, the SPARQL endpoint and every export read only what is published, and a published entity keeps its IRI for ever. If it is withdrawn it is deprecated, and its IRI then answers that it has gone, rather than vanishing.

## The public catalogue

Every institution has a public catalogue at its own address, with full-text search, a page for each published entity, IIIF viewers for its images, and its own public site of pages, articles and landing pages. The **Public catalogue** link in the menu opens it as a visitor sees it.

## The clipboard

While browsing, add any record to the clipboard. Open it from the menu to review what you gathered, save the set under a name, or export it.

## Languages

The interface is in English, Afrikaans, Dutch, French, German, Greek, Indonesian, Portuguese (of Portugal and of Brazil) and Spanish; choose yours from the language menu. Korean is offered in part, for the Korean edition of the RIC-01 course: what it does not translate shows in English. Dutch, French, German, Greek (from 1.13.0), Indonesian (from 1.12.1), Portuguese and Spanish were translated by machine, with the ICA's and AtoM's own terms where they exist, and have not been read by a native speaker: please report a wrong word. The names in the pick lists and the field names, such as levels of description, relation types and Scope and content, are in all seven languages too: the bundled vocabularies carry a label in each, the five by machine in the same way. Afrikaans takes the interface's own Afrikaans term where the same English is translated there, and the rest by machine (from 30 December 2026), for review by Dr Johan Pieterse. An institution's own terms show in the languages they were given in, and in English where there is none. Descriptions can be written in any language, value by value, and the public sees each in the language it asks for where one exists. How a relation reads on a page (such as *has or had as a member*), the months in dates and the kinds and links in Explore the graph follow the language you chose as well.

## Keeping a record of everything

Every change is written to the audit log with who made it and when, and each row is signed and chained to the one before, so the log shows if anything was altered after the fact. Administrators read it under **Admin**, **Audit log**.
