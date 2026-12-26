---
title: The audit log
category: Records management and workflow
order: 40
staff: true
routes: audit, history
adapted_from: audit-trail-user-guide.md
---

# The audit log

Every change in RelaRiC is written to the audit log: what was changed, from what to what, by whom, from where and when. So is every sign-in, and every refusal described below. The log cannot be edited or deleted, by anyone, through RelaRiC.

## Reading it

**Audit log** (`/audit`, for those who may view it) lists every change and sign-in in the institution, newest first, with the action, the record, who did it (or *the system*, for a scheduled job), their address, and the time in UTC.

## Refusals

A refusal changes nothing, so it would otherwise leave no trace. These are written to the log with the action **Refuse**:

- a publication a publish gate held, with the gate's message and rule;
- an import that refused units or the whole file. Every import run, refused or not, writes a row with its counts and a fingerprint (SHA-256) of its report, so the stored report can be shown to be unaltered;
- a proposal the API refused, with the reason and the API key, but not what was proposed.

A denied access or clearance request is in the log too, as a change of the request's status, with the reviewer and the reason. A refused read of a withheld record is deliberately not logged: a register of what researchers tried to see would itself be personal information.

A record's own **History** shows its changes alone, and **Versions** on a unit of description shows how it read at each one.

**Withdrawn** (`/withdrawn`, for the same people) is the register of everything deleted or merged: a description, authority record, repository, activity, place or rule. Each entry gives when it went, what it was and its persistent IRI, who withdrew it, the reason, and what replaces it. That IRI still answers, as withdrawn: the public sees the date, the reason and the successor, never who withdrew it. An entity the public never saw shows as *(never public)*, since the register keeps only what the public could see of it.

## Tamper evidence

Each row of the log is signed with the institution's audit key (Ed25519) and chained to the row before it, by a hash of that row. Altering, removing or inserting a row after the fact breaks the chain, and the break shows where it happened. Every release checks the chain after deploying, and `php artisan relaric:audit:verify` checks it at any time.

The audit key is kept outside the code, readable only by the web server; a restored server must keep the same key for the chain to verify.

## What it is for

The log answers the questions an archive is asked: who changed this description, when was this file added, who published this, who saw the audit log itself. It is the evidence behind RelaRiC's claim that its records are authentic.
