# Phase 3 — Business Rules

## Business ownership

1. A `users` row represents one system identity and is reused across businesses.
2. `business_ownerships` is the sole authoritative current-owner relation. Its `business_id` primary key permits at most one current owner row, not exactly one. `businesses.owner_user_id` is not used as a parallel owner source; the checked-in baseline has no such column, but target-live evidence must be refreshed.
3. Onboarding creates the business, its owner membership (`roles.role_code = 'OWNER'`), and ownership row atomically. Do not commit a business before its owner is set.
4. The owner membership must be active and must belong to the same business. Composite foreign keys enforce the business match; application validation enforces role code and active status. Initial onboarding and ownership transfer validate `OWNER`, active membership, active user, and active business status.
5. Ownership transfer validates the active target user/membership and `OWNER` role, plus actor authority. In one transaction it changes the existing `business_ownerships` row in place and appends `business_ownership_history`; the initial assignment uses a null previous-owner membership. The previous membership is retained and its role/status is not implicitly changed. The ownership row is not deleted/recreated, so a committed completed transfer has no ownerless interval.
6. Ownership history uses composite foreign keys so every previous, new, and actor membership belongs to the recorded business.

## Managers, membership, and authorization

1. Membership, not authentication, grants access to a business. An authenticated user must have an active membership for the requested `business_id`.
2. A user may have memberships in multiple businesses, but only one membership for a given user/business pair.
3. `MANAGER` is a business-scoped role; managers receive access only to their authorized business. Membership status `SUSPENDED` or `REVOKED`, inactive user status, or non-active business status denies ordinary access.
4. Resolve authorization in this order: inactive or missing user denies; inactive or missing business denies; missing, suspended, or revoked membership denies; missing required permission denies. An explicit membership `DENY` overrides role-level `ALLOW`. Required role and membership checks cannot be bypassed by permission overrides.
5. Detailed analytics require `ANALYTICS_VIEW` or an equivalent explicit policy grant. The application must not infer analytics access from login alone or from a user’s membership in some other business.
6. Any tenant-scoped query, update, and delete predicate must include the authorized business ID. Composite FKs are a second integrity barrier, not a substitute for authorization.

## Product and offering management

1. The existing `offerings` table represents both `PRODUCT` and `SERVICE`; a separate product table would duplicate the current catalog model.
2. Offering IDs and optional SKUs are business-scoped. A supplied SKU is unique within its business; null SKU is allowed.
3. Selling price is stored as `DECIMAL(15,2)` and must be positive under the current schema. Optional cost is non-negative.
4. An inactive offering cannot be selected for a new sale. It remains available for historical references.
5. A sale snapshots the item name/type, unit price, optional unit cost, quantity, discount allocation, and resulting line amount. Changes to current catalog values never recalculate old sales.
6. Inventory quantity, warehouse, stock reservation, and stock movement are not represented in this phase.

## Sales recording and history

1. A sale belongs to one business and is created by a membership in that same business.
2. `sale_reference` is a business-unique receipt/transaction number and is suitable for human-facing receipts. The application generates it safely and handles uniqueness conflicts.
3. `customer_id` is optional. A sale without customer identity is valid; a supplied customer must belong to the sale’s business.
4. Sale currency is fixed at creation and uses the business currency. Amounts use exact decimal values.
   A return has no separate currency; it inherits and must match `sales.currency_code` for the original sale. The transaction rejects a return if the original sale currency is missing or cannot be matched.
5. Sale items use price/name/cost snapshots, not current catalog data. Quantity and amounts must be positive; the sale-level discount cannot exceed the original subtotal. Header subtotal/discount/total must reconcile to line values within the same transaction. The Project Owner approved D-04 proportional allocation by original `line_subtotal`, using integer TZS cents, and approved largest-remainder rounding. For item `i`, compute `q_i = floor(D × L_i / S)` and `r_i = (D × L_i) mod S`; let `K = D - SUM(q_i)` and add one cent to the `K` items with largest remainders, breaking ties by ascending `sale_item_id`. This replaces independent per-item half-up rounding and assigning the full signed residual to the final item, which yielded `[1,1,1,-1]` for four 1-cent lines and a 2-cent discount. No independent line-level discount is defined.
   The checked-in baseline and prior review notes indicate positive line and header totals, so a 100% discount or zero-total sale is not represented by this design. Refresh target-live evidence before migration approval.
