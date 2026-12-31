---
title: Finding duplicate descriptions
category: Describing
order: 70
staff: true
routes: duplicates.*
adapted_from: dedupe-user-guide.md
---

# Finding duplicate descriptions

Catalogues gather duplicates: the same item described in two accessions, a fonds imported twice during a migration, two units given the same reference code by mistake. The duplicates screen finds likely pairs and lets a person decide. Nothing is ever changed or merged without someone choosing it.

The screen is in the staff menu under **Reports**, **Duplicate descriptions** (`/duplicates`).

## Rules

A rule says how to look for duplicates. Each has a kind:

| Kind | What it finds |
|---|---|
| Similar titles | Titles that read alike, above the threshold you set |
| Same identifier | Units with the same identifier |
| Similar identifiers | Identifiers that differ only slightly |
| Same date and creator | Units with the same dates and the same creator |
| Same file | Units with a file of the same SHA-256 |

Give each rule a threshold between 0 and 1 where it uses one, switch it on or off, and limit it to one repository if you like.

## Previewing a change to the rules

A small change to a threshold can bring in hundreds of new pairs, or quietly stop finding the duplicates the team has been merging. So before saving a changed rule, or a new one, choose **Preview the change** instead of **Save** or **Add**. Nothing is saved. The preview runs the rules twice over the catalogue as it is now, once as they are and once with your change, and shows:

| Part | What it tells you |
|---|---|
| Pairs proposed | How many pairs the rules find now and would find with the change, how many would be found only with the change, and how many would no longer be found |
| Earlier decisions reproduced | Of the pairs someone confirmed or merged, how many the rules still find; of the pairs someone dismissed, how many the rules no longer find. Each is given for the rules now and with the change, so you can see whether the change agrees better or worse with what archivists decided |
| Decisions the change would no longer reproduce, or would now reproduce | Each such pair, linked, so you can look at it again |
| Found only with the change, No longer found with the change | Up to 50 of each, with their score and the rule that found them |

A decision whose pair can no longer be found by any rule, because one of its two units was merged away or deleted since, cannot be checked; the preview says how many there are and leaves them out of the counts.

If you like what you see, **Save the change** saves the rule exactly as previewed. **Leave it as it is** goes back without saving. The idea comes from FieldArchive, a RiC-O data-entry tool; none of its code is used.

## Looking for duplicates

**Look for duplicates now** runs every rule that is on across the catalogue and says how many pairs it found that were not found before. Each pair is listed with its score, the rule that found it, and why.

## Deciding

Open a pair to **Compare** the two side by side: title, identifier, level, repository, dates, extent and scope and content, with what they share picked out. Then decide:

- **Merge the other into it**: choose which one to keep. The units inside the other move under it, it is given its own copy of each of the other's digital copies, and the other's relations move across. The other is deprecated as merged, its IRI pointing to the one kept, so nothing that cited it breaks. Merging needs the right to change the one kept and to delete the other, and a unit declared a record cannot be merged away. Nor can one with an embargo, a classification, a redaction, a community label or permissions of its own: those do not pass to the other, so its contents would be open to more people. Keep that one, or settle the restriction first. What kept finding aids say of the other, and its condition reports, move too.
- **Confirm, merge later**: mark them as duplicates without merging yet.
- **Not duplicates**: say why they are different. The pair is not offered again.

Duplicate authority records have their own screen; see [Describing authority records](/help/article/actor-manage-user-guide).
