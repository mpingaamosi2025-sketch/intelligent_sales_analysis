# Phase 3 — Requirements Specification

## Purpose and scope

Establish a reliable relational foundation for business management, catalog items, sales, and returns, preserving Phase 2 authentication and enabling future business intelligence. This phase defines database structure and rules; it does not implement application workflows or analytics.

## Existing-system baseline

The application uses PHP, MySQL 8.0.46, PDO, and an existing modular monolith. Earlier review notes report inspection of the live schema, but raw `SHOW TABLES`, `SHOW CREATE TABLE`, `SHOW INDEX`, and `SHOW GRANTS` outputs are not retained as project evidence, and the current database inspection tool has no configured connection. The checked-in `database/schema/baseline.sql` is a static schema dump containing destructive `DROP TABLE` statements; it must not be executed and is not proof of the current live database. Refresh live evidence before migration approval.

The checked-in baseline's `users` table has `user_id`, `full_name`, `email`, `password_hash`, `account_status`, `created_at`, and `updated_at`; `user_id` is an unsigned auto-incrementing `BIGINT`, and `email` is unique. Prior review output reported `SELECT`, `INSERT`, and `UPDATE` on `users`, with no `DELETE` grant, but raw grant evidence is not retained and effective privileges are unverified. No authentication columns or behavior are changed by this design.

The checked-in baseline includes role codes `OWNER`, `MANAGER`, and `SALES_STAFF`; prior review output reported these in the live schema but target values remain unverified. The baseline `businesses` table lacks a description and business status; `offerings` lacks an SKU/code. Baseline sales include a business-scoped human-readable reference, optional customer, creator membership, currency, decimal totals, an `ACTIVE`/`CANCELLED` status, and item price/name/cost snapshots. The proposed migration adds description/status and SKU, and introduces sale-status history and return tables. Confirm all parent definitions and target data before migration.

## Business requirements

1. A user can own and/or be authorized to manage one or more businesses without duplicating their account.
2. Each business has identifying, contact, description, status, currency, and timezone information.
3. Business records and all operational records are isolated by business.
4. Exactly one current owner is designated for each onboarded business; managers must have an active membership in each business they manage.
5. Catalog items support products and services, optional SKU, descriptions, selling price, optional cost, active/inactive status, and historical snapshots on sales. Inventory and warehouse operations are not required.
6. Sales may optionally reference a customer. They retain a unique human-readable business transaction reference, transaction date, currency, status, creator, and monetary totals.
7. Cancelled sales remain stored and auditable, but are excluded from ordinary sales and revenue calculations.
8. Returns are separate transactions linked to an eligible original sale and its original sale items. Partial and repeated returns are supported without altering or deleting the sale.
9. Persisted facts must enable future gross and net sales, return-rate, time-series, and product-performance calculations. Analytics implementation is out of scope.

## Functional requirements

- **FR-01 Business registration:** store a business, its contact details, type, status, currency, and timezone.
- **FR-02 Ownership and membership:** associate users to businesses through memberships and roles; designate one current owner per onboarded business using `business_ownerships` as the sole authoritative current-owner relation.
- **FR-03 Authorization:** authorize actions using the authenticated user’s active business membership, role, and applicable permissions. Detailed analytics require the `ANALYTICS_VIEW` capability (or an equivalent policy explicitly granted to an owner/manager).
- **FR-04 Catalog:** store business-scoped product/service offerings, optional business-unique SKU, and current pricing/cost; do not model inventory.
- **FR-05 Sales:** record a business-scoped sale, its line items, optional customer, historical price/cost and amount snapshots, and receipt reference. Create the sale, its items, and its initial status-history event atomically.
- **FR-06 Cancellation:** retain a cancelled transaction; record every initial status and transition, including previous/new status, actor, UTC timestamp, and optional reason, in append-only `sale_status_history`.
- **FR-07 Returns:** record a return date, reference, reason, creator, original sale and original line items, quantities, and refund amounts.
- **FR-08 Analytics readiness:** preserve currency, transaction dates, item quantities, historical prices/costs, cancellation state, and posted return facts.
- **FR-09 Ownership history:** preserve initial assignments and ownership transfers with previous/new owner, actor, reason, and UTC timestamp.
- **FR-10 Return status history:** preserve initial and subsequent return status transitions with actor, reason, and UTC timestamp.
- **FR-11 Controlled sale correction:** preserve each original sale and all posted returns; record any authorized exceptional correction as a separate auditable event linked to the original sale. Require an explicit authorization and documented reason. Ordinary cancellation remains prohibited when a posted return exists. Correction scope and execution rules remain subject to the outstanding D-05 decisions.

