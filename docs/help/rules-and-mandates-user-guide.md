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

## Linking it

The links are made on the rule's own page, once it exists:

- who **issued** it and who **enforces** it;
- the record that **carries its text**, such as the gazette that published it or the signed policy;
- the agents it **gives authority to**;
- what it **regulates**: a unit of description, an activity, an agent or an instantiation;
- the rules it **amends** or **replaced**.

Each link can carry its own dates and evidence, and it shows from both ends: the body's page names its mandate too.

## Where it is used

- In the public catalogue, once it is published.
- In the relationship graph, and in the **Governance** lens, which follows a body to its mandates (see [Lenses](lenses-user-guide.md)).
- In the RiC-O exports, the API (`/api/ric/v1/rules`) and the SPARQL store. A RiC-O import brings rules in as well.

## What it does not do

A rule describes. It does not open or close a record, and it does not start a retention period. Access is set by a record's own rights and access restrictions, and retention by the disposal schedules in records management.

## Mandate type

A mandate can be given a **mandate type**, such as an act, a charter or a delegation, from your own vocabulary of mandate types (`rico:hasOrHadMandateType`). Another kind of rule has no mandate type.
