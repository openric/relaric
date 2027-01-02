---
title: Settings
category: Administration
order: 30
staff: true
routes: settings.*
adapted_from: settings-user-guide.md
---

# Settings

**Settings** (under **Admin**, `/settings`) holds what an institution says about itself and how RelaRiC behaves for it. It needs the right to administer the institution.

## The institution

- **Name of the institution**, and the **text in the header** of every page.
- **Logo**: PNG, JPEG or WebP, at most 1 MB, shown in the header of the public catalogue. **Remove the logo** takes it away.

## The public catalogue

- Its **heading**: by default *The catalogue of* and the institution's name.
- Its **introduction**, shown under the heading on the catalogue's home: an empty line starts a new paragraph, and a web address becomes a link.
- Whether to **show the counts** of what is published under the introduction.
- **Credits for data reused from others**, shown at the foot of the home page.

**In other languages.** Under **These texts in other languages**, the heading, the introduction, the credits and the footer text can each be written again for every interface language the institution offers. A visitor who chooses that language sees that version; where it is empty, they see the text as written above. Each language is folded away until you open it by its name, so the page stays short however many languages are offered. The static pages are translated on their own pages, under **Public site**, **Static pages**.

For a home page of your own design, make a landing page the default; see [Landing pages](/help/article/landing-page-user-guide).

## Languages

**Interface languages** are the languages people may choose for the screens of RelaRiC and the public catalogue. The main Settings page only names those offered; choose them under **Choose the interface languages**, a screen of their own (from 31 December 2026, when the list of languages had grown long). There the offered languages are listed in the order of the language menu, each with how much of the interface it covers: **Move up** and **Move down** change the order, **Remove** stops offering one, and **Add a language** offers another of those RelaRiC has a translation for. Each change is saved at once and recorded in the audit log. English is always offered and comes first; a string with no translation in a language is shown in English. Saving the main Settings form no longer touches the languages. English, Afrikaans, Dutch, French, German, Greek, Indonesian, Portuguese and Spanish are whole; all but English and Afrikaans were translated by machine, with the ICA's and AtoM's own terms and the RIC-01 course terms where they exist, and have not been read by a native speaker. The others came from the translations AtoM and Heratio already had, which cover only the words they share with RelaRiC.

**Arabic** (from 1 January 2027) is shown right to left: the menus, fields and areas open from the right, while code, web addresses and RiC terms stay left to right. All but eight of its interface strings are translated: a fifth by people (AtoM's and Heratio's Arabic) and the rest by machine, which an Arabic-speaking archivist has not yet read. An English title or any string not yet translated keeps its own word order.

In every language the image viewer's adjust panel (brightness, contrast, greyscale, invert, threshold) and the graph explorer's builder follow the interface language. Definitions from the bundled vocabularies, such as the help under a field or the meaning of an availability, are written in English only so far: on a screen in another language they are shown in English and marked as English, so a screen reader reads them as English.

Several interface languages were filled in part by a model and checked automatically for English left on screen and for words in the wrong script, but not yet read by a person. Korean, Indonesian and Greek are among them. Report a wrong word to your RelaRiC administrator.

Each person's own choice is kept with their account, under **Profile**, **Your language**: RelaRiC opens in it whenever they sign in, on any device.

## Currency

The **currency** stands ready wherever an amount is given: valuations, purchases, vendors, funding and reproductions. Another can be chosen for any one amount. Until the institution chooses its currency, each amount has to be given one. Amounts already kept stay in the currency they were given in.

## Images

**Watermark on the reference copies of images**: a text or image watermark, its position and opacity, put on the reference copies the public sees. The master is never watermarked, nor is a thumbnail. Changing it marks the reference copies to be made again.

## Users

Whether visitors may **ask for an account**, each request approved or rejected by an administrator under **Users**.

## Jurisdiction packs

**Jurisdiction packs** are the work a national archive or heritage law asks of the institution: South Africa's National Archives (NARSSA) and the South African Heritage Resources Agency, Zimbabwe's National Archives (NAZ), National Museums and Monuments (NMMZ) and the Cyber and Data Protection Act. A pack switched on adds its screens to the menus; switched off, it leaves them, and what it holds is kept.

## Other settings

Settings with screens of their own: **Sign-in settings** (single sign-on and two-factor sign-in), **Accession settings**, **Email**, **Webhooks**, **Federation**, **Archivematica** and the **Preservation** rules. A webhook's address, like a federation peer's and a sign-in provider's, must be a public one; it is checked each time, and no redirect from it is followed.