## Requirements gap resolutions

### GAP 1 — Sales status history

`sale_status_history` is required. Each newly created sale records an initial event with `previous_status = NULL`, `new_status = 'ACTIVE'`, the creating membership, a UTC `changed_at`, and an optional reason. Each later status transition records both statuses, the acting membership, UTC timestamp, and reason where supplied. The sale and actor membership must belong to the same business; business-scoped composite foreign keys enforce this relationship.

History events are append-only business facts: application policy must never update or delete them. The proposed table's DDL and `RESTRICT` foreign keys preserve referential history but do not by themselves enforce append-only behavior; deployment privileges and application policy must also prohibit updates and deletes. Sale header, sale items, and initial status event must be committed or rolled back together. Every later status update and corresponding history insert must likewise be atomic. A cancelled sale and its original sale items remain stored.

### GAP 2 — Historical cost and sale-line snapshots

Each sale item must preserve its transaction-time offering name/type, unit selling price, unit cost when known, quantity, line subtotal before discount, allocated line discount, and final payable line amount. The existing schema's `line_subtotal`, `allocated_discount`, and `line_total` represent, respectively, the original line subtotal, original line discount allocation, and final payable line amount; the line values must reconcile (`line_total = line_subtotal - allocated_discount`), and the sums of `line_subtotal`, `allocated_discount`, and `line_total` must reconcile to sale-header `subtotal`, `discount_amount`, and `total_payable` in the sale-writing transaction. `unit_price` and `unit_cost` are historical snapshots, not references to current catalog values.

Historical line-level gross margin may be estimated as `line_total - (quantity × unit_cost)` when the historical cost snapshot is present. For return-adjusted product analysis, use posted return amounts and returned quantities against these sale-item snapshots; do not substitute current catalog prices or costs. This is a management-analysis calculation, not an accounting, tax, inventory-valuation, or recognized-profit rule.

The existing `sale_items.unit_cost` snapshot is nullable. When it is `NULL`, the historical cost and resulting margin are unknown and cannot be reliably reconstructed from the current `offerings.unit_cost`; reports must mark margin as unavailable rather than treating cost as zero or backfilling current cost. Therefore the current schema supports historical profitability only for lines with a recorded cost snapshot, not complete profitability for every historical sale. Whether future sale creation must require a non-NULL cost snapshot to guarantee complete future margin reporting remains a business decision; this Phase 3 additive design does not silently change the existing nullable column or invent a cost for existing records.

### GAP 3 — Return allocation and monetary integrity

Returns reference an eligible original sale and its original sale items. Partial and repeated returns are permitted only while the original sale is `ACTIVE`. Only `POSTED` returns consume eligible quantity and refund value; `CANCELLED` returns remain stored but consume neither. Return item `line_return_amount` and header `return_total` are authoritative monetary facts. `unit_refund_price`, if stored, is optional descriptive metadata derived from the historical discounted sale-line value; it must never determine, validate, or replace `line_return_amount`.

For each original sale item, calculate independently:

- `remaining_quantity = original_sold_quantity - SUM(quantity from POSTED returns)`.
- `remaining_refund_minor_units = original_line_total_minor_units - SUM(line_return_amount minor units from POSTED returns)`.