6. Sale creation and initial status-history insertion are atomic. Do not commit a partially populated sale. `sum(line_subtotal) = subtotal`, `sum(allocated_discount) = discount_amount`, and `sum(line_total) = total_payable`.

For D-04:
- All monetary operands and results use integer TZS cents; do not use binary floating point or overflow-prone native multiplication. Eligible items are those included in the original sale subtotal, and `S = SUM(L_i)` must be positive.
- `sales.discount_amount <= sales.subtotal`.
- Every final `sale_items.allocated_discount` is nonnegative and no greater than that item's original `line_subtotal`.
- Total allocated discount must equal the sale-level discount exactly, and the calculation must be deterministic and reproducible.
- Use the approved largest-remainder rule: calculate floors, then assign the remaining cents by descending exact remainder and ascending `sale_item_id` for ties. Do not use the superseded independent-half-up/final-item-only residual procedure.
- The largest-remainder calculation must produce nonnegative allocations no greater than original line subtotals and must reconcile exactly to the sale-level discount. Reject any calculation that fails an invariant.
- Before commit, require exact reconciliation: `SUM(line_subtotal) = subtotal`, `SUM(allocated_discount) = discount_amount`, and `SUM(line_total) = total_payable`.
- Partial returns use the original sale-item financial snapshot, especially its recorded discounted `sale_items.line_total`. Do not recalculate/reallocate historical discounts using current prices or catalog information.
- Existing row-level SQL CHECK constraints enforce the header discount bound, item allocation bounds, and `line_total = line_subtotal - allocated_discount`. SQL does not enforce proportional allocation or cross-row aggregate reconciliation; these are application-enforced transactional rules.
- With the current `DECIMAL(15,2)` maximum, valid multiplication can exceed signed 64-bit range; exact arbitrary-precision or proven overflow-safe arithmetic is required.

## Sale cancellation and status auditing

1. A valid sale has status `ACTIVE`. A cancelled sale transitions to `CANCELLED`; the original header and sale items remain persisted.
2. Every status change writes an append-only `sale_status_history` row containing old/new state, business, actor membership, timestamp, and optional reason in the same transaction as the state update.
3. The application must not hard-delete sales, sale items, or history. Database FKs use `RESTRICT`.
4. Ordinary sales and gross revenue calculations include only `ACTIVE` sales. Cancelled sale amounts are excluded from active-sales/revenue summaries and routine performance analyses.
5. A return cannot change or reactivate the original sale. No return may be posted against a cancelled sale.
6. Ordinary sale cancellation is prohibited while any `POSTED` return exists for the original sale. The Project Owner approved D-05 Option A — Controlled Correction: preserve all original sale/return/item/history facts and, only after the remaining D-05 decisions and implementation controls are approved, record exceptional corrections as separate, reasoned, authorized, auditable events linked to the original sale. This direction does not authorize cancellation or any particular correction scenario.

## Return recording

