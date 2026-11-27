# Outstanding Technical Decisions and Risks

## Approved policies requiring technical specification

### D-05.1

- Approved metadata-correction policy must be retained.
- Technical specification remains required for the exact allowed fields, payload format, effective/reporting value behavior, reference uniqueness, date handling, authorization, audit, and evidence.
- Do not reopen the approved metadata-correction policy decision.

### D-05.2

- Approved financial-adjustment policy must be retained.
- Three technical specifications remain unresolved:
  1. Exact partial-return monetary allocation.
  2. Reversal and compensating-adjustment linkage and remaining reversible amount.
  3. Universal financial concurrency and locking protocol with executable tests.
- The implementation must also cover approved categories, signed TZS adjustments,
  negative-adjustment bounds, written reasons, evidence, independent approval,
  immutable requests, atomic/idempotent posting, pending-return reservations,
  and posted-return conflicts.
- Do not reopen the approved financial-adjustment policy decision.

## Remaining correction decisions

D-05.3 through D-05.12 remain pending:

- Sale-item/quantity correction.
- Customer/transaction correction.
- Corrections involving posted returns.
- Requester authority.
- Approver authority and separation.
- Lifecycle transitions.
- Posting authority and atomicity.
- Duplicate/conflict policy.
- Reporting/effective date.
- Evidence and retention.

## Database and security decisions

- D-06: unknown historical-cost handling and return-adjusted margin policy.
- D-07: runtime least-privilege and snapshot immutability.
- D-08: final authorization and financial locking protocol.
- D-09: reporting and margin policy.
- D-10: migration target, live-schema reconciliation, disposable validation, and rollback evidence.

## Key risks

- Table-level UPDATE on live `sales` and `sale_items` may permit snapshot mutation.
- The live session timezone is `SYSTEM`, so UTC transaction behavior is not guaranteed.
- Proposed foreign keys and indexes have not been migration-tested.
- Effective grants are not approved as an immutable snapshot-control mechanism.
- D-04 and return calculations require arbitrary-precision implementation.
- Repeatable-read isolation and the proposed mixed lock protocol require concurrency tests.
- Existing live forecast/recommendation entities may have undocumented application dependencies.
- D-05 correction execution must remain fail-closed.

## Required technical next evidence

- Forward-only migration reviewed against live `SHOW CREATE TABLE` output.
- Disposable DDL execution and rollback.
- Representative `EXPLAIN` output.
- UTC session verification.
- Exact D-04 and return arithmetic boundary tests.
- Authorization and concurrent-return tests.
- Least-privilege grant proposal for separate approval.
