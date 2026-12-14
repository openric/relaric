---
title: Condition reports
category: Describing
order: 56
routes: records.condition*|condition.*
---

# Condition reports

A condition report records one examination of a record: who looked at it, on what day, how sound it was, what damage was found and what should be done. Reports are kept, so that the next person can see whether a volume is getting worse.

Condition reports are for staff who may change the description. They are never shown to the public and are not in any export, because they say where a record is weak. To tell readers something about its condition, write it under physical characteristics in the description.

## Make a report

Open the unit of description and, under **Condition**, choose **Make a condition report**. Fill in:

- the date it was examined and who examined it, who need not have an account;
- why: a routine check, its arrival, a move, digitisation, an incident and so on;
- what was examined: the unit as a whole, or one of its instantiations, such as the microfilm of a register;
- its overall condition, from excellent to unacceptable, and how soon it needs treatment;
- when it should be checked again;
- what was found, the treatment recommended, and advice on climate, handling, display and storage.

Choose **Keep the report**. You can then add to it:

- **Damage found**: the kind of damage, how bad it is, where on the object, how large, and whether it needs treatment. Add one for each.
- **Photographs**: JPEG, PNG, WebP or TIFF, with a line on what each shows. The line is also read out to people who cannot see the picture. A TIFF is kept and can be downloaded, but browsers do not show it.

## When it is examined again

Make another report. Do not change the earlier one: the two together show what changed. **Correct the report** is for a mistake, and the audit log keeps what the report said before. **Remove the report** is only for one made by mistake.

When two duplicate units are merged, the reports of both stay with the unit that is kept.

## What is due, and what is at risk

**Condition checks**, under Reports in the menu, lists the units and carriers whose next check is due, overdue first. Set how many days ahead to look. Choose **At risk** for those last found in poor or unacceptable condition. Both lists use only the last report on each unit and each carrier, and show only what you may change.

## In RiC

An examination is a `rico:Activity` that affected the record or the instantiation. RiC-O has no term for a grade or a kind of damage, so those fields say "not in RiC-O".