1. A return is an independent transaction linked to exactly one original sale. Each return item references an item on that sale; composite keys enforce business and original-sale consistency.
2. The original sale must be `ACTIVE` at return posting time. The check is performed while holding a transaction/lock that prevents a concurrent cancellation or over-return.
3. Return quantities are positive and may be partial. For each original sale item, cumulative quantity across all `POSTED` returns cannot exceed sold quantity.
4. Refund amounts are stored per return item and must not cumulatively exceed the eligible remaining amount of the original sale item's recorded `line_total`, which already reflects the D-04 allocated discount. Partial-return calculations use this immutable original sale-item financial snapshot, not current prices, costs, or catalog information, and do not recalculate the historical discount. The application calculates the expected refund amount and that result is authoritative. A submitted amount that differs is rejected; clients cannot override calculated financial values. `line_return_amount` is calculated in integer minor units. Manual adjustments require a separately approved and audited policy, currently out of scope. The application validates original-line amount, cumulative posted quantity, and cumulative posted refund value in the same locked transaction.
   These limits are recalculated from the remaining POSTED pool after every return cancellation.
   Remaining eligible quantity = original sold quantity - previously posted returned quantities.
   Remaining eligible refund amount = original sale item line total - previously posted return line amounts.
   Both constraints are enforced independently. A valid quantity does not override an invalid refund amount, and vice versa.
   `unit_refund_price` is optional descriptive metadata. When recorded, it may be derived from the original transaction's historical discounted line value for display, never from current catalog price or cost; it does not determine, validate, or replace `line_return_amount`.
   The cancellation-safe monetary allocation is remaining-pool based:
   - Represent sold quantity and all POSTED return quantities in integer thousandths.
   - Represent `line_total` and all POSTED return amounts in integer minor units at the approved currency precision.
   - `remaining_quantity_thousandths = sold_quantity_thousandths - posted_return_quantity_thousandths`.
   - `remaining_refund_minor_units = line_total_minor_units - posted_return_minor_units`.
   - Requested quantity must be greater than zero and no greater than the remaining quantity.
   - If requested quantity equals the remaining quantity, allocate exactly `remaining_refund_minor_units`. This is mandatory for the final return and consumes any residual minor units exactly.
   - Otherwise calculate the exact quotient and remainder of `(remaining_refund_minor_units * requested_quantity_thousandths) / remaining_quantity_thousandths`; round half-up by adding one minor unit exactly when twice the remainder is at least the denominator.
   - The application-calculated amount is authoritative; reject any client-submitted amount that differs.
   - D-02 Policy C is approved: zero-valued return lines and zero-total return headers are permitted while the physical quantity remains strictly positive.
   - This result depends only on the currently POSTED pool, so cancelling a historical return makes its quantity and cents available again without rewriting prior return records.
   - If populated, derive `unit_refund_price` only as optional descriptive metadata from the historical discounted line value; store at twelve decimal places when stable representation is available.
   - `line_return_amount` remains the only authoritative monetary return amount.
   - The SQL check must not multiply quantity by unit price and reject or alter the line amount.
   - The application calculates and validates the line amount entirely in exact integer minor units before inserting.
   - Store `unit_refund_price` as `DECIMAL(25,12) NULL` only when a stable twelve-decimal representation is available; do not invent an exact unit price solely to force the row check.
   - If a unit price representation cannot satisfy the historical accounting display policy, use `NULL` and preserve the exact cents line amount.
   - Use exact integer or decimal arithmetic. Binary floating point is prohibited. Convert MySQL DECIMAL to/from minor units using canonical decimal strings and the approved currency scale; never use float conversion or silently round submitted amounts.

Numerical tests:

1. Critical cancellation case:
   - Sold quantity 3000 thousandths; line total 2 cents.
   - First return POSTED: 2000 thousandths, 1 cent.
   - Second return POSTED: 1000 thousandths, 1 cent.
   - Cancel the first return.
   - Posted pool becomes 1000 thousandths and 1 cent.
   - Remaining quantity is 2000 thousandths and remaining cents is 1.
   - Request 1000 thousandths.
   - The request is not the final remaining quantity, so allocation is
     `round_half_up(1 × 1000 / 2000) = 1 cent`.
   - The result is positive.
   - A later 1000-thousandths request has no remaining cents and therefore has a
     mathematical allocation of zero. It may be posted under approved Policy C
     only with the required D-03 approval.