Represent quantity in the existing exact scale of thousandths and money in integer minor units. Reject a request if its quantity exceeds the remaining quantity or its refund amount exceeds the remaining refundable amount, even if the other measure is within its limit. For a requested quantity smaller than the remaining quantity, calculate `numerator = remaining_refund_minor_units × requested_quantity`, then divide by `remaining_quantity`: let `q` be the integer quotient and `r` the nonnegative remainder; allocate `q + 1` minor units when `2 × r >= remaining_quantity`, otherwise allocate `q`. This is exact half-up rounding without binary floating point. When the request equals all remaining quantity, assign exactly the remaining refundable minor units; this final-return rule consumes residual rounding units and ensures total refunds cannot exceed or fall short of the original line value when all quantity is returned. Arithmetic must use arbitrary precision or a proven overflow-safe bounded method with explicit value limits; ordinary signed 64-bit multiplication is not sufficient for unrestricted schema values.

For the required example, the original line is TZS 10,000.00 (1,000,000 minor units) for 3 units. The first 1-unit return receives `round_half_up(1,000,000 / 3) = 333,333` minor units (TZS 3,333.33). The remaining pool is 2 units and 666,667 minor units. The second 1-unit return receives `round_half_up(666,667 / 2) = 333,334` minor units (TZS 3,333.34), leaving 1 unit and 333,333 minor units. The final unit receives exactly the remaining 333,333 minor units (TZS 3,333.33). The three returns total exactly TZS 10,000.00.

Return creation, return cancellation, and sale cancellation must use transactions that serialize on the original sale. Acquire compatible `SELECT ... FOR SHARE` locks on authorization dependencies in order: business; authenticated user; relevant memberships in ascending `membership_id`; relevant roles in ascending `role_id`; relevant permissions in ascending `permission_id`; and any ownership row used in authorization. Read effective permission relationship rows with current/locking reads after locking their stable parents, then resolve and revalidate final authorization. Next acquire `SELECT ... FOR UPDATE` on the original sale, `SELECT ... FOR SHARE` on relevant sale items in ascending `sale_item_id`, and (for return cancellation) `SELECT ... FOR UPDATE` on the target return last. Hold locks until commit or rollback. Aggregate the POSTED return pool using current reads and validate both limits only after acquiring the locks. This prevents competing requests from spending the same remaining quantity or value. Sale cancellation must use the same sale-first protocol and reject ordinary cancellation if a POSTED return exists. Writers that change authorization dependencies use exclusive parent locks from the start; no transaction may upgrade its shared authorization locks. The lock order is an application protocol, not something MySQL automatically applies to every writer; all relevant writers must follow it and concurrency behavior must be tested.

The application computes the expected refund for each line; that amount is authoritative. A submitted refund amount that differs from the computed amount is rejected, and clients cannot override calculated financial values. Any manual refund adjustment is out of scope unless separately approved and audited. Return header `return_total` must equal the sum of its return-item amounts.

MySQL foreign keys, unique keys, and row-level `CHECK` constraints can enforce referential/tenant consistency, uniqueness, positive return quantity, and nonnegative stored return amounts in the proposed DDL. They cannot enforce cumulative quantity/refund limits across multiple return rows, exact expected-refund comparison, return-header/item sum reconciliation, approval requirements, lock ordering, or atomic multi-table workflows. Those are transactional application invariants and require implementation and concurrency tests. All monetary calculation must use integer minor units or exact decimal arithmetic; binary floating-point is prohibited.

### GAP 4 — Approved zero-value and conditional approval policy

D-02 Policy C is approved. Zero-cent lines and zero-total returns are permitted, but
every return quantity must remain strictly positive and within the remaining
returnable quantity. Zero monetary value records a physical return and does not erase
the returned quantity.

