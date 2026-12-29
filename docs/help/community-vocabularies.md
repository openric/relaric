---
title: Community vocabularies
category: Describing
order: 46
staff: true
routes: vocabularies.community, vocabularies.community.*, vocabularies.proposals.*, concepts.label-condition
adapted_from: community-vocabularies (heratio#1854)
---

# Community vocabularies

From 2.0.0. Subject headings should not impose one way of naming things. A community vocabulary holds a community's own terms, in its own languages, beside the standard headings, under the community's own rules. Its terms are ordinary concepts, so they index descriptions, appear in search and browse, and go out in the SKOS export like any other.

## Making a vocabulary a community's

Open the vocabulary under **Taxonomies** and choose **Community**. An archivist who may change vocabularies picks the community from the authority records, and can name a custodian (an account that speaks for the community on its vocabulary), a contact and the languages the community names things in, as BCP 47 tags such as `zu xh`. Choose **None** to make it an ordinary vocabulary again.

Add the community's people under **Members**, each as a **community member** or a **community custodian**. Members need an account on this installation, but no other permission.

## Linking to the standard headings

On a community term's page, add a match to the standard heading under **Matches in other vocabularies**, giving the heading's IRI. An **exact** or **close** match makes the two terms lead to the same records, whichever way round the match was made: a reader exploring the theme by the heading also finds the records described with the community term, and the other way round, and a search for either name is widened with the other. Broader, narrower and related matches are kept and exported, but do not widen what is found.

## Labels the community keeps to itself

A label in one language, with that language's notes, or a single alternative label, can carry an access condition: restricted, sacred or secret, gendered, seasonal or community voice. Open **Who may see this label and its notes** under the label on the term's page. A label under one of these conditions shows only to the vocabulary's members and custodian and to staff who may change vocabularies. Everyone else, the public included, sees the term by its other labels, on the record pages, in the catalogue and in the SKOS export, and a search is never widened with it. To withhold the whole term, and every description that uses it, set a community protocol on the term instead (see [Working with concepts](/help/article/term-taxonomy-user-guide)).

## Proposals and review

Members propose from the **Community** page: a new term, a further label, a scope note or a mapping to another vocabulary. A proposal is not part of the vocabulary until it is approved. The custodian, or an archivist who may change vocabularies, approves or rejects each one; a rejection needs a reason. Every proposal stays listed with who made it, who decided it, when and why. A pending proposal is seen only by whoever made it and by those who decide.

A first label in a language becomes the term's preferred label in that language; a further one becomes an alternative label. A note is added to an existing label, so approve a label in a language before a note in it.