2. Ordinary 100.00 line with 10.000 sold:
   - Remaining 10000/cents10000, request3000: `round_half_up(10000*3000/10000)=3000 cents`, refund30.00.
   - Remaining 7000/cents7000, request2500: `round_half_up(7000*2500/7000)=2500`, refund25.00.
   - Remaining 4500/cents4500, final requested 4500: refund remaining 4500 cents exactly, total100.00.

3. 2.000 units, 1.01 line, first request1.000:
   remaining 2000/cents101, request1000: tail no, round_half_up(101*1000/2000)=51 cents.
   remaining1000/cents50, final request1000: 50 cents. Total1.01. This differs from old floor assignment, and is deterministic under half-up.

4. Cancellation of an intermediate 2.500-unit refund:
   - Recalculate remaining pool after cancellation.
   - Existing POSTED lines remain immutable.
   - The new request is sized from remaining quantity and remaining cents; no historical line is rewritten.
5. Repeated cancellation:
   - If a first, second, or later POSTED return is cancelled, its quantity and cents are restored to the remaining pool.
   - Subsequent allocations use only still-POSTED return rows.
   - A later re-post of an otherwise similar quantity may receive a different amount if pool rounding now differs; it must not rewrite the prior cancelled or posted rows.

Zero-cent example:

- Remaining quantity: 2.000.
- Remaining refund: 1 minor unit.
- Requested quantity: 0.500.
- Half-up allocation gives `round_half_up(1 × 500 / 2000) = 0` minor units.
- This is an allocation example only, not a currently postable return. The
  proposed DDL requires `line_return_amount >= 0` and `return_total >= 0`,
  while return quantity remains strictly positive.

D-02 Policy C is approved. Zero-cent lines and zero-total headers may preserve
quantity-only physical returns.

D-03 requires approval for each zero-value or other exceptional return. Ordinary
positive-value returns may be posted by authorized staff without separate approval.
The Business Owner may approve. A Manager may approve only with explicit effective
approval permission. Sales Staff cannot approve. The creator and approver must differ,
even if both are Owner or Manager. Approval and posting must use an approved atomic
workflow with pending-state and append-only approval audit evidence.

Each return must reference the exact
`business_return_configuration_versions` row applicable when the return was created.
Configuration changes append a new version and never rewrite or backfill existing
return snapshots. The return is evaluated against that snapshot throughout its pending
and approval lifecycle.

`sale_returns.return_status` has no SQL default. Creation logic must explicitly set
`POSTED` for an ordinary positive-value return or `PENDING_APPROVAL` for an
approval-required return. A missing or contradictory status is invalid.

Approval history is unique per return in the proposed DDL, preventing duplicate or
conflicting approval decisions for the same business-scoped return. The one-row
constraint is a duplicate/conflict safeguard, not approval of resubmission or reversal
behavior. Those behaviors remain pending project-owner approval.

An approval record is linked to the exact
`sale_return_status_history` transition produced by the decision. It records the
approver membership, `APPROVED` or `REJECTED` decision, reason, and UTC decision time.

Approval rejection is distinct from return cancellation:
- Rejection means an approval-required return was not approved and is not posted.
- Cancellation means an already posted or otherwise active return is cancelled and
  the posted return facts stop consuming eligibility.
- Rejection does not cancel a sale or restore posted return eligibility.
- Cancellation does not rewrite the cancelled return or its approval history.
- Rejected returns never consume quantity or monetary eligibility and never contribute
  to ordinary posted-return reporting.
- `REJECTED -> PENDING_APPROVAL`, `REJECTED -> POSTED`, and every other outward
  transition from `REJECTED` are prohibited. A rejected return remains permanently
  `REJECTED` and cannot be resubmitted or reversed. A replacement requires a new
  transaction and separately approved future policy.
