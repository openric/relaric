---
title: Records in Contexts in RelaRiC
category: Getting started
order: 15
routes: discover.graph
adapted_from: ric-user-guide.md
---

# Records in Contexts in RelaRiC

Records in Contexts (RiC) is the International Council on Archives' standard for describing archives as a network: records, the people and bodies who made and kept them, the activities that produced them, the places and rules they belong with, and the relations between all of these. RiC-CM 1.0.1 is the conceptual model; RiC-O 1.1 is the ontology that writes it down as linked data. RelaRiC is built on both.

## Why it matters day to day

A traditional catalogue is a tree of descriptions, with names and places typed into fields. In RiC, the person who created a series is an authority record of their own, joined to the series by a relation that says how, and since when. Describe them once and every record they touch shows them, every search for them finds those records, and the relation itself can carry its dates, its evidence and who asserted it.

What RelaRiC stores is RiC: RiC-CM 1.0.1 is its model and RiC-O 1.1 its ontology. ISAD(G), ISAAR(CPF) and ISDIAH are not its foundation; they are a familiar way in. The forms are laid out area by area as those standards are, so you can still describe in the terms you know, but each field is stored as the RiC term it is, and each screen can show that term next to the field (Show RiC terms), so you can see what you are recording. The same standards come back out as exports and views, mapped from the RiC data.

## The entities

| RiC entity | In RelaRiC |
|---|---|
| `rico:Record`, `rico:RecordSet`, `rico:RecordPart` | Units of description, at any level |
| `rico:Person`, `rico:Family`, `rico:CorporateBody` | Authority records, and repositories |
| `rico:Activity` | Activities: creation, accumulation, accessions, functions |
| `rico:Place` | Places, with coordinates |
| `rico:Rule` | Rules: laws, mandates, policies |
| `rico:Instantiation` | The copies of a record: scans, recordings, files |
| `rico:DateRange` | Every date, with what it is the date of |

Where RelaRiC keeps something RiC-O has no term for, such as an accession's valuation or a reading room booking, it says so in the scope note of the vocabulary that holds it, and keeps it out of the RiC-O export or writes it with an OpenRiC extension term (`openricx:`).

## Relations

Relations are what make it RiC. See [Relations between entities](/help/article/relations-user-guide).

## Seeing the network

Every published entity in the public catalogue has a **graph** view (`/discover/graph/{kind}/{id}`): the entity in the middle, the entities it is related to around it, each relation labelled, one step out or two. Points of light run along each relation from its subject to its object; entities with more relations are larger in a large graph, and pointing at one lights its own relations. **Pause** stops the movement. It starts still where your computer or phone is set to show less motion. Click any entity to move to it. On a description's page, open it with the button **See it in the relationship graph** under the title. Staff reach a published description's graph from its own page too, with **See it in the relationship graph** beside Edit.

Each kind of entity has its own shape as well as its own colour, so the kinds can be told apart without colour: descriptions are squares, people and families hexagons, organisations circles, a repository an octagon, places pentagons, dates diamonds and activities triangles. Inside each shape is an icon for its kind (from the Phosphor set): a profile for a person, three figures for a family, buildings for an organisation, a bank for the repository, a document for a record, an archive box for a record set, a pin for a place, a calendar for a date and a pen nib for an activity. The key under the drawing names the ones shown. The names of the lines from the entity in focus are written on them. In **3D** each shape becomes a solid of the same colour: a cube for a description, a six-sided prism for a person or family, a ball for an organisation, an eight-sided prism for a repository, a five-sided prism for a place, a double pyramid for a date and a three-sided cone for an activity, with its name beneath; the entity in focus is larger, with white edges, and shared-context lines are dashed.

One step out from a description, the graph also shows its dates as entities, and, on dashed lines, up to 20 other published descriptions that share its creator, its repository, a place or a date with it. They are listed under the drawing as **Records that share its context**, each with its thumbnail and what it shares. Two steps out, the graph shows relations only.

Select an entity, or right-click or press and hold it, for its menu: **Open** goes to its page, **Expand** draws its own relations into the same graph around it without leaving the page, **Centre here** redraws the graph around it, and for a record set **View in finding aid** goes to the list of what is inside it on its page. A date has no page of its own, so its menu only says so. Escape closes the menu and the arrow keys move within it.

The buttons at the top right of the drawing zoom in and out, fit the whole graph in view, and show it on the full screen. Without JavaScript, or with **Picture**, the same graph is drawn as a picture with the same shapes, colours, line names and dashed lines; its key names the RiC-O class of each colour, as the moving graph's key does.

**Build a graph** (`/discover/graph`, also under Ways in and at the top of every graph) starts with an empty drawing. Find a person, an organisation, a title or a repository by the first letters of its name and press **Add**: it comes into the graph with what it is related to. Add as many as you like, expand any of them from its menu, and **Clear graph** to start again. The key under the drawing grows with what is added, and a change to 3D and back keeps it. Only what the public may see is drawn. Subjects cannot be found from its search yet; they come into the graph with the records about them.

For questions across the whole catalogue, such as every record created by someone who worked for a given body, the [graph explorer](/help/article/graph-explorer-user-guide) builds them without writing SPARQL, where an institution has the graph switched on.

## RiC-O out

Every published entity has a persistent IRI, and the IRI resolves: a browser is sent to the entity's public page, and a linked-data client asking for JSON-LD is sent, by a 303 redirect, to its RiC-O in the OpenRiC API. The same RiC-O feeds the API, OAI-PMH, the RiC-O exports, the SPARQL endpoint and the federation. Each release is tested against the OpenRiC SHACL shapes, so the RiC-O RelaRiC writes conforms to the OpenRiC profiles published at openric.org.
