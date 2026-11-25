# Phase 3 — Acceptance Checklist

This checklist distinguishes the proposed design from live-schema verification, implementation, executable testing, and approval. A documented requirement does not count as implemented or tested. No Phase 4 work is authorized by this checklist.

## Designed

- [x] Deliverables 01 through 08 are present; 09 records outstanding business and technical decisions.
- [x] Current ownership is represented by `business_ownerships`; ownership assignment/transfer history is represented by `business_ownership_history`.
- [x] Sale and return status transitions have separate history tables with business-scoped relationships and atomic-write requirements.
- [x] Ordinary sale cancellation is denied when POSTED returns exist; exceptional correction is denied pending a separately approved workflow.
- [x] Return quantity and remaining refund limits are independent and based only on POSTED returns.
- [x] The application-calculated return amount is authoritative; `unit_refund_price` is optional metadata and never determines or validates `line_return_amount`.
- [x] The mixed authorization/financial lock protocol, transaction boundary, and missing-relationship parent synchronization are documented as application protocols, not database guarantees.
- [x] UTC session requirements, currency-scale limitations, exact arithmetic, and business-timezone reporting conversion are documented.
- [x] Transaction-period and sale-cohort reporting perspectives are defined; cancellation and unknown historical-cost treatment are documented.
- [x] The draft's positive-only return checks are identified as temporary; zero-value approval and workflow remain unresolved.
- [ ] Business approves supported currency codes and minor-unit precision compatible with `DECIMAL(15,2)`.
- [ ] Business approves the proportional largest-remainder sale discount allocation and deterministic input-order tie-break.
- [ ] Business approves zero-value return policy and determines whether approval is required, by whom, and whether a pending state/audit record is needed.
- [ ] Business approves historical-cost requirements and return-adjusted gross-margin treatment.
- [ ] Business approves any exceptional correction process after posted returns.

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
- [ ] Business owner approves each outstanding decision in `09-outstanding-decisions-register.md`.
- [ ] Database owner approves the migration and rollback procedure after independent schema verification.
- [ ] Security owner approves the effective runtime privilege matrix.
- [ ] Human reviewer approves proceeding beyond Phase 3.

## Final status

The Phase 3 design is a draft with unresolved decisions and missing independent schema evidence. No migration, application implementation, runtime privilege change, executable concurrency test, or approval is claimed. Stop and wait for human approval before implementation or Phase 4.
