---
title: Lenses
category: Search and discovery
order: 26
routes: lenses.*, discover.lenses, discover.lenses.show, discover.lenses.cited
---

# Lenses

A search finds records by their words. A lens finds what is connected: start from a body, a person or a series, choose which relations to follow, and it shows what they lead to. "Who governed this council, and under which law?" is a lens. So is "everything inside this fonds, as it is arranged".

A lens changes nothing in the catalogue. It shows each reader only what they may read, whoever made it.

Lenses are a Preview module, off unless the installation switches it on. Where the menu has no **Manage, Lenses**, the installation has not switched it on (`RELARIC_MODULES`, the name is `lenses`).

## Making one

Go to **Manage, Lenses** and pick a purpose. Three of them fill in the form for you:

- **Governance**: who led a body, under which mandate, with which parts and offices. Two steps out.
- **Relations of a person or family**: family, acquaintances, colleagues, and the records they made or are about. One step out.
- **Arrangement**: what a record set holds, down to three levels.

**Research question** starts empty. You can also start from a record: its relationship graph and its explorer both have **Make a lens from here**.

Then work down the form.

1. **Where it starts.** Type part of a name, press **Find**, and tick what you want. What you filled in stays as it was.
2. **Which relations it follows.** Each reads from its subject to its object: the minutes *were created by* the council. Follow them as they read (from the minutes to the council), the other way (from the council to its minutes), or either way. Then say how many steps to take from the start, up to three.
3. **Which relations count.** *Documented* means a person described it or an import brought it. *Inferred* means only a model asserted it, even if a person accepted it later. The review status is separate: a disputed relation is one that some accept and some reject.
4. **What it selects.** Tick nothing to keep everything it reaches. Tick **People** and only people are selected; whatever lies on the way to them is kept as *context*, and marked so.

**Save and run** shows the result at once, or after a short wait if the lens finds more than 300 entities.

## Limiting it to a period or a place

Both are optional, on the form below what the lens selects.

**When** first asks which date you mean: when records were created, when they were accumulated, when a person, body, activity or rule existed, or when a relation held. Only what has such a date is asked. A lens for records created from 1914 to 1918 keeps the people who created them.

Then give a start, an end or both, and choose whether a date must lie **at least partly** or **wholly** in the period.

**Where** takes one or more places from the catalogue, and with **Also the places that lie in it** the farms of a district with the district. Choose how something must be related to the place. *Is associated with* does not say that something was made there.

Many descriptions have no date or no place. You choose whether the lens keeps those or leaves them out, and the result says how many there were.

## Reading the result

The same result shows as a **Graph**, a **Table**, a **Timeline**, a **Map** or an **Inventory**; changing from one to the other does not run the lens again. The table gives each relation with what it rests on: its source, its evidence, its certainty, and for one a model asserted, the model's name, its confidence and whether a person accepted it. Use the table with a screen reader or a keyboard.

- **Complete within what you may read** means that nothing you may read was cut off. It does not mean the archive has nothing more.
- **This result is partial** means that a limit was reached, and says which. Take fewer steps, follow fewer relations, or start from something narrower.
- Entities kept as context are marked "context" in the table, and drawn pale with a dashed edge in the picture.

The graph draws at most the 150 entities nearest the start. The table has them all.

The **Timeline** lists every date in the result as it is recorded, the earliest first, and marks those that are not certain. Entities with no date are listed below it.

The **Map** shows the places in the result that have coordinates, with how each thing is related to them. Places without coordinates, and entities related to no place, are listed below it. A result has places when its lens follows a relation to a place, or asks for one. The map's background comes from OpenStreetMap, which then sees the reader's internet address; the table below the map does not need it.

The **Inventory** lists only the units of description the lens selected, by reference code, with the record sets each is arranged in, to read or print. It is a selection, not an arrangement, and says so. Printing it keeps nothing in RelaRiC: if you issue one and want to keep it, add it as a record.

## Running it again

Each run is kept apart under **Your runs**. If the catalogue changed, a later run may find something else, and the earlier result stays as it was.

A result is checked each time you open it. If something in it was withdrawn, embargoed or deleted since, the page says the catalogue has changed and shows none of it. Run the lens again.

**About this result** gives its identifier and a checksum, and the manifest can be downloaded. That shows whether the kept result is intact. It is not a copy of the catalogue as it stood.

## As Linked Data

