---
title: Editing many units in a grid
category: Describing
order: 12
routes: records.grid, records.grid.bulk
---

# Editing many units in a grid

The grid shows units of description in rows and the fields you choose in columns, so you can correct a series of titles, identifiers or extents without opening each unit. It also makes bulk edits: find and replace in a field, set a field, rename by a pattern, and sort the units inside each unit by identifier.

## Opening a grid

There are three ways in:

- From a unit's page: **More**, **Edit in a grid** shows that unit and every unit inside it, in the order of the arrangement.
- From a search on **Archival descriptions**: **Edit these in a grid**, under the results, shows the units the search found.
- From the clipboard: **Edit its descriptions in a grid** shows the units on it.

A grid holds at most 500 units. For a larger fonds, open a grid on one series at a time.

Under **Columns and language** you choose the fields to show and the language of the texts. The identifier and the title are shown until you choose otherwise.

## Editing a cell

The grid works from the keyboard. Tab brings you into it; the arrow keys move from cell to cell, Home and End go to the start and end of a row, and Control with Home or End to the first and last cell. Enter or F2 opens a cell for editing (a double click does the same). In the cell, Enter saves, Shift and Enter starts a new line, and Escape leaves it as it was. On a unit's title in the first column, Enter opens that unit's page.

Each cell is saved on its own, through the same checks as the edit form: the change is recorded in the audit log and in the unit's version history, a changed text goes back to draft for review, and a unit cannot lose its title. A cell you may not change is shown greyed and does not open.

If someone else changed a cell after your grid was opened, your text is **not** saved. The cell turns yellow, shows what it reads now, and a message says so. Look at it and edit again if your change is still needed.

## Changing many at once

Under the grid, **Change many at once** works on every unit in the grid:

- **Find and replace in a field** replaces every occurrence of the text you give, as typed, in the field you choose.
- **Set a field** gives the field the same value in every unit.
- **Rename by a pattern** builds the field from a pattern: `{value}` is the field as it is, `{title}` the title, `{identifier}` the identifier and `{n}` the row number. For example, `{identifier} - {value}` puts each unit's identifier in front of its title.
- **Sort children by identifier** puts the units inside each unit of the grid in the order of their identifiers, with numbers in numeric order (RPC/2 before RPC/10).

**Preview** shows each value as it is now and as it would be. Nothing is saved until you choose **Make these changes**. Rows you may not change are marked and left alone, and so is any row someone edits between your preview and your choice. If one value is refused, such as an empty title, nothing of that bulk edit is saved.

## Undoing a bulk edit

**Recent bulk edits**, at the foot of the grid, lists the latest ones with who made them and when. **Undo** puts back each value the bulk edit changed, but only where it still reads what the bulk edit wrote: a value someone edited afterwards is kept as it is, and the message says how many were kept. An undo is itself recorded in the audit log and the version history, and a bulk edit can be undone once.

## Who may do what

The grid follows the same rights as the edit form. Reading a unit lets you see it in the grid. Changing a text needs the right to write descriptions in that language; changing an identifier or the order needs the right to change the unit.
