---
title: Relations between entities
category: Describing
order: 50
routes: relations.*
adapted_from: ric-user-guide.md
---

# Relations between entities

A relation joins two entities and says how: this person created that series, this series was accumulated by that body, this file concerns that place, this rule governed that activity. In RelaRiC every relation is typed by the RiC-O property it is, such as `rico:hasCreator` or `rico:isAssociatedWithPlace`, and can carry its own dates, evidence and record of who asserted it.

## Adding a relation

On the page of any entity, open its relations and choose **Add a relation**:

1. Choose the **relation type**. Each type joins particular kinds of entity: a creation relation joins a unit of description to an agent, a place relation joins one to a place. An activity's result (`rico:resultsOrResultedIn`) joins it to a unit of description, or to an instantiation: the photographs a digitisation or a survey made are what it resulted in, since photographing a record makes copies of it, not a record. The list offers only those that fit.
2. **Find the other entity** by name or identifier. If it does not exist yet, give its authorised name and RelaRiC makes it as a draft.
3. Add its dates, if the relation held only for a time, and a note.
4. Save.

The relation shows on both entities, read the right way from each: *created* on one, *was created by* on the other.

**A position and who held it.** A position, such as *Conductor, Riverside Choral Society*, is an agent of its own. To say who held it and when, open the person's page, choose **Add a relation**, choose **Position holding**, find the position, and give the dates. The export then shows it as a `rico:PositionHoldingRelation` with those dates (shortcut `rico:occupiesOrOccupied`). The body the position belongs to is joined to the position with **Position in a group**.

## Relation types

The relation types are a vocabulary. The bundled types map to RiC-O properties; an institution can add narrower types of its own, such as *is the godparent of* under a family relation, which are exported as the bundled type they narrow. See [Working with concepts](/help/article/term-taxonomy-user-guide).

## Evidence

A relation can name the unit of description that proves it or describes it, such as the letter that shows two people were partners (`rico:evidences`). Choose **Add evidence** on the relation, find the unit, and add it.

## Assertions

A relation is a claim, and claims can be disputed. Each relation keeps who asserted it and where it came from: a person's account, an import, or a model's proposal. Anyone with access may **assert or dispute** it, giving the basis; a reviewer accepts or rejects each assertion. A relation proposed by a machine is shown as proposed until someone accepts it, and never reaches the public before then.

A model's assertion also keeps the confidence the model gave it and, when RelaRiC asked the model itself, the receipt of that call in the log of inferences.

## Certainty in the export

A relation can carry a certainty: certain, probable or possible. In the RiC-O export a relation that is accepted and certain, or has no certainty given, is written as a plain property, such as `rico:hasCreator`, and on its own relation node. A relation that is disputed, probable or possible is written on its relation node only, with its certainty, so a query or reasoner that reads only plain properties does not take it as a fact. An import of RiC-O reads a relation from its node too, so it keeps its certainty when it moves.

## Described relation or direct property

RiC-O can say a relation two ways. A **direct property** is a plain link, such as `rico:hasCreator` from a series to the person who created it. A **described relation** is an entity of its own, an instance of a `rico:Relation` subclass such as `rico:CreationRelation`, which can carry the relation's dates, certainty, source, description, evidence and the agent's role.

RelaRiC keeps every relation as an entity, and by default writes it both ways when it says more than the link, and as the direct property only when it does not. Open a relation and look for **Written in RiC-O as** to see which, with the class and property its type uses. You can choose the form yourself:

- **Write it as its direct property** turns the relation into a plain link. If it holds anything the property cannot keep (dates, a certainty, a state, the agent's role, a source, a description, evidence, or the entity it took place in), a warning page names each one first, and nothing changes until you choose **Remove them and write it as its direct property**. Who asserted the relation is kept, and the audit log keeps every value removed. Only an accepted relation can be turned into a property: a disputed one, or one waiting for review, stays a described relation so that it is not read as fact.
- **Write it as a described relation** makes it its own node in the export again, even before anything more is said about it, so you can add dates, evidence or a source.

A relation written as its direct property that is later given a date, a certainty or evidence becomes a described relation again by itself, so nothing you add is left out of the export. A relation in RelaRiC always joins one entity to one other; where another system joins several agents in one relation, each pair is a relation of its own here. The idea comes from FieldArchive, a RiC-O data-entry tool; none of its code is used.

## Publishing

A relation has its own state, like every value. It reaches the public catalogue and the exports only once it is published, and only if both entities it joins are published too.
