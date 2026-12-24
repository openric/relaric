---
title: The catalogue's assistant
category: AI assistance
order: 30
staff: true
routes: ask, discover.ask, ai.answers
adapted_from: ai-chatbot-user-guide.md
---

# The catalogue's assistant

The assistant answers questions about the collection in plain words, from the catalogue itself. It is there only once AI is switched on for the institution (see [AI and the log of inferences](ai-inference-provenance-user-guide.md)), and it is never the record: every answer is written by AI, says so, and names the descriptions it was written from, each a link you can follow and check.

## Two assistants

**Ask the assistant**, in the staff menu, answers from what the search finds that you may read, drafts included where your roles let you see them, and from RelaRiC's own help guides, so you may also ask how to do something ("how do I publish a fonds?").

**Ask the catalogue**, in the public catalogue, answers from published descriptions only. A draft, a closed unit or anything the public may not read is never a source. It appears only where the institution offers it: an administrator ticks **Offer it in the public catalogue** under the assistant in **Admin > AI**. Until then the address does not exist.

## How an answer is made

1. Personal information in the question is masked before anything leaves RelaRiC: an email address becomes `[REDACTED:email]`, and any run of nine or more digits (a telephone, identity, account or card number) becomes `[REDACTED:number]`. The question is kept masked too. Names, street addresses and shorter numbers are not masked, so the public page asks readers not to type personal details.
2. A question that tries to change the assistant, such as one telling it to ignore or show its instructions, or to pretend to be something else, is refused with a fixed answer and never reaches a model.
3. The question's words are searched for in the catalogue, and the best few descriptions found are made into short packs of their names, dates, properties and relations, as the Graph-Grounding profile gives them to any agent.
4. If nothing is found, no model is asked. The assistant says it could not find anything in the catalogue about that, and suggests other words.
5. Otherwise the masked question, the packs, the last few turns of the conversation and the institution's own instructions go to the AI gateway's chat model. The call is a receipt in the log of inferences, like every other AI call. The public assistant answers at most so many questions with the model a day, 200 unless an administrator sets another number under **Admin > AI** (0 stops it); after that it says so and points to the search.
6. The answer is checked for how far its words come from the sources. One that does not rest on them is shown with **Check this answer:** and the reason, so a reader knows to follow the links before relying on it.

The sources are listed under each answer, numbered as the answer cites them.

## Over a large collection

An assistant sees only a few records at a time, so in a large collection it says how much it has seen, and the catalogue itself, not the model, gives anything that has to be complete.

- **How many.** Under each answer: "From 6 of 312 matching records", with **See all of them in the search**, which opens the same search on the search page. The model is told the catalogue's count too, and asked to give it, not the number of its sources, when someone asks how many there are.
- **Passages, cited to their page.** For each record found, RelaRiC reads the transcripts of its pages that you may have (up to 200 pages a record) and gives the model the passages with the most of the question's words, each listed as its own source: "Concert programmes, page 2". A word counts by its first six letters, so *conducted* finds *Conductor*. Where no passage holds any of the words, the first passage is given.
- **Other and historical names.** When the question names an authority record, by its authorised name or any other name you may see (a parallel, other, historical or abbreviated form), RelaRiC searches for every one of its names as well. Under the answer: "Also searched as: Riverside Choral Society."
- **Relations, counted and dated.** Where the catalogue records relations of that authority record, every one you may read is counted by how it relates ("Creator of: 14"), with a timeline of their dates, earliest first, each line linked to the description it comes from. This list comes straight from the catalogue and is the same whatever the model writes. It is also given to the model as a source it can cite.

Nothing here changes what anyone may read: drafts, embargoes, classified records and withheld page text are left out exactly as they are everywhere else.

## When an answer is wrong

Under each answer is **Report this answer as wrong**, with room to say what is wrong. A flagged answer goes to **Flagged answers** in the staff menu, where anyone who may review proposals reads the question, the answer, its sources and the note, and records whether the answer was right or wrong. Three answers found wrong within 30 days raise an incident on the assistant in the AI register, by the nightly monitor (see [AI register and compliance](ai-compliance-user-guide.md)).

## Conversations

A reader's conversation lasts the browser session; **Start a new conversation** begins another. Conversations are deleted after the institution's retention period (90 days unless an administrator sets another in **Admin > AI**; the server's operator can change that default for institutions set up later with `AI_CHAT_RETENTION_DAYS`), every night by `php artisan relaric:chat:prune`. The log of inferences keeps only hashes of what was sent and what came back, never the words.

## What the assistant cannot do

It knows only what the catalogue's search finds for the question's words, a handful of descriptions at a time; it does not read the whole collection, the files of a unit or the pages of a scan. It does not change anything. It may be wrong, which is why it cites, says so, and can be stopped: an administrator who halts the assistant in the AI register takes both assistants away at once.