D-03 is approved. Ordinary positive-value returns may be posted by authorized staff
without separate approval. Approval is required for zero-value returns, returns
exceeding the configured refund threshold, returns outside the configured return
period, unusual corrections or adjustments, and previously cancelled or otherwise
exceptional transactions.

The Business Owner may approve. A Manager may approve only when explicitly granted
the required effective approval permission. Sales Staff cannot approve. The creator
and approver must be different people, independently of whether the creator is an
OWNER or MANAGER.

The Business Owner exclusively controls the configured refund threshold and allowed
return period. Authorized Managers may view that configuration but cannot change it.
Sales Staff cannot change or manage that configuration.

Approval of an exceptional return category does not authorize a return against a
cancelled sale. D-05 approves the direction for a separate controlled sale-correction
workflow, but it does not authorize a return against a cancelled sale or settle which
correction scenarios may be posted.

The system must represent pending approval and approval audit evidence. It must
record approved/rejected decisions, approver membership, UTC decision time, and reason
independently from the financial return facts.

Every return must reference the configuration version applicable when it was created.
Configuration changes must preserve prior versions and must not alter existing pending
returns. The return status has no database default: application code must explicitly
choose `PENDING_APPROVAL` for approval-required returns or `POSTED` for ordinary
positive-value returns.

`REJECTED` is a distinct approved sale-return status. An approved rejection is permanent:
the return remains `REJECTED`, cannot be resubmitted, and cannot be reversed. Creating
a replacement return is possible only as a separately created future return under a
separately approved policy; it is not a resubmission or reversal of the rejected return.
`PENDING_APPROVAL -> REJECTED` is the approved rejection transition. No
`REJECTED -> PENDING_APPROVAL`, `REJECTED -> POSTED`, or other outward transition is
permitted. Rejection records an append-only decision, approver membership, UTC timestamp,
reason, and the corresponding status-history event. Rejected returns consume no quantity
or refund value and do not affect sales or posted-return reporting. `CANCELLED` remains
a separate event used only for an applicable posted or otherwise active return.

### GAP 5 — Business ownership consistency

`business_ownerships` is the sole authoritative source for current ownership. Its `business_id` primary key permits at most one current-owner row per business, and its composite foreign key requires the owner membership to belong to that same business. `businesses.owner_user_id` is not introduced or used as a parallel ownership source. A `business_memberships` role of `OWNER` is an eligibility and authorization attribute, not by itself proof of current ownership; application authorization must confirm the membership matches `business_ownerships`. If inspection of the raw live schema finds an existing `owner_user_id` column, its status must be reconciled before deployment rather than maintained as an independent pointer.

Initial onboarding must create the business, active owner membership with the `OWNER` role, current ownership row, and initial ownership-history event in one transaction. A business must not be committed as onboarded without exactly one current owner. On transfer, validate that the new owner membership is active, belongs to the business, and has the `OWNER` role; validate the actor's authority; lock the business and current ownership row; update the existing current-owner row in place; and insert a history event containing previous owner, new owner, actor, reason, and UTC assignment/transfer timestamp in the same transaction. The old owner membership remains a historical membership; its role or status is not implicitly changed by transfer and must be changed only through a separate authorized operation if required by business policy. The ownership row is never deleted and recreated during transfer, so a completed transfer has no ownerless committed interval.

The primary key and composite foreign keys can enforce at most one current-owner row and same-business membership references. They cannot enforce that an owner membership is active or has role `OWNER`, that every committed/onboarded business has an ownership row, that the actor is authorized, or that the current-row update and history insert are atomic. These are transactional application requirements. The history table preserves initial assignment with a null previous-owner membership and subsequent transfers; history records are append-only by application policy and deployment privileges, not by table existence alone.

### GAP 6 — Database privileges and application authorization

The existing application database account's privileges must remain unchanged by this requirements task; no Phase 3 privilege changes are authorized. Earlier grant output did not report direct grants on the proposed ownership-history and return tables, but raw output is not retained and direct-grant absence does not establish absence of effective global, schema, or role privileges. Effective access must be independently verified before application use. No privileges are granted by this design.

