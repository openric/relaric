# Screen reader test of the OpenRiC Workspace

Check 5 of the [V1.0 plan](../plans/2026-12-15-v1.0.md). The automated checks (axe-core, the keyboard walk, reflow) find about a third of accessibility problems. This test asks a person to do the main tasks with a screen reader and to say where they got stuck. It takes about an hour and a half.

## Who and with what

Best done by someone who uses a screen reader every day. Someone who does not can still do it, but should say so on the record sheet, as their results weigh less.

Use one of these, and write down which, with its version:

- NVDA with Firefox or Chrome on Windows (the most common pairing);
- JAWS with Chrome or Edge on Windows;
- VoiceOver with Safari on a Mac, or on an iPhone.

A second person may sit with the tester to take notes, but should not help with the tasks. Where the tester needs help, that is a finding: note it and go on.

## The site

Use the demonstration at **https://workspace.openric.org**. It holds synthetic records only and is put back as it was every night at 02:00 (South African time), so nothing done in the test can harm it. The sign-in page shows the demonstration account and its password; that account is an administrator.

## How to record each task

For each task write one of:

- **Done**: done alone, without guessing;
- **Done with trouble**: done, but something was unclear, missing or not announced, or took several tries;
- **Not done**: could not be done without help.

For anything other than **Done**, write what the screen reader said (or did not say) and where. Short notes are enough, for example "the Save button read as 'button' with no name" or "after saving, nothing said it was saved".

## Part 1: the public catalogue (about 30 minutes)

Start signed out, at https://workspace.openric.org/discover.

1. **Find your way around the home page.** Use the screen reader's list of headings and of landmarks. Is there one main heading? Are the menu, the main content and the foot of the page found as landmarks? Is there a link to skip to the content, and does it work?
2. **Search.** Find the search box, search for `minutes`, and listen to the results. Is the number of results announced or easy to find? Can you tell one result from the next and what each is?
3. **Open a record.** Open one of the results. Can you find its title, its dates, its level (fonds, series, file, item) and its description? Are the field names read with their values?
4. **Move in the hierarchy.** From the record, go up to the unit it belongs to, and then down to another unit inside that one. Is it clear where you are in the hierarchy?
5. **A record with a scan.** Search for `image 01` and open the record of that name, which has a scan. Is the image described? Can you reach the viewer's controls (zoom, next page), and are they named?
6. **A person or organisation.** From a record, open the creator or another person or body linked to it. Can you tell who or what it is and how it is linked to the record?
7. **Ways in.** Use the main menu to find the other ways into the catalogue (by place, by subject, by date and so on). Open one and use it.
8. **The accessibility statement.** Find it from the foot of the page. Find how to report a barrier.
9. **Language and theme.** At the foot of the page, change the language to Afrikaans and back, and change the theme to Dark and back. Is the language of the page announced as changed (the screen reader's voice may switch)? Is the choice announced?

## Part 2: staff work (about 45 minutes)

10. **Sign in.** Go to https://workspace.openric.org/sign-in and sign in with the demonstration account shown there. Then sign in once more with a wrong password on purpose first: is the error announced, and does it say what is wrong?
11. **The dashboard and the menu.** Find the main menu. Its groups (Describe, Storage, Import and export, Manage) open submenus. Can you open them, move through them and close them? Is it announced when a group is open?
12. **Find a record as staff.** Use the staff search to find a record and open it.
13. **Change a record.** Open its form, change its scope and content, and save. Is each field's name read, with its hint? Is it announced that the record was saved?
14. **A mistake on a form.** Open the form again, empty the title, and save. Is the error announced, and can you get from the message to the field?
15. **Add a unit.** On a series or file, use **Add a unit inside** to make a new unit with a title and a level, and save it. Choosing the level from its list: is the list announced and easy to use?
16. **Publish.** Publish the new unit. Is it clear whether it is published, and is the change announced?
17. **Move a unit.** Move the new unit under another parent with **Move** (not by dragging). Is the choice of parent usable, and is the result announced?
18. **Upload a file.** On the new unit, upload a small file (any picture or PDF). The file dialog is the computer's own; note only what happens on the Workspace's page before and after it. Is it announced when the upload has finished, or failed?
19. **Explore the graph.** From the menu, open **Explore the graph** and build a question by choosing a kind of thing and a link (for example, records created by a person). Are the choices announced, and can the answer be read?
20. **Sign out.** Is it clear that you are signed out?

## Part 3: overall (about 10 minutes)

Ask the tester, and write down the answers in their words:

- Which task was the hardest, and why?
- Was anything announced too often, or too much, so that it got in the way?
- Would they be able to do their own work, as an archivist or as a researcher, with this?
- Anything else?

## Record sheet

| Tester | Screen reader and version | Browser and version | Computer or phone | Uses a screen reader daily? | Date |
|---|---|---|---|---|---|
| | | | | | |

| Task | Result | What was heard or missing, and where |
|---|---|---|
| 1 Home page | | |
| 2 Search | | |
| 3 Open a record | | |
| 4 Hierarchy | | |
| 5 Scan | | |
| 6 Person or organisation | | |
| 7 Ways in | | |
| 8 Accessibility statement | | |
| 9 Language and theme | | |
| 10 Sign in | | |
| 11 Menu | | |
| 12 Staff search | | |
| 13 Change a record | | |
| 14 A mistake on a form | | |
| 15 Add a unit | | |
| 16 Publish | | |
| 17 Move | | |
| 18 Upload | | |
| 19 Explore the graph | | |
| 20 Sign out | | |

## Afterwards

Send the record sheet to Dr Johan Pieterse. Each **Not done** is fixed before V1.0 or named in the release notes and the accessibility statement as a known limitation; each **Done with trouble** is weighed the same way. The result is recorded in the V1.0 plan, and the accessibility help and statement are changed to say that a person using a screen reader has reviewed the Workspace, with when, and with which screen reader.
