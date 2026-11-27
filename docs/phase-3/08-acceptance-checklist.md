# Phase 3 — Acceptance Checklist

This checklist distinguishes the proposed design from live-schema verification, implementation, executable testing, and approval. A documented requirement does not count as implemented or tested. No Phase 4 work is authorized by this checklist.

## D-03 Architecture Correction Evidence

- PASS: The proposed configuration table now preserves append-only versions named `business_return_configuration_versions`.
- PASS: `sale_returns` contains `configuration_version_id` and a composite foreign key to the exact business-scoped configuration version.
- PASS: `sale_returns.return_status` has no SQL default in the proposed DDL.
- PASS: The proposed status set includes PENDING_APPROVAL, POSTED, REJECTED and CANCELLED. REJECTED is documented as permanent and terminal.
- PASS: `sale_return_approvals` links to `sale_return_status_history` and contains approver, decision, reason and UTC timestamp.
- PASS: A unique `(return_id, business_id)` approval key prevents duplicate or conflicting approval decisions in the proposed DDL.
- NOT VERIFIED: Runtime creator/approver separation and approval authorization.
- NOT VERIFIED: Configuration snapshot behavior during return creation and pending approval.
- NOT VERIFIED: DDL execution, foreign-key compatibility, rollback behavior or migration safety.
- PASS: Rejection/resubmission/reversal policy is documented: rejected returns cannot be resubmitted or reversed.

## Designed

- [x] Deliverables 01 through 08 are present; 09 records outstanding business and technical decisions.
- [x] Current ownership is represented by `business_ownerships`; ownership assignment/transfer history is represented by `business_ownership_history`.
- [x] Sale and return status transitions have separate history tables with business-scoped relationships and atomic-write requirements.
- [x] Ordinary sale cancellation is denied when POSTED returns exist; D-05 Option A — Controlled Correction is recorded as the approved policy direction, with correction execution disabled pending material decisions and implementation.
- [x] Proposed `sale_correction_cases` and `sale_correction_status_history` link auditable requests/events and lifecycle history to the original sale; their details are documented in the ERD and data dictionary, with no D-05 DDL added to the SQL schema file.
- [x] Original sale/item snapshots and posted return facts remain unchanged; correction events are distinct from sales, returns, and cancellations.
- [x] Correction lifecycle, financial interaction, authorization, duplicate/conflict controls, and reporting semantics are explicitly marked proposed or unresolved rather than treated as approved behavior.
- [x] Return quantity and remaining refund limits are independent and based only on POSTED returns.
- [x] The application-calculated return amount is authoritative; `unit_refund_price` is optional metadata and never determines or validates `line_return_amount`.
- [x] The mixed authorization/financial lock protocol, transaction boundary, and missing-relationship parent synchronization are documented as application protocols, not database guarantees.
- [x] UTC session requirements, currency-scale limitations, exact arithmetic, and business-timezone reporting conversion are documented.
- [x] Transaction-period and sale-cohort reporting perspectives are defined; cancellation and unknown historical-cost treatment are documented.
- [x] D-02 Policy C is reflected in the design: zero-value lines and zero-total returns preserve positive physical quantity.
- [x] D-01 is approved: TZS is the only supported first-release currency with exact two-decimal validation.
- [x] D-03 conditional approval requirements, approver authority, separation of duties, and configuration ownership are documented.
- [ ] Configuration versions are append-only and every return references the applicable version.
- [ ] Ordinary positive-value returns and approval-required returns are created with explicit status values; no status default permits approval bypass.
- [ ] Duplicate and conflicting approval decisions are prevented, while resubmission/reversal behavior remains explicitly decided.
- [ ] Approval rejection is distinct from return cancellation, and the approved state model is implemented and tested.
- [ ] The approved conditional approval workflow has been implemented and tested.
- [ ] Rejected returns remain permanently terminal and no REJECTED transition permits resubmission or reversal.
- [ ] Rejected returns are excluded from quantity eligibility and all posted-return financial calculations.
- [x] The Project Owner's approval of proportional allocation from original `line_subtotal` using integer TZS cents is recorded.
- [x] The Project Owner's approval of largest-remainder rounding, including deterministic remainder and `sale_item_id` tie-breaking, is recorded.
- [x] The independent-half-up plus final-item-only residual defect is documented, including the four 1-cent items / 2-cent discount counterexample.
- [x] The existing `discount_amount`, `line_subtotal`, `allocated_discount`, and `line_total` fields are documented as sufficient persistence; no additional D-04 SQL column is required.
- [x] SQL-enforced row checks are distinguished from application-enforced proportional arithmetic and cross-row reconciliation.
- [x] Partial-return requirements use the original recorded discounted `line_total` snapshot and prohibit recalculation from current catalog values.
- [x] D-04's approved largest-remainder algorithm is specified with deterministic tie-breaking, per-item bounds, and exact reconciliation.
- [ ] D-04 arithmetic, bounds, exact reconciliation, determinism, and return-interaction tests are implemented and pass.
- [ ] Business approves historical-cost requirements and return-adjusted gross-margin treatment.
- [ ] Technical specifications for approved D-05.1/D-05.2 and decisions D-05.3–D-05.12 are resolved in `09-outstanding-decisions-register.md`; D-05 policy approval alone does not authorize implementation or posting.

