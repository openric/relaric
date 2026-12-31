---
title: Ask the graph in words
category: AI assistance
order: 48
staff: true
routes: sparql-questions.*
---

# Ask the graph in words

SPARQL is the query language of the graph RelaRiC publishes in RiC-O. It is powerful, and few archivists write it. **Ask the graph** lets you ask a question in words, such as "Which record sets have a creator who was a magistrate?", and has a language model write the SPARQL for you. You read the query, correct it if it is wrong, and only then run it.

It is a Preview module, `sparql-questions`, off until an administrator turns it on (see Modules). It also needs AI switched on for the institution in AI settings, with a gateway key; and to run a query, the installation's SPARQL endpoint (`RELARIC_SPARQL_URL`). Every call to the model goes through the AHG AI gateway and is kept in the chained, signed log of inferences as **Writing SPARQL queries**, which also appears in the institution's AI register. It needs the right to create descriptions.

The page is in the staff menu under **Manage**, **Ask the graph** (`/sparql-questions`).

## Asking

1. Type your question and choose **Write the query**. The model is given your question, the classes and properties the published graph really holds, a few general examples, and the institution's own corrected queries, those sharing most words with your question first.
2. The query appears in a box you can edit. Nothing has been run yet. If the model wrote something the endpoint would refuse (an update, or a query that asks another endpoint with SERVICE), the page says so.
3. Read it. Correct it if it is wrong, then choose **Run the query**. The answer is shown as a table, the first 200 rows of it; an ASK query answers yes or no.

The query runs on the published graph only, the same one the public SPARQL endpoint answers from, so it never shows a draft or anything withheld from the public.

## How it learns from your corrections

When you change the query before running it, and **If I changed it, keep my correction as an example for later questions** is ticked, your corrected query is kept for the institution, with the question and what the model had first written. Later questions are given it as an example, so the model learns how your institution records things: which class you use for a series, which property carries a function, how you name places. A query run unchanged is not kept, as it teaches nothing new, and neither is anything the endpoint would refuse.

The institution's corrected queries are listed at the foot of the page, each with who corrected it and when, and what the model had written. **Forget this example** removes one that is wrong or out of date; later questions are no longer given it. Each institution's examples are its own.

The idea comes from FieldArchive, a RiC-O data-entry tool; none of its code is used.