5. Several returns may reference one sale and one sale item. Each return uses a unique business-scoped `return_reference`; an item can appear at most once per return.
6. The return reason and date are recorded. Header `return_total` equals the sum of its `line_return_amount` values; the service writes/validates them atomically.
7. A `CANCELLED` return remains stored but does not reduce net sales or consume return eligibility. Only `POSTED` returns are included in those calculations.
8. Return posting, initial return status history, and all return item writes occur in one transaction. A later return status update and `sale_return_status_history` insertion occur atomically.
9. Return status history is intended to be append-only under application policy and runtime privileges; table structure alone does not enforce that. Status changes do not delete or rewrite original return or item facts.

Use the mixed lock protocol in `02-database-architecture.md` so independent transactions do not serialize on compatible authorization reads. An optional authorization pre-check may happen before the transaction, but it never authorizes a financial mutation.

Return creation, return cancellation, and sale cancellation follow this sequence:

1. Begin the transaction and establish a UTC MySQL session.
2. Acquire `SELECT ... FOR SHARE` on the business, authenticated user, relevant memberships ascending by `membership_id`, roles ascending by `role_id`, permissions ascending by `permission_id`, and any ownership row used in authorization. The relevant relationship rows in `membership_permissions` and `role_permissions` are read with current/locking reads after their stable parents are shared-locked.
3. Resolve and revalidate final authorization only after the authorization locks: active user, active business, active membership, required role, effective permission, and explicit membership `DENY` precedence. Missing rows/permissions deny. If final authorization fails, roll back before acquiring financial locks.
4. Acquire `SELECT ... FOR UPDATE` on the original `sales` row using both `sale_id` and authorized `business_id`. This exclusive sale lock serializes compliant return creation, return cancellation, and sale cancellation for that sale.
5. Acquire `SELECT ... FOR SHARE` on all relevant `sale_items` rows in ascending `sale_item_id` order, with `business_id` and `sale_id` predicates. Read the immutable historical line values as current/locking reads.
6. For return creation and sale-cancellation checks, read relevant return headers/items using current/locking reads in ascending `return_id` and `return_item_id` order, restricted by tenant, original sale, and `POSTED` status. Aggregate `SUM(quantity)` and `SUM(line_return_amount)` per source `sale_item_id`; cancelled return rows are excluded. Return cancellation does not require this aggregate and must not S-lock its target header before the final X lock.
7. For return creation, verify sale status, currency/precision policy, tenant, and both remaining quantity/refund pools; independently validate each limit and calculate the authoritative expected amount. For sale cancellation, verify no POSTED return exists. For return cancellation, validate the target's POSTED state after taking its final exclusive lock.
8. For return cancellation only, acquire `SELECT ... FOR UPDATE` on the target `sale_returns` row last and confirm it is a POSTED return linked to the locked sale and business.
9. Perform mutations and append the required history in the same transaction. Commit only after all checks pass; roll back fully on failure.

Locks remain held until commit or rollback. The original sale X lock prevents a compliant writer from changing its return pool while aggregates are evaluated. Do not rely on gap locks for a return or permission row that does not exist.

Authorization writers use compatible parent synchronization but acquire `SELECT ... FOR UPDATE` on the relevant parent records from the start: membership-permission changes lock membership and permission parents; role-permission changes lock role and permission parents; membership role/status changes lock membership and old/new roles; user suspension locks the user; business suspension locks the business; ownership transfer locks the business and current ownership row plus the relevant target membership/user/role dependencies. Parent IDs are acquired in the universal order and ascending order within each type. Writers must never acquire shared locks and then upgrade them to exclusive. Protection of missing relationship rows depends on every application/admin writer following this protocol; MySQL does not enforce it automatically. See the architecture lock matrix for operation-by-operation modes and conflicts.

Return cancellation changes only the target return header to `CANCELLED` and inserts `sale_return_status_history` atomically. Later eligibility aggregates exclude that return and thereby restore its quantity/refund pool without changing any return item or amount.

Sale cancellation:

1. Follow the same transaction, UTC, shared-authorization-lock, and final revalidation sequence.
2. Acquire an exclusive `SELECT ... FOR UPDATE` lock on the original sale, then shared-lock relevant sale items ascending by `sale_item_id`.
3. Read current POSTED return headers/items and aggregate while the sale X lock is held.
4. Reject ordinary cancellation when any POSTED return exists.
5. Ordinary cancellation remains prohibited while any POSTED return exists. D-05 approves a separate controlled-correction direction; no correction may be executed until its scope, authorization, lifecycle, financial behavior, and reporting are approved and implemented.
6. Otherwise update `sales.sale_status`, insert `sale_status_history`, and commit atomically.

Competing return creation, return cancellation, and sale cancellation serialize against the original sale and the same ascending sale-item set. Lock acquisition may deadlock; after rollback, retry only MySQL error `1213` (deadlock) or `1205` (lock wait timeout), for at most three total attempts. Backoff is optional and must be short and bounded. Authorization, tenant, status, inactive-account, missing-permission, validation, monetary, foreign-key, and CHECK failures must never be retried. Any attempt that fails the lock protocol or exceeds three attempts must return a failure and leave the transaction rolled back.

## Revenue and future analytics

Ordinary reports include only `ACTIVE` sales and `POSTED` returns whose original sale remains active. Cancelled sales and their linked returns are excluded from ordinary net-sales calculations; cancelled return rows contribute neither money nor returned quantity.

Two reporting perspectives are required:

- **Transaction period:** sale facts are recognized by `sale_date`; posted return facts by `return_date`. Net sales = active sales `total_payable` in the period minus qualifying posted return totals with return dates in the period.
- **Sale cohort:** select active sales by sale-date cohort, then attribute all qualifying posted returns to their original sale cohort through a stated report `as_of` time. Net cohort sales = cohort `total_payable` minus qualifying posted return totals linked to those sales, regardless of return date.

Measures:

- **Gross sales before discounts:** sum active-sale `subtotal` under the selected sale-date/cohort basis.
- **Sales after discounts:** sum active-sale `total_payable` under the same basis.
- **Posted return value:** sum `sale_returns.return_total` for POSTED returns whose original sale is active, by return date for transaction-period reporting or by original sale cohort for cohort reporting.
- **Value return rate:** posted return value divided by sales after discounts on the same basis; undefined when the denominator is zero. **Quantity return rate** = returned quantity / sold quantity on the same basis; undefined when sold quantity is zero.
- **Returned quantity/product performance:** aggregate POSTED return-item quantity and amount by original `sale_item_id`; report sold, returned, and net quantities/value using immutable snapshots.
- **Gross margin estimate:** for known-cost lines, `line_total - quantity × unit_cost`; aggregate only known-cost lines and report known-cost revenue/cost coverage. Null cost means unknown, not zero, and must not be filled from current offering cost. Return-adjusted recognized margin is unresolved because cost recovery/disposition is not defined in this phase; report returns separately rather than inventing accounting/inventory treatment.

Example: a sale on 28 January with a posted return on 5 February is recognized as a January sale and February return in transaction-period reporting, but both sale and return are attributed to the January cohort in sale-cohort reporting. Both dates and the original-sale/item links are retained to support both views without rewriting transactions.

## D-05 controlled sale correction

The Project Owner approved Option A — Controlled Correction. Retain the original
sale, sale items, sale-status history, and every posted return and return item.
Never silently overwrite/delete historical financial facts. Record an exceptional
correction as a separate auditable event linked to its original sale, with explicit
authorization and a documented reason. A correction is not a sale, return, or
cancellation; posting it does not itself change `sales.sale_status`.

Potential request categories, each still requiring scope approval:

1. **Non-financial metadata** such as notes or reference/date fields. Decide which
   fields are eligible and whether reports use the original or corrected effective
   value.
2. **Financial amount** such as price, discount, or total. Preserve original
   amounts and D-04 allocations; decide whether the correction is an additive
   adjustment, its calculation/rounding, and whether it affects returnable value.
3. **Sale item or quantity.** Preserve original sale-item snapshots; decide
   whether quantity/item changes are permitted and how they affect returnable
   quantity when returns already exist.