The controls are distinct:

1. **Database-level permissions** determine which SQL operations the shared application database account can perform on tables/columns. They do not identify which authenticated business user is acting.
2. **Application-level authorization** checks the authenticated user, active business, active membership, required role, effective permission, and explicit membership `DENY` precedence before allowing an operation.
3. **Membership and role policy** scopes a user's access to each business; role permissions and explicit membership overrides determine allowed capabilities, subject to mandatory user/business/membership and role checks.
4. **Ownership and management policy** determines the current owner from `business_ownerships` and manager authority from active business membership and approved permissions. A database grant does not confer business ownership or management authority.

Before application use, a separate deployment decision must define and independently verify least-privilege runtime permissions for every proposed table and required operation, including `business_ownerships`, `business_ownership_history`, `sale_status_history`, `sale_returns`, `sale_return_items`, and `sale_return_status_history`. This decision must preserve immutable sale snapshots and append-only history, and must not broaden existing authentication or other grants by implication. This requirements task does not issue or authorize `GRANT`, `REVOKE`, migration, or other live database changes.

### Currency precision and exact arithmetic

D-01 is approved: TZS is the only supported currency for the first release.
`DECIMAL(15,2)` remains the monetary storage type. Values with more than two decimal
places must be rejected, with no silent rounding or automatic currency conversion.
Additional currencies require a separately reviewed and approved change.

MySQL DECIMAL-to-minor-unit conversion must operate on canonical TZS decimal strings,
validate exactly two representable decimal places or less, pad the fractional part to
two places, and convert to an integer minor-unit representation. Reject excess scale.

Use GMP, exact BCMath integer-string arithmetic, or a proven overflow-safe bounded algorithm. Define maximum amounts/quantities and test maximum values, exact half-up ties, zero allocations, and boundary inputs before implementation. Do not assume a PHP signed 64-bit multiplication is safe.

### Sale-level discount allocation — D-04 policy and largest-remainder algorithm approved

The Project Owner approved proportional allocation and the largest-remainder rounding
algorithm: allocate a sale-level discount across eligible sale items in proportion to
each item's original pre-discount line subtotal, using integer TZS cents. Let `D` be
the sale-level discount, `L_i` each eligible item's original `line_subtotal`, and
`S = SUM(L_i) > 0`. The exact proportional share is:

`proportional_i = D × L_i / S`

For each eligible item compute:

`q_i = floor(D × L_i / S)` and `r_i = (D × L_i) mod S`.

Then calculate the number of cents left after flooring:

`K = D - SUM(q_i)`.

Add one cent to each of the `K` items with the largest `r_i`; resolve equal
remainders by ascending `sale_item_id`. Each final allocation is
`allocated_i = q_i + 1` for those `K` items and `allocated_i = q_i` for all
others. This algorithm is deterministic and exactly reconciles to `D`. It replaces
the previously documented independent per-item half-up plus full-residual-to-final-
item procedure, which can produce a negative allocation (four 1-cent items and a
2-cent discount yielded `[1, 1, 1, -1]`). For that counterexample, largest remainder
allocates `[1, 1, 0, 0]` when items are ordered by ascending `sale_item_id`.

All arithmetic must avoid floating point and overflow-prone native multiplication.
At the maximum `DECIMAL(15,2)` amount, valid integer-cent products can exceed signed
64-bit range; use arbitrary-precision integer arithmetic or a proven overflow-safe
method. No separate line discount is combined with this allocation.

Example: line subtotals TZS 10,000 and TZS 20,000, subtotal TZS 30,000, and sale
discount TZS 3,000 produce allocations TZS 1,000 and TZS 2,000, with line totals
TZS 9,000 and TZS 18,000.

