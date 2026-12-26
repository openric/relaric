# ADR 0031: refusals in the audit log

- Status: accepted
- Date: 2026-12-26
- Deciders: Dr Johan Pieterse
- Extends: ADR 0004 (the tamper-evident audit log)

## Context

The audit log records changes. Every row is chained and signed, and written in the same transaction as the change it records (ADR 0004). A refusal usually changes nothing, so until now most refusals left no row:

- a publication held by a publish gate left only a message on screen; the override was audited, the refusal it overrode was not;
- units an import refused were listed in the report stored on the import, outside the signed chain, and the import itself was not audited;
- a proposal the API refused as malformed was rolled back whole and left only the 400 response.

Refusals that did leave a row (an access or clearance request denied, a proposal rejected by a reviewer) appear as an update with a status change, which is correct but has to be known to be found.

An archive has to be able to show what it declined to do as well as what it did. The person refused is the one most likely to question the outcome.

## Decision

1. **A `refuse` audit action.** The audit-action vocabulary gains the concept `refuse`, loaded into existing databases by migration `2026_12_26_000100`.
2. **Publish gates.** When a gate holds a publication, a signed `refuse` row records the gate messages and the ids of the rules that failed, with the record as subject.
3. **Imports.** Every import run stores its report together with a signed row in the same transaction: the counts, whether it was committed, and the SHA-256 of the report in canonical JSON (RFC 8785, `JcsEncoder`). The hash is computed over the canonical form so that it still matches after PostgreSQL stores the report as jsonb, which reorders keys. A run that refused any unit, or the whole file, is recorded as `refuse`; any other run as `update`.
4. **Proposal API.** A payload refused with a `ProposalException` writes a signed `refuse` row with the reason and the API key, with the record as subject. The payload is not kept: it may hold personal information, and the reason says what was wrong with it.
5. **Refused reads are not recorded, deliberately.** A read refused because a record is withheld or restricted (`ReadScope`, a 403 or 404) writes no row. Logging every refused read would build a register of what researchers tried to see, which is itself personal information, and would sit badly with POPIA's minimality. A withheld record must also not reveal that it exists, and a log of attempts would be a second place where it could. The access and clearance request workflows already record each request and its outcome with a reason, which is where a researcher who wants access goes.

## Consequences

The log grows by one row per import run and per refusal, which is small beside the rows the Audited trait writes. Searching the log for the `refuse` action now finds held publications, refused imports and refused proposals; denied access and clearance requests are still found by their status. Revisit point 5 if a jurisdiction the Workspace serves requires refused reads to be logged, and then as a setting, off by default.
