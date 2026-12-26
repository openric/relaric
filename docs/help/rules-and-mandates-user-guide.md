---
title: Rules and mandates
category: Describing
order: 45
routes: rules.*
---

# Rules and mandates

A **rule** is something that governs what people and bodies do: an act, an ordinance, a regulation, a policy, a standard. A **mandate** is a rule that gives a body or an office its authority, such as a society's constitution or the act that set up an archive. Each is an entity of its own in Records in Contexts, `rico:Rule` or `rico:Mandate`, so one rule is described once and linked to everything it touches.

They are under **Describe**, **Rules and mandates**, at `/rules`. The permissions for authority records govern them.

## Making one

**New rule or mandate** asks for a name, its type, its status (draft, in force, in force and amended, or repealed), its number, the dates it was in force, and its history. Choosing the type *Mandate* makes it a `rico:Mandate`.

**Add the legislation of our jurisdiction packs as mandates**, on the list of rules, makes a mandate for each act of the packs switched on in Settings: for South Africa the National Archives and Record Service of South Africa Act 43 of 1996, the Promotion of Access to Information Act 2 of 2000, the Protection of Personal Information Act 4 of 2013 and, with export permits, the National Heritage Resources Act 25 of 1999; for Zimbabwe the National Archives of Zimbabwe Act [Chapter 25:06] and the Cyber and Data Protection Act [Chapter 12:07]. Only the title is filled in: the dates in force, the text and whom each act authorises are yours to add. An act already there by name is not made twice.

## Linking it

The links are made on the rule's own page, once it exists:

- who **issued** it and who **enforces** it;
- the record that **carries its text**, such as the gazette that published it or the signed policy;
- the agents it **gives authority to**;
- what it **regulates**: a unit of description, an activity, an agent or an instantiation;
- the rules it **amends** or **replaced**.

Each link can carry its own dates and evidence, and it shows from both ends: the body's page names its mandate too.

An authority record's mandate (ISAAR(CPF) 5.2.6) is often typed as text. **Link a mandate (5.2.6)**, on the authority record's page, turns it into a link: choose an existing mandate, or name a new one, which starts from the first line of that text. The text stays as it is.

## Where it is used

- In the public catalogue, once it is published.
- In the relationship graph, and in the **Governance** lens, which follows a body to its mandates (see [Lenses](lenses-user-guide.md)).
- In the RiC-O exports, the API (`/api/ric/v1/rules`) and the SPARQL store. A RiC-O import brings rules in as well.

## What it does not do

A rule describes. It does not open or close a record, and it does not start a retention period. Access is set by a record's own rights and access restrictions, and retention by the disposal schedules in records management.

## Mandate type

A mandate can be given a **mandate type**, such as an act, a charter or a delegation, from your own vocabulary of mandate types (`rico:hasOrHadMandateType`). Another kind of rule has no mandate type.
