---
title: Searching across languages and reading in your own
category: AI assistance
order: 45
adapted_from: cross-language-search-and-reviewed-translations-user-guide.md
---

# Searching across languages and reading in your own

An archive in South Africa may hold descriptions in English, Afrikaans, isiZulu and other languages side by side. Someone who searches in English would normally find only the English ones. RelaRiC can translate the search, and the descriptions, through the institution's AI gateway, so a reader finds and reads what is there whatever language it was written in.

All of it is a Preview module, `cross-language`, off until an administrator turns it on (see Modules). It also needs AI switched on for the institution in AI settings, with a gateway key. While either is off, nothing below is shown and nothing is sent.

## Searching in other languages too

Tick **In other languages too** beside the search box, on the staff search page or in the public catalogue. RelaRiC then translates your search into the languages the institution's descriptions are mostly written in (up to three, other than your own), and searches for every form at once.

The results page says what was searched: "Also searched in Afrikaans, by machine translation: brug", for example. A result that only a translation found carries the line **Found through a machine translation of the search**, so you can tell it from one that holds your own words. Your search is taken to be in the interface's language.

A translation is kept for a day, so turning the page or choosing a filter does not ask the gateway again.

## Read in your language

A unit of description has a **Read in your language** link, on its staff page and on its public page. It translates the title and the scope and content into the language you choose, from the language the description is written in.

The page is labelled **Machine translation**. It says which language it was translated from and that the archive has not checked it: the description as written stays the authority. Nothing is stored. The translation uses only what you may already read, so a field that is withheld or redacted from you is never sent to the gateway.

Staff who may translate see **Translate with AI for review**, which takes them to the translation that is kept: each element is translated and waits in the review queue, and once accepted it becomes the description's value in that language (see Translating a description).

## Names are not translated

Before any text goes to the translator, the names of the people, organisations and places the description is related to, and any title in quotation marks, are set aside and put back afterwards exactly as written. "Anna Botha" stays "Anna Botha" and "Port Elizabeth" is not turned into something else. In a search, the words that are exactly the name of one of the institution's agents or places are kept as written, and the results page lists them.

If the translator drops one of these names, the page says so beside the field, so you can compare it with the original.

## When a translation cannot be done

RelaRiC says so plainly and does not fall back to English. "Translation from English to Japanese is not available: the AI gateway does not translate Japanese" means the gateway has no model for that language. A refusal from the gateway, the monthly AI limit being reached, or AI being off for the institution are each shown in the same place.

## Translation coverage

Staff who may translate or edit descriptions find **Translation coverage** in the staff menu. It lists each language the institution's units of description have text in (a title or another field), how many units, how many machine translations wait in the review queue, how many were accepted, and whether the AI gateway translates that language. A language the gateway does not translate is still searched in its own words.

## For administrators

Read in your language is limited to 10 requests a minute from one address on the public catalogue, and 20 for a signed-in account, so a crawler cannot spend the institution's AI allowance. Every call is recorded in the AI inference log like any other, with the field it translated. The languages the gateway translates are listed in `workspace.ai.translation_targets`.
