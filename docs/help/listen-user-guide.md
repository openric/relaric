---
title: Listen to descriptions and transcriptions
category: AI assistance
order: 47
adapted_from: listen-text-to-speech.md
---

# Listen to descriptions and transcriptions

A unit of description can be read aloud. It is meant for people who cannot read the script a record is written in, or cannot read it well, and for people with a visual impairment. The speech comes from a neural voice through the institution's AI gateway, one voice for each language, and the player says plainly that the voice is a machine voice: computer-generated speech, not a recording of a person.

It is a Preview module, `listen`, off until an administrator turns it on (see Modules). It also needs AI switched on for the institution in AI settings, with a gateway key. While either is off, the player is not shown and nothing is sent.

Two things can be read:

- **The description** - the title, the dates, the scope and content, and the conditions governing access, in the language you choose from the unit's languages (a stored, reviewed translation counts as one of them).
- **The transcription** - the transcripts of the unit's instantiations, page by page, each in its own language, where you may have the instantiation's reference copy.

## Using the player

Choose **Listen to this record** on the unit's page, staff or public. The panel that opens has:

| Control | What it does |
| --- | --- |
| Read | Description or Transcription |
| Language | The language of the description. A transcription is read in its own language. |
| Page | Which transcription page to read, when there is more than one |
| Speed | 0.75x, 1x, 1.25x or 1.5x, changed while it plays |
| Play / Pause | Starts, pauses and resumes reading |
| Previous / Next passage | Moves back or forward one passage |
| Stop | Stops and goes back to the start |

: Listen player controls

The text being read is shown under the controls, and the passage being read is highlighted. Every control works from the keyboard with Tab, Enter and Space, and each has a label for screen readers. With the focus inside the player, **K** plays or pauses, **J** goes back a passage and **L** goes forward. Status changes are announced to screen readers.

If a language has no voice yet, the player says "No voice is set up for (language) yet, so this text cannot be read aloud." It never reads text in a voice made for another language. A title not written in the chosen language is left out rather than read in another language's words; dates are read as numbers in any language but English.

## What is read, and what is not

The player reads only what you may see on the page. The text is put together on the server, under the same rules as the page:

- the public hears only published values of a published unit, and staff hear drafts only where they may see them;
- a field redacted for you is read as it is shown, redacted;
- a transcript is read only where you may have the instantiation's reference copy, so a community protocol, an embargo, a security classification, waiting privacy screening, or an "on request" copy keeps it silent.

## Setting up voices (administrators)

Go to **AI settings > Listen voices**. The page lists every language that has description text in the institution. For each, enter the name of the gateway voice that reads it, for example a Setswana voice for `tn`. Use the **Another language** row for a language not listed yet. Clear a voice to remove it, or untick **Active** to switch it off for a while. A voice for a base language, such as `tn`, also reads its regional forms, such as `tn_ZA`, unless those have their own.

Each passage is made once and kept, so a passage read before is not sent to the gateway again. Each call that is made leaves a receipt in the chain of AI inferences; the audio itself is never logged. Each reader can fetch about two passages a second at most.