Beside the manifest, a result and a frozen result can be downloaded as Linked Data: **JSON-LD**, **Turtle** or **RDF/XML**. The file uses the lens terms of the OpenRiC specification (v0.64.0): the lens, its run and its result, which entities it selected and which it kept only as context, and each statement it followed with where it comes from (documented, inferred or unknown) and where people stand on it (accepted, disputed, not yet reviewed or rejected).

It holds addresses (IRIs) only, never a copy of a description, and the lens is not run again to make it. A statement the lens followed is reported, not asserted as fact, so an inferred or disputed relation stays marked as such. Being selected by a lens never makes a record part of a record set. The file is read under the same rights as the result: a frozen result shared with the public can be downloaded by anyone, and a withdrawn one cannot.

## Freezing a result to cite it

A result under **Your runs** is yours, and it goes when the lens goes. To cite one, open it and choose **Freeze this result to cite it**. Give it a title, say who made it as it should be cited (*Surname, Given name*), and choose who may see it. It then has an address of its own that stays, even when the lens is revised or deleted or the account is closed.

The page of a frozen result shows the graph and the table as before, and under **Cite this result** its citation. Download it for a reference manager as BibTeX, RIS, CSL-JSON or EndNote.

- **It does not change.** When the catalogue changes, a new run may find something else; the frozen result still holds what was found that day. To cite the newer answer, freeze the newer run.
- **It gives nobody a right to read.** It keeps identifiers, not descriptions. Each time it is opened it is checked against what that reader may read now. If something in it was embargoed or withdrawn since, its page says so and shows none of it. Its citation still works.
- **It is not a copy of the catalogue.** You can show that the kept result is intact, by its checksum. You cannot replay the lens over the catalogue as it stood, and the page says so.

**For the public.** On the page of a public lens, **What the public sees now** freezes the result as a visitor gets it. You need the permission to publish descriptions. A run of your own can also be shown to the public, if a visitor may read everything in it. Public ones are listed at `/discover/lenses`.

**Who may see it** can be widened later, never narrowed, because someone may have cited it. To take one back, choose **Withdraw the result** and say why. Its address then says that it was withdrawn, when and why, and shows neither its title nor anything in it. That cannot be undone. One that only you could see can simply be deleted.

**In a research project.** Give the frozen result's persistent IRI as the **Data** of an analysis result. The project's replication pack then holds the manifest, the rules of the lens, the checksum and the citation. One that you may not read, or that was withdrawn, is named as left out.

## Sharing

Only you see a new lens. On its page you can share it with everyone who has an account, or, if you may publish descriptions, with the public. People you share it with get its title and its rules. They see what they themselves may read, so two people can run the same lens and rightly get different results; no page says that something was left out.

Public lenses are listed at `/discover/lenses`, and run over published descriptions only. Visitors reach them from **Contextual lenses (CDKR)** on the catalogue's home page, which shows once there is a public lens, and from **Ways into the collection**. A catalogue search also shows, above its results, up to five public lenses whose titles hold every word searched for, so give a public lens a title in the words a visitor would use. A regular expression search and a search narrowed to one kind leave lenses out.

Once a lens is shared, anyone who may publish descriptions can revise it, take it back or delete it, so it does not depend on one person's account.

## Revising

Saving a change makes a new revision; earlier ones are kept. If someone else revised the lens while you had it open, yours is refused and you are asked to open it again.

## Exchanging a lens

**Download the definition (JSON)** on a lens you keep gives its rules as a file. Someone else, here or at another archive, imports it under **Lenses**, **Import a lens definition**: choose the file and a purpose. The file is checked like a new lens, and if it is not a lens or breaks a rule, it is refused with the reason.

If it passes, it opens in the lens form, filled in, and nothing is saved until you save it. Only the rules come across. Who kept it, its address and who it was shared with stay behind; once saved, it is yours and private. A lens made for another catalogue names starting points and places that are not here: those you may not read here are left out, the form says how many, and you choose others before saving.

## For administrators

**Admin, Settings, Lenses** lowers how many entities and relations one run may gather and how long it may take. The ceiling is 1,000 entities, 5,000 relations and 30 seconds, and a visitor always gets less: 300, 1,000 and 10.

**A test corpus.** For trying lenses out, `php artisan relaric:cdkr-fixture --password=...` loads the synthetic corpus S1 of the OpenRiC contextual discovery methodology: a made-up university archive in two catalogues, with the cases a lens must get right (two people of one name, a reorganised department, a changed place name, competing claims, a cycle, restricted units in the middle of a path, and a result frozen and then embargoed). It runs only on a database whose name ends in `_dev`, `_devtest`, `_test`, `_capacity` or `_cdkr`, never on a real one, and only once.
