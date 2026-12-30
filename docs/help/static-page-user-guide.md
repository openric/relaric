---
title: Static pages
category: Public site
order: 10
staff: true
routes: site.pages*
adapted_from: static-page-user-guide.md
---

# Static pages

A static page is a page of the public site that is not part of the catalogue: about the institution, its privacy notice, its terms of use, how to visit, how to donate. They are under **Public site**, **Static pages** (`/site/pages`), for anyone who may publish descriptions.

## Writing one

1. Choose **New page**, or one of the **pages most institutions need**: about, contact, the team, privacy, data protection laws (GDPR, POPIA and others), terms, cookies, copyright and data governance. Each of these opens with a text to start from. Fill in what stands in [square brackets], check that the rest is true of your institution, and have the pages about law read by someone who knows it. Nothing is public until you save.
2. Give its **address**: lower-case letters, digits and hyphens, such as `visiting-us`.
3. Give its **title** and write its **text** in Markdown: headings with `#`, lists with `-`, links as `[words](address)`.
4. Save.

The page is in the language you were working in. To translate it, give another language at the top of the page, such as `af`, and choose **Write in this language**: write its title and text there and save. **Written in** lists the languages it has.

## Where it appears

- The pages most institutions need are linked from the foot of every page once you save them. A page's **Place in the footer** is a number, the lowest first; clear it to take the page out.
- Every page is served at `/pages/` and its address, for you to link to from a landing page, an article or another page.

A visitor sees the page in their language where it has one, and in the language it was first written in otherwise.

## Safe to write

Any HTML typed into the text is stripped when the page is shown, so a page can never carry a script. Use Markdown for everything you need.

## Deleting

**Delete page** removes it in every language at once. Remember to remove any links to it.

## On a demonstration installation

An operator fills a demonstration's static pages and footer notice with `php artisan relaric:demo:pages`, run as the web server's user. It also adds machine translations of those pages, and of the institution's introduction, credits and footer text, in Spanish, French, Portuguese, German, Dutch, Korean and Indonesian, and in Afrikaans (written for review by Dr Johan Pieterse, 30 December 2026). It never writes over text a person has written or changed: a page that already has a language keeps it, and a page or text whose English differs from the one that was translated gets no translation. Take a new baseline afterwards (`bin/demo-snapshot`), or the next nightly reset removes them.