The sale-level discount cannot exceed the original sale subtotal. Every final allocated
discount must be nonnegative and no greater than its item's original `line_subtotal`.
The largest-remainder algorithm satisfies these bounds for `0 <= D <= S`; the
sale-writing transaction must still validate them. The required reconciliation is
`SUM(line_subtotal) = sales.subtotal`,
`SUM(allocated_discount) = sales.discount_amount`, and
`SUM(line_total) = sales.total_payable`.
The schema has row-level checks for header discount bounds and item allocation/line
amount bounds, but it does not enforce these cross-row sums or proportional arithmetic.
Subsequent partial-return calculations use the original recorded sale-item financial
snapshot, specifically its discounted `line_total`, and never recalculate or reallocate
the discount from current prices or catalog information.

### Analytics reporting perspectives

Ordinary reports include only `ACTIVE` sales and `POSTED` returns linked to an `ACTIVE` original sale. `PENDING_APPROVAL`, `REJECTED`, and `CANCELLED` returns contribute neither value nor returned quantity. A return linked to a cancelled sale is excluded from ordinary net sales.

- **Transaction-period reporting:** recognize a sale by `sale_date`, a posted return by `return_date`; net sales are active sale `total_payable` in the period minus qualifying posted return totals in the period.
- **Sale-cohort reporting:** select active sales by `sale_date` cohort and attribute all qualifying posted returns to their original sale cohort through a stated report “as-of” time; net cohort sales are cohort `total_payable` minus those posted return totals.
- **Gross sales:** sum active sale `subtotal` on the selected sale-date basis.
- **Sales after discounts:** sum active sale `total_payable` on the selected sale-date basis.
- **Posted return value:** sum `sale_returns.return_total` for qualifying POSTED returns on return-date basis or attributed sale-cohort basis, as explicitly labeled.
- **Value return rate:** posted return value divided by sales after discounts on the same reporting basis; return undefined when the denominator is zero. A separate quantity-return rate is returned quantity divided by sold quantity on the same basis, also undefined for a zero denominator.
- **Returned quantity and product performance:** aggregate `sale_return_items.quantity` and `line_return_amount` by original `sale_item_id`, then report sold, returned, and net quantities/values from the immutable sale-item snapshots. Keep cancelled return rows out.
- **Gross margin:** for lines with known cost, estimate original line margin as `line_total - quantity × unit_cost`; aggregate only known-cost lines and report known-cost revenue/cost coverage. `unit_cost IS NULL` means margin unknown, never zero, and must not be filled from current catalog data. Return-adjusted recognized margin is unresolved because cost recovery/disposition is outside this phase; report returns separately rather than inventing that accounting policy.

For a sale dated 28 January with a posted return dated 5 February, transaction-period reporting recognizes the sale in January and return in February; sale-cohort reporting attributes the return to January's cohort. Both dates and the original-sale/item links are stored, so analytics can later calculate both perspectives without rewriting transactions. Analytics implementation is out of scope.

### Sale cancellation after posted returns

Ordinary cancellation is denied when any POSTED return exists. The Project Owner
approved Option A — Controlled Correction: preserve the sale, its items, and every
posted return; never silently overwrite or delete historical financial records; and
record an exceptional correction as a separate auditable event linked to the original
sale, with explicit authorization and a documented reason. A correction is not an
ordinary sale, return, or cancellation, and it does not itself change the sale's
`ACTIVE`/`CANCELLED` status.

Potential correction requests include:

- **Non-financial metadata:** correcting notes or other descriptive transaction
  metadata. Which fields may be corrected, whether the correction is a separate
  annotation or an effective-value overlay, and whether reference/date fields are
  included require Project Owner decisions.
- **Financial amounts:** correcting a recorded price, discount, total, or other
  amount. No original amount or D-04 allocation may be overwritten. Whether the
  financial effect is a separately reported adjustment, the applicable calculation,
  and whether it affects returnable value remain undecided.
- **Sale-item or quantity facts:** correcting an item association or sold quantity.
  Original sale items remain unchanged. Whether these corrections are permitted,
  and how they affect remaining returnable quantities, requires a separate decision.