## Schema verified

- [x] Static review of `06-database-schema.sql` confirms it contains no `DROP`, `DELETE`, `TRUNCATE`, or `GRANT` statements.
- [x] Static review confirms the eligibility index `(business_id, original_sale_id, return_status)` is included in the proposed DDL.
- [ ] Current live table existence is independently verified with `SHOW TABLES` or `information_schema.tables`.
- [ ] Current parent definitions and composite-key order are independently verified with retained `SHOW CREATE TABLE` output.
- [ ] Current indexes are independently verified with retained `SHOW INDEX` output.
- [ ] Effective privileges, including global/schema grants and active roles, are independently verified and retained.
- [ ] Proposed DDL is executed successfully against a disposable copy matching the current target schema.
- [ ] Foreign-key, unique-key, CHECK, type/collation compatibility, and rollback behavior are validated in that disposable copy.
- [ ] Index plans are reviewed using representative `EXPLAIN` results and data cardinalities.
- [ ] Runtime privileges are approved and demonstrated to preserve sale snapshots and append-only history.

## Implemented

- [ ] Application-level tenant authorization, owner/manager checks, and deny-first permission resolution are implemented.
- [ ] UTC session setup is implemented for every application database connection.
- [ ] Exact, overflow-safe monetary and quantity arithmetic is implemented for approved scales and limits.
- [ ] Sale discount allocation, return calculation, header/item reconciliation, and status-history writes are implemented atomically.
- [ ] Ownership transfer and history insertion are implemented atomically.
- [ ] Return creation/cancellation and sale cancellation follow the approved authorization and financial lock protocol.
- [ ] Effective runtime privileges enforce the approved least-privilege matrix.

## Tested

- [ ] Tenant-scoped composite foreign keys reject cross-business ownership, sale, return, actor, and history references.
- [ ] Authorization tests cover inactive user/business/membership, missing permission, explicit DENY overriding role ALLOW, and non-bypassable role requirements.
- [ ] Return tests cover partial and repeated returns, independent quantity/value caps, half-up ties, final-tail allocation, cancelled-return restoration, and zero-value behavior after approval.
- [ ] Arithmetic boundary tests cover approved maximum values without overflow or binary floating point.
- [ ] Concurrent return creation cannot exceed either eligible quantity or refund amount.
- [ ] Return creation/cancellation races serialize with sale cancellation; ordinary cancellation fails when a POSTED return exists.
- [ ] Authorization changes racing with financial operations cannot permit stale authorization.
- [ ] Ownership transfer remains atomic and cannot use stale owner/membership state.
- [ ] Transaction-period and sale-cohort reporting results, cancellation exclusions, currency grouping, and business-timezone period boundaries are validated.
- [ ] Deadlock and lock-timeout handling fully rolls back and retries only approved transient errors.

## Approved

- [ ] Human reviewer approves the requirements and architecture.
- [ ] Business owner resolves each remaining outstanding decision in `09-outstanding-decisions-register.md`. D-01 through D-04 and the D-05 policy direction are approved; D-05 implementation details and D-06 through D-10 remain unresolved.
- [ ] Database owner approves the migration and rollback procedure after independent schema verification.
- [ ] Security owner approves the effective runtime privilege matrix.
- [ ] Human reviewer approves proceeding beyond Phase 3.

## Final status

D-01 through D-04, the D-05 controlled-correction policy direction, and approved
D-05.1/D-05.2 policies are recorded. D-05.1/D-05.2 technical specifications,
D-05.3 through D-05.12, D-06 through D-10, independent schema
evidence, implementation, migration validation, privilege approval, and
executable concurrency tests remain incomplete. D-05 is not implementation-ready.
This D-05 update did not modify or execute SQL; it did not change application
code, a database, privileges, or migrations. Stop and wait for the remaining
approvals and evidence before implementation or Phase 4.
