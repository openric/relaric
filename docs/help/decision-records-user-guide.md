---
title: Decision records
category: Records management and workflow
order: 60
staff: true
routes: decisions.*, api.decisions.*
adapted_from: decision records (heratio#1851)
---

# Decision records

Some public bodies run systems that screen, approve or refuse: licence applications, grants, benefits, permits. Each of those decisions is a record, and the person it concerns may later ask how it was made. RelaRiC keeps those records as they happen. The deciding system posts each request when it is received and each decision when it is made; RelaRiC classifies the outcome, chains and signs a receipt for it, and keeps it under a disposal authority like any other record.

The module is called `decisions` and is off until an administrator names it in `RELARIC_MODULES`. The screens are for accounts that may delete descriptions, the same people who work retention and disposal.

## Registering a decision system

Open **Decision records** and then **Decision systems**. For each system give the code it will post with, its name, the body that operates it, the authority it acts under (the act, regulation or delegation), the number of days it is allowed to decide in, and the disposal class its records fall under. Without a disposal class the records are kept until one is set.

The system posts with an API key of this institution that carries the write scope. To make sure no other system can post in its name, choose that key under **Only this API key may post for it**.

## What the system posts

Two calls, both JSON, both answered with the signed receipt:

- `POST /api/ric/v1/decision-records/requests` when a request is received: the system code, the request reference, the person's reference and, if known, when it was received. Posting the same request again does no harm; the answer says it was already recorded.
- `POST /api/ric/v1/decision-records/decisions` when it is decided: the outcome, the inputs (with a SHA-256 hash and a pointer for any large document, never the document itself), the rule-set, model and configuration versions, the steps the system took, whether a person took part and in what role, and the reasons sent to the person.

The outcome must be one of the classes in the decision outcome vocabulary: approved, approved in part, refused or referred to a person (decided on the merits); system failure (the system broke); not decided or withdrawn. An outcome outside those is refused with 422 and nothing is kept, because an unclassified decision cannot be reported on. A decision with no person involved must say so in a statement; a second decision for the same request is refused.

`GET /api/ric/v1/decision-records/requests/{system}/{reference}` returns what is held for one request, with a read-scope key.

## Requests and reports

**Requests and reports** shows the totals, decisions by outcome month by month with the failure rate, decisions with no human step, and the requests not decided within the period allowed. Filter the list by system, outcome or person.

**Check the chain of receipts** recomputes every hash and checks every signature. The same check runs from the command line with `php artisan relaric:decisions:verify`.

## Review bundles

When a person asks how a decision about them was made, or a court or ombud asks, open the request and choose **Download the review bundle**, or give the person's reference under **Review bundle for one person** for all their requests. The zip holds, for each request, the request, the decision record as captured, its receipts, its RiC-O with PROV-O description and a plain-language summary, with the public key and a small verifier. Whoever receives it runs `php verify.php` in the unpacked folder, without RelaRiC and without a network, and sees `RESULT: VERIFIED` only if nothing has been changed since the receipts were signed.

## Legal holds and disposal

A legal hold stops disposal whatever the disposal class says. Hold one request from its own page, or every request of a person or of a system under **Legal holds**. Release a hold with the reason it ends.

Once the retention period has run out and no hold covers it, a record's content can be disposed of from its request page, with a reason. The content is removed; its hash stays in the signed chain and a disposal receipt is added, so the bundle still shows that the record existed and when and why it went.

## Handover to the archive

**Handover to the archive** turns the requests of one system received in a period into one accession, with its source, custodial history, rights and preservation requirements. Requests already handed over are left out.

## Linked data

Each decision record has a RiC-O with PROV-O description (**RiC-O with PROV-O** on the request page), checked against the decision record shapes. Its own terms use the namespace `https://heratio.org/ns/decision#`, the same as Heratio's, so both products describe decisions alike.