- **Customer or transaction information:** correcting the sale's customer association
  or transaction identifiers. The referenced customer must remain in the same
  business. Effects on transaction-period reporting and uniqueness need owner policy.
- **Sale with posted returns:** retain all posted return headers, items, amounts, and
  status history unchanged. A correction must not recalculate/rewrite those returns
  or silently restore their quantity/value pools. Whether an adjustment can affect
  a sale item that has been returned, and how the remaining pools behave, is
  unresolved. Ordinary cancellation remains prohibited.

The proposed lifecycle is request → authorized decision (approve or reject) →
separately authorized posting/execution, with an append-only status/audit trail.
Approval does not itself post a correction. The proposed record captures requester,
request time, linked sale, correction proposal, reason, decision actor/reason/time,
and posting actor/time. Exact statuses, permitted transitions, whether requester and
approver must differ, post-approval amendments, withdrawal/reversal, and conflict
handling are not final policy and remain in the D-05 decision register. Until those
choices are approved and implemented, correction execution is unavailable; ordinary
cancellation and ordinary return rules remain unchanged.

The proposed database design is additive: a correction case/event linked to
`(sale_id, business_id)`, immutable proposed-change evidence, and separate status
history with same-business actors. Indexes support lookup by original sale/status
and chronological audit. Foreign keys can enforce same-business links, but not
authorization, valid status transitions, append-only behavior, payload validity, or
duplicate/conflict policy. The proposed structures are documented in the ERD and
data dictionary only; the SQL schema file is not changed.

Correction records are not included in ordinary sale/return totals or return
eligibility by default. The existing transaction-period and sale-cohort formulas
continue to use the original sale snapshots and POSTED returns. Whether and how
correction events are presented as separate period adjustments, attributed to a
sale cohort, or included in an adjusted analytical view is unresolved. Historical
sale snapshots and already-posted return amounts must never be silently recalculated.

## Non-functional requirements

- Preserve the existing authentication schema and behavior, especially the `users` table and unique email.
- Use InnoDB, foreign keys, restrictive deletion, explicit tenant keys, and MySQL 8-compatible constraints.
- Use exact `DECIMAL` monetary types; never use floating-point types for money.
- Enforce tenant consistency with composite foreign keys where records relate to other business-owned records.
- Index common business/date/status and business/item access patterns without indexing every column.
- Use transactions for multi-row operations and concurrent return-eligibility checks. Sale creation/status history and ownership assignment/transfer history must be atomic.
- Serialize partial-return eligibility checks by taking `SELECT ... FOR UPDATE` on the original sale. Use `SELECT ... FOR SHARE` for stable authorization dependencies and immutable sale-item rows; hold through commit/rollback. Apply the same sale-first locks to return cancellation and sale cancellation.
- The application calculates the expected return-line amount from the remaining POSTED quantity/refund pool in exact minor units; it is authoritative and submitted amounts that differ are rejected. `unit_refund_price` is optional descriptive metadata and is not a substitute for monetary validation.
- Partial-return allocation uses the original discounted sale-line value. A non-final return receives the half-up proportional remaining-minor-unit allocation; the final remaining quantity consumes exact remaining minor units.
- PHP monetary processing must use exact decimal arithmetic or integer minor units, never binary floating-point arithmetic.
- Cancelled sales remain stored and never become eligible for return; cancelled return rows remain stored but consume neither quantity nor value eligibility.
- Analytics must filter both active sales and their linked posted returns consistently, using the documented sale-date/return-date recognition basis.
- No Phase 3 runtime grants are authorized or created. Earlier review output reported existing grants on selected tables, but exact current/effective access to proposed objects must be independently verified before application use.
- Keep audit facts append-only at the application-policy level; do not physically delete sales, returns, or status-history entries.
- Store timestamps consistently in UTC as `DATETIME`; use the business timezone for presentation and calendar-period boundaries.
- Every application database connection must use a UTC session. UTC session setup and UTC input serialization are required; business timezone conversion is presentation/reporting only.
- Sale creation/status changes, ownership assignment/transfer, and return creation/status changes must insert their corresponding history atomically.
- Do not change database privileges or add dependencies.

