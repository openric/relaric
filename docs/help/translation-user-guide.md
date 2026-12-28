---
title: Translating descriptions and the interface
category: AI assistance
order: 50
staff: true
routes: records.translate, records.translate.start, translation.*
adapted_from: translation-user-guide.md
---

# Translating descriptions and the interface

## Translating a description

**Translate with AI**, on a unit of description, opens a page to translate it with the AI gateway's translation model (NLLB-200). It is for anyone who may change or translate the description, once AI is on for the institution (see [AI and the log of inferences](ai-inference-provenance-user-guide.md)).

- **From**: a language the unit is described in.
- **Into**: one of 21 languages:
  - South Africa's eleven official languages;
  - Northern Ndebele and chiShona;
  - Dutch, French, German, Spanish, Portuguese, Swahili, Arabic and Italian.
- **Elements**: any text element of ISAD(G) that has text in the language translated from. Those the institution chose on the AI page are ticked; otherwise the title and scope and content are.

Each element is translated on its own, in the background. Each translation waits in the **proposals queue** as the element in the other language, with the model that made it and a link to its receipt. Accept it, correct it first, or reject it. Accepting it writes the element as a translation: the original stays, and the unit then has the element in both languages.

An element that already has a value in the language translated into is left alone, as is a translation already waiting. Nothing is overwritten without review.

## The interface in the institution's own words

**Interface wording**, at `/interface-strings`, lists every string of RelaRiC's interface in each language it offers. Each shows RelaRiC's wording and the institution's own, if it has given one. Find strings by what they contain, or show only those not yet translated.

- Anyone who may translate **proposes** a wording. It waits under **Changes waiting** for whoever administers the institution, who accepts or rejects it.
- Whoever administers the institution may also **save** a wording at once.
- **Leave a wording empty** to go back to RelaRiC's.
- **History** shows every change to a string: from what, to what, by whom and whether it was accepted.
- **Machine suggestion**, when AI is on, asks the gateway to translate the English string into the language shown. The suggestion appears on the page, to use or not.

The institution's wording is shown only to its own staff and on its own public catalogue. Another institution on the same installation keeps RelaRiC's wording, or its own.

## Reviewing the machine translations

French, German, Dutch, Spanish and Portuguese were translated by machine in RelaRiC 1.8.0 (the Portuguese of Brazil, added in 1.10.15, is made from the Portuguese of Portugal with the Brazilian words and archival terms), where neither the ICA's own terms nor AtoM's translators had a wording. Those strings have not been read by a native speaker, and RelaRiC says so:

- under **Settings**, Interface languages, each such language shows *partly by machine, not reviewed* until every one of its machine strings is reviewed here;
- on **Interface wording**, choose the language and tick **Machine translations not yet reviewed**. The page says how many are left, and each string is marked *Machine translation, not reviewed*.

For each string, a reader who knows the language either chooses **Correct as it stands**, or writes a better wording and chooses **Save** (an administrator) or **Propose** (a translator, whose wording waits for the administrator, as any change does). Both are kept, with who made them, and both are in the audit trail. A confirmed string is marked *Machine translation, confirmed*. If RelaRiC later ships a different wording for a confirmed string, it counts as unreviewed again.

The review belongs to the institution, as its wording does: another institution on the same RelaRiC sees its own count. **Download the review** gives the institution's corrections and confirmations for the language as a file. Send it to the RelaRiC project (github.com/openric/relaric), so the corrections go into RelaRiC's own translation and reach every institution with a release.

## Drafts and interface strings

- **Drafts.** Machine translations are proposals, so they are reviewed in the same queue as every other proposal and each names its receipt.
- **Interface strings.** Each institution sets its own.