4. **Customer or transaction details.** Preserve original customer/transaction
   facts; validate any replacement customer within the same business. Decide
   treatment of references, dates, and their uniqueness/reporting effects.
5. **Sale with POSTED returns.** Never change the return records or retroactively
   recalculate their amounts. Decide whether a correction may target returned
   items and how any corrected amount/quantity affects the still-remaining pools.

Proposed lifecycle: create a correction request with a required reason and
structured immutable proposed values; authorize and explicitly approve or reject;
on approval, separately authorize and post the exact approved proposal; append a
status-history event for every step. Approval is not posting. Candidate states are
illustrative, not final. Allowed transitions, rejection finality, request
withdrawal, post-approval amendment, reversal, self-approval, posting actor, and
duplicate/conflict handling are separate unresolved Project Owner decisions.

Proposed authorization baseline (not approved): a requester is an active
same-business membership with an effective correction-request permission; the
approver is the current Business Owner, or an active Manager with an explicit
effective approval permission; and posting requires a separate explicit
permission and fresh authorization. Validate the Owner through
`business_ownerships`, not the membership's `OWNER` role alone, and apply the
existing deny-first user/business/membership/permission checks. Recommend that
the requester not approve their own request; whether the approver must differ
from the poster is a separate decision. Role assignments, self-approval rules,
and posting separation require Project Owner approval.

The proposed `sale_correction_cases` and `sale_correction_status_history` tables
are additive documentation structures. The case links `(sale_id,business_id)`,
requester, reason, evidence reference, and immutable proposal; the history links
each action to a same-business actor, reason, and UTC timestamp. Composite
foreign keys/indexes support tenant-safe traceability and audit queries. SQL
constraints do not guarantee authorization, valid transitions, immutability,
payload validity, or application-level duplicate prevention.

Serialize request/post conflict checks by locking the original sale, then inspect
in-flight correction cases before accepting a request or posting. A business-scoped
idempotency key is a candidate for transport-retry deduplication. Until the owner
decides whether multiple non-overlapping requests may coexist and how conflicts
are resolved, fail closed on ambiguous duplicates/overlaps. The lock/check is an
application protocol, not a SQL uniqueness guarantee.

Do not include correction events in ordinary sales/returns totals or return
eligibility by default. Keep existing transaction-period and sale-cohort formulas
based on original sale snapshots and POSTED returns. Whether correction amounts
are recognized by posting date or another date, attributed to the original sale
cohort, exposed as a separate measure, or included in adjusted totals is pending.
Historical financial snapshots and previously posted returns are never silently
recalculated.

Until every material D-05 decision is approved and the workflow is implemented,
deny correction posting. This fail-closed behavior does not alter approved D-02
zero-value returns, D-03 conditional approval/terminal REJECTED behavior, D-04
largest-remainder allocations, or the existing sale/return status-history rules.
D-03's exceptional-return approval categories do not authorize a sale correction;
the sale-correction approval lifecycle remains separate and unresolved.

D-01 approves TZS as the only supported currency. Convert TZS `DECIMAL(15,2)` values to integer minor units using exact two-decimal validation; reject unsupported currencies and excess scale, and never use binary floating point or automatic rounding. PHP calculations use GMP, exact BCMath integer strings, or a proven overflow-safe bounded method with explicit limits and boundary tests. Timestamps are UTC; convert to business timezone only for local display/reporting boundaries. Analytics implementation is out of scope.

## Data lifecycle and audit

1. Referential history is retained; business, membership, customer, offering, and catalog deactivation is preferred over deletion where referenced.
2. Use `business_ownership_history` for ownership assignments/transfers and `sale_status_history` for typed sale-state history. Use `sale_return_status_history` for return status transitions and the existing `audit_logs` for broader administrative events.
3. The application should use a privileged deployment identity for migrations. Do not expand or alter the application account’s existing grants as part of this design.