## Business rules and constraints

- Every business-owned entity includes a `business_id`, and referenced rows must belong to that same business.
- An onboarded business has exactly one designated current owner in `business_ownerships`. Managers are active memberships, not global user roles. `businesses.owner_user_id` is not a second authority; the `OWNER` membership role alone does not establish current ownership.
- An inactive business, suspended/revoked membership, or inactive user cannot authorize normal business operations.
- A sale requires at least one valid item; its stored line and header totals must reconcile. Sale items retain historical unit price, known unit cost, quantity, line subtotal, allocated discount, and final line total. Historical calculations use these snapshots, never current catalog prices/costs; a missing historical cost makes margin unknown.
- Sale creation writes its initial `ACTIVE` status event with the sale and items. All later status changes write an append-only event atomically with the state change.
- A `CANCELLED` sale is excluded from active sales, revenue, and ordinary performance reports. A return cannot reactivate it.
- Return quantities and cumulative refund value cannot exceed the independently calculated remaining eligible original item quantity/value. The calculated expected amount is authoritative; submitted overrides are rejected. This is a transactional business invariant; a simple row-level `CHECK` cannot enforce an aggregate across multiple return rows.
- D-02 is approved: zero-cent lines and zero-total returns are permitted with strictly positive quantities. D-03 conditional approval applies to zero-value and other exceptional returns.
- D-01 is approved: TZS is the only supported currency. Unsupported currencies and values with more than two decimal places are rejected.
- D-04 proportional integer-TZS-cent allocation from original line subtotals and the largest-remainder algorithm are approved. Application implementation and invariant tests remain pending.
- Sale-cohort and transaction-period reporting definitions are both specified; analytics implementation remains out of scope.
- Customer identification is optional for sales.
- Records are deactivated/cancelled rather than physically deleted when referenced by business history.

## Assumptions

- The checked-in schema dump and prior review notes are the design baseline; the SQL deliverable is a proposed additive migration, not a clean-install dump. Refresh and retain live schema evidence before migration approval.
- Existing role and permission infrastructure is retained. The currently observed role codes are `OWNER`, `MANAGER`, and `SALES_STAFF`; permission grants remain policy data and must be checked by the application.
- Existing `offerings` is the catalog for both products and services. A SKU is optional and unique per business when supplied.
- The business currency is fixed for a sale; stored sale and return values use that currency. Multi-currency conversion is not in this phase.
- `sale_returns` does not introduce an independent currency: a return value derives and must match `sales.currency_code` from the locked original-sale row. The application must reject mismatch or missing original-sale currency.
- Sale `ACTIVE` means valid/posted for ordinary reporting; `CANCELLED` means voided. More detailed payment/fulfillment states are not required.
- The live sale and sale-item constraints require positive payable and line totals. A 100% discount that creates a zero payable or zero line total is therefore out of this design unless the existing schema is separately reconciled.
- A return is a posted refund record or a cancelled return record; payment settlement integrations are not part of this phase.
- MySQL 8.0.46 supports the `CHECK` constraints used in the existing schema and proposed DDL.

## Out of scope

- Authentication changes, user deletion, authorization UI, or database grant changes.
- Inventory, stock movements, warehouses, purchasing, suppliers, or product variants.
- Payments, tax engines, cash drawers, invoices, delivery, and accounting ledgers.
- Analytics dashboards, forecasting, recommendations, ETL, and data warehouse structures.
- Implementing or posting sale corrections; D-05 is a policy and proposed-design decision only, with material business choices still pending.
- Multi-currency exchange rates, customer identity verification, and external integrations.
- Applying the proposed DDL to the live database in this documentation task.
