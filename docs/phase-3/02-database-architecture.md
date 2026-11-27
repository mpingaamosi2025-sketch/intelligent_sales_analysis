# Phase 3 — Database Architecture

## Design and observed baseline

The application remains a PHP modular monolith using MySQL/InnoDB and PDO. The project includes `database/schema/baseline.sql`, a schema dump that contains destructive `DROP TABLE` statements and must never be executed as a validation shortcut. Prior review notes report read-only inspection of a MySQL 8.0.46 database, but the raw `SHOW CREATE TABLE`, `SHOW INDEX`, and `SHOW GRANTS` outputs are not retained as project evidence, and the database inspection tool currently has no configured connection. Claims below must therefore be independently refreshed against the target database before migration approval.

The checked-in baseline defines `users` with `user_id`, `full_name`, `email`, `password_hash`, `account_status`, `created_at`, and `updated_at`; `email` is unique. Earlier read-only grant output reported `SELECT`, `INSERT`, and `UPDATE` on `users`; no raw output is retained here for independent verification. No existing user column is renamed, removed, or altered. The baseline includes the role codes used by the design (`OWNER`, `MANAGER`, and `SALES_STAFF`); target database values still require evidence.

The SQL file is a **proposed forward-only additive migration** for the schema represented by the checked-in baseline and earlier review notes: it adds business description/status and offering SKU, then creates ownership, status-history, and return tables. The current live schema still requires independent verification. This is not a clean install script and has not been applied. Do not run it against a different schema without reconciling versions and reviewing a backup/migration plan.

## Entities and responsibilities

| Entity | Responsibility |
|---|---|
| `users` (existing) | Authenticated identities; preserved unchanged. |
| `businesses` (existing, proposed description/status attributes added) | Tenant root, contact and operational configuration. `business_description` is nullable TEXT; `business_status` is NOT NULL ENUM with default `ACTIVE`. |
| `business_memberships` (existing) | Associates one user with a business and a role/status. Unique `(user_id, business_id)` prevents duplicate memberships. |
| `roles`, `permissions`, `role_permissions`, `membership_permissions` (existing) | Reusable role permissions and per-membership allow/deny overrides. |
| `business_ownerships` (new) | Designates at most one current owner membership per business; each owner is a membership in that same business. |
| `business_ownership_history` (new) | Append-only initial assignments and ownership transfers, with previous/new owner memberships and actor. |
| `categories` (existing) | Optional business-scoped offering classification. |
| `offerings` (existing, optional SKU added) | Product/service catalog, current prices and optional cost; not inventory. |
| `customers` (existing) | Optional business-owned customer directory. |
| `sales` (existing) | Sale header, transaction number, business, creator, optional customer, currency, totals, status, date. |
| `sale_items` (existing) | Sale lines with quantity and historical name/type/price/cost snapshots. The design treats these values as immutable, but the previously observed live account has table-level `UPDATE`; runtime immutability is not currently enforced by that grant. |
| `sale_status_history` (new) | Append-only record of sale status transitions, actor, time, and reason. |
| `sale_returns` (new) | Return header linked to an original sale and creator membership. |
| `sale_return_items` (new) | Partial return quantities and refund values linked to original sale items. |
| `sale_return_status_history` (new) | Append-only return status transitions, actor, time, and reason. |
| `sale_correction_cases` (proposed) | Request and, if eventually posted, distinct correction event linked to one original sale; captures the immutable proposal, required reason, requester, current workflow state, and evidence reference. |
| `sale_correction_status_history` (proposed) | Append-only audit of correction request, decision, and posting transitions, including actor, reason, and UTC time. |

## Relationship and cardinality summary

- A user can have memberships in multiple businesses; each membership belongs to exactly one user and one business.
- A business has many memberships. Its owner is a membership in that business; `business_ownerships.business_id` is its primary key, allowing at most one current owner row. Onboarding must create the owner membership and ownership row in one transaction. The database FK guarantees the same-business membership; the service verifies that the referenced membership role is `OWNER`.
- Onboarding inserts the initial ownership history row with a null previous-owner membership. A transfer updates `business_ownerships` and inserts `business_ownership_history` in the same transaction. Previous, new, and actor memberships must belong to the business.
- A membership has one role; roles and permissions are many-to-many through `role_permissions`. Membership-specific overrides are many-to-many through `membership_permissions`.
- A business has many offerings, customers, categories, and sales. A customer is optional on a sale.
- A sale has one or more sale items and zero or more status-history events and returns.
- Newly created sales insert an initial `sale_status_history` row in the same transaction as the sale and sale items. Newly created returns insert an initial `sale_return_status_history` row in the same transaction as the return header and return items.
- A return has one or more item rows. Each item refers both to its return and to an item on that return’s original sale.
- A return has zero or more status-history events; its initial and subsequent status changes are recorded in `sale_return_status_history` in the same transaction as the status update.
- A sale can have zero or more correction cases. Each case references exactly one original sale and has one or more status-history events. A posted case is a separate correction event, not a mutation to the sale, its items, its status history, or any return.

## Multi-business isolation and authorization

`business_id` is carried through all tenant-scoped facts. Composite foreign keys (for example `(sale_id, business_id)` and `(customer_id, business_id)`) prevent a valid ID from another tenant being attached accidentally. Queries and mutations must still include an authorized `business_id`; foreign keys are an integrity safeguard, not authorization.

The request’s authenticated user ID is resolved to an active membership for the requested business. Authorization then checks the membership status, role/permission policy, and business status. The application must never trust a submitted business ID or use a global role without this membership check. Analytics require the specific analytics permission, with owner/manager grants configured in permission data. Authentication middleware proves identity only; it does not grant access to every business.

Authorization precedence is deny-first:

1. Reject inactive or missing users.
2. Reject inactive or missing businesses.
3. Reject missing, suspended, or revoked memberships.
4. Verify required role and required permission independently; missing permission denies.
5. Explicit membership `DENY` overrides any role-level `ALLOW`.
6. Role or permission overrides cannot bypass required role or membership status checks.

## Normalization and historical facts

User identity, business membership, role/permission catalogs, customer, offering, transaction header, and transaction lines are stored separately. Intentional snapshots on sale lines (`offering_name_snapshot`, `offering_type_snapshot`, `unit_price`, `unit_cost`, line totals) preserve what was sold when catalog data changes. A return records its own quantities, reasons, and amount; it does not rewrite the sale. Return header totals are stored as transaction snapshots and must reconcile to their item rows in the application transaction.

The current offering price is for new sales only. A transaction receipt number (`sale_reference`) is already unique within a business and should remain the human-readable receipt/transaction identifier.

Return item `line_return_amount` is the authoritative refund amount, calculated from the original discounted sale-line value and remaining POSTED quantity/refund pool. `unit_refund_price` is optional descriptive metadata, may be NULL, and if stored may be derived from that historical value for display; it never determines, validates, or replaces `line_return_amount`. Return header totals must equal the sum of their item amounts.

### D-05 controlled sale correction — approved direction, design pending

The Project Owner approved Option A — Controlled Correction. Preserve the original
sale, sale items, status history, and all posted returns. An exceptional correction
must be a separately authorized, reasoned, auditable event linked to the original
sale; it must not overwrite or delete historical financial facts. Ordinary
cancellation remains denied whenever a POSTED return exists. A correction event is
distinct from an ordinary sale, return, and cancellation and does not change the
sale's status by itself.

The proposal adds `sale_correction_cases` and
`sale_correction_status_history` (described in the ERD and data dictionary; no SQL
DDL is being changed). A case carries the original sale/business keys, correction
category, required reason, immutable structured proposed-change payload, requester,
request time, optional evidence reference, and current workflow state. Its history
records every request/decision/posting transition with actor membership, reason, and
UTC time. The case becomes a posted correction event only when its approved proposal
is actually executed. Case content is immutable after submission; an amendment, if
ever permitted, would require a separately controlled case.

Conceptual lifecycle: create request → authorize and approve or reject → separately
authorize and post the approved proposal. Approval is not posting. This is a
proposed control shape, not an approved transition graph: state names, permitted
transitions, rejection finality, requester/approver separation, posting authority,
withdrawal/reversal, duplicate detection, and serialization of concurrent requests
remain Project Owner decisions. Until resolved and implemented, the system must not
execute a correction.

The proposal handles non-financial metadata, amount changes, sale-item/quantity
changes, customer/transaction information, and cases with existing posted returns
as distinct correction categories. This does not approve any category. The
exactly-correctable fields, financial delta and discount calculation, returnable
quantity/value after correction, customer/reference/date reporting effects, and
permitted interactions with already-posted returns remain unresolved.

Posted corrections are not folded into ordinary `sales.total_payable`,
`sale_returns.return_total`, D-04 allocations, or the return eligibility pool by
default. Existing transaction-period reporting remains based on sale date and
return date; sale-cohort reporting remains based on the original sale cohort and
posted returns through an as-of time. A distinct correction measure/reporting
treatment, effective date basis, cohort attribution, and historical snapshot policy
require explicit owner approval. Do not recalculate past reports or posted return
amounts silently.

### Proposed correction integrity and indexing

The correction case must have a restrictive composite reference to the original
`(sale_id, business_id)` and a same-business requester. Status-history rows must
reference their case and same-business actor. Proposed lookup indexes are
`(business_id, sale_id, correction_status, requested_at)` for sale/status review,
`(business_id, requested_by_membership_id, requested_at)` for requester audit,
and `(business_id, correction_id, changed_at)` for history. A unique case key
prevents identifier duplication; no unique "one open case per sale" constraint is
proposed before the owner chooses a conflict policy. Idempotency-key design is also
pending.

The application must enforce final authorization, required reason, valid
type-specific payload, state transitions, non-overlapping correction requests,
immutable evidence, and atomic case/history writes. These are not guaranteed by
the proposed FKs or indexes. The original sale and immutable return records remain
the sources of original financial facts.

To prevent duplicate/conflicting submissions without imposing an unapproved
one-open-case-per-sale rule, the proposed application protocol is to lock the
original sale before evaluating or posting a correction, inspect in-flight cases
and their target fields, then reject or defer an exact duplicate/overlap. A
business-scoped idempotency key may prevent transport retries. The owner must
decide which overlaps may coexist and whether retries are rejected, queued, or
superseded; until then ambiguous conflicts fail closed. These checks are
application-enforced. The sale lock serializes compliant operations but does not
replace a decided conflict policy or guarantee it against noncompliant writers.

## Integrity, transactions, currency, and time

- InnoDB foreign keys use `RESTRICT` on delete/update to preserve history; cancellation/deactivation replaces deletion for historical records.
- D-01 is approved: first-release currency support is TZS only. The existing `DECIMAL(15,2)` monetary storage remains, the only accepted currency code is `TZS`, and values with more than two decimal places are rejected. No rounding or automatic currency conversion is permitted. Other currencies require a separately approved schema and policy change.
- D-03 configuration values are append-only versioned by `business_return_configuration_versions`. Every `sale_returns` row references the configuration version applicable at creation, so later configuration changes cannot alter pending returns.
- The `sale_returns.return_status` column has no SQL default. The application must explicitly set `PENDING_APPROVAL` or `POSTED`; omission or zero/exception approval bypasses are rejected.
- Convert TZS `DECIMAL` monetary values to minor units by reading canonical decimal strings, never PHP floats. Require at most two fractional digits, pad the fractional part to two digits, and form an integer minor-unit string. Reject excess precision rather than silently round.
- Quantities use the existing exact scale of thousandths. Calculations require arbitrary-precision integer arithmetic (GMP), exact integer-string arithmetic with BCMath, or a proven overflow-safe bounded algorithm. Define maximum values and execute boundary tests before implementation; ordinary PHP signed 64-bit multiplication is not safe for unrestricted schema ranges.
- Timestamps are designed as UTC `DATETIME`; every PDO/database connection must establish a UTC MySQL session before transaction work and serialize inputs in UTC. Business timezone is only for display and local reporting-period boundaries. Source inspection of `App\Support\Database::connection()` found no explicit UTC-session setup; no source changes are part of this design task.
- Enforcement categories are distinct:
  - **Database-enforced:** foreign keys, `RESTRICT` actions, unique indexes, and row-level `CHECK` constraints in the proposed DDL.
  - **Application-enforced:** authorization, status transitions, return eligibility and exact expected-refund comparison, discount allocation, monetary/header reconciliation, ownership validation, and append-only transaction sequencing.
  - **Deployment-enforced:** runtime privileges restricting UPDATE/DELETE; the earlier observed table-level UPDATE grants on `sales` and `sale_items` do not enforce immutability.
  - **Connection-enforced:** UTC MySQL session configuration.
- Proposed DDL does not independently guarantee append-only history, immutable snapshot values, or a UTC session. These require effective runtime privileges, application policy, and connection configuration.
- Sale creation, its initial status event, sale items, ownership assignment/history, return creation/items/initial status history, and later status/history changes are atomic transactions.
- Ordinary sale cancellation is blocked when any POSTED return exists. D-05 approves the controlled-correction policy direction but not a cancellation exception or any specific correction type. Any correction execution remains unavailable until the outstanding decisions and implementation controls are approved. No historical sale, return, item, or status-history row is deleted or silently rewritten.
- The database and applications use a mixed lock protocol: compatible shared locks for stable authorization reads, exclusive locks for auth writers and financial rows that are mutated or serialize a sale's return pool. No transaction upgrades a shared authorization lock to exclusive.

### Lock order and concurrency matrix

Locking reads use `SELECT ... FOR SHARE` (S) for dependencies being verified and not modified, and `SELECT ... FOR UPDATE` (X) for records being changed/serialized. Authorization reads after dependency locks are locking/current reads, not older repeatable-read snapshots. Hold all locks until commit or rollback.

| Operation | Records and modes, in deterministic order | Reason and concurrent outcome |
|---|---|---|
| Return creation | Business S; authenticated user S; relevant memberships S by ascending `membership_id`; roles S by ascending `role_id`; permissions S by ascending `permission_id`; applicable current ownership row S; current-read existing permission relationship rows S in sorted key order; resolve/revalidate authorization; original sale X; sale items S by ascending `sale_item_id`; existing posted return headers/items S in ascending identifiers for current aggregation; insert return/header items/history. | Shared authorization locks are compatible across independent requests. The sale X lock serializes return creation, return cancellation, and sale cancellation for this original sale. An over-limit contender waits, then recomputes from the committed POSTED pool and rejects if ineligible. |
| Return cancellation | Same authorization S locks and revalidation; original sale X; sale items S ascending; target return X last; verify it is POSTED, change only its header status, and append history. Do not first S-lock the target return as part of an aggregate. | Serializes with creation and sale cancellation on the original sale; only the target header status changes. Historical return items and amounts remain unchanged. |
| Ordinary sale cancellation | Same authorization S locks and revalidation; original sale X; sale items S ascending; posted return headers/items S for current aggregation; update sale status and append status history only if no POSTED return exists. | Serializes with return operations. If a posted return exists, reject and roll back. |
| Correction request, decision, or posting (proposed) | Same authorization S locks and revalidation; original sale X; inspect in-flight correction cases with current reads in ascending `correction_id`; for an existing case, acquire its X lock only after the sale lock; insert/update the case projection and append correction status history atomically. | Serializes compliant correction requests/postings for one sale and supports conflict checks. Final role policy, state transitions, allowed overlaps, and case status rules remain unresolved; this is an application protocol, not a SQL guarantee. |
| Sale creation | Authorization S locks and revalidation; insert sale, ordered sale items, and initial status-history event in one transaction. | No pre-existing sale row to lock. Unique business/reference key resolves reference races. |
| Ownership transfer | Business X; actor/old-owner/new-owner users S in ascending `user_id`; relevant memberships S in ascending `membership_id`; relevant roles S in ascending `role_id`; relevant permissions S in ascending `permission_id`; current ownership row X; update current owner and append history atomically. | Business X conflicts with every financial operation's business S lock, preventing stale owner authorization. Membership/user/role S locks stabilize the eligibility checks against suspension or role changes. |
| Membership-permission INSERT/UPDATE/DELETE | Business S; membership's user S; membership X; relevant permission X; existing relationship row X if present; perform change. | X locks on stable membership and permission parents synchronize existing and missing override rows with financial authorization S locks. |
| Role-permission INSERT/UPDATE/DELETE | Relevant role X in ascending `role_id`; relevant permission X in ascending `permission_id`; existing relationship row X if present; perform change. | Parent X locks conflict with financial readers' role/permission S locks even when the relationship row does not exist. No fake business/user lock is required for a global role-permission mapping. |
| Membership role/status change | Business S; membership's user S; membership X; old/new role rows X in ascending `role_id`; perform change. | Membership X conflicts with financial membership S; old/new role locks prevent a concurrent role-policy edit from being checked against stale state. |
| User suspension | Target user X. | Blocks financial transactions holding user S across any business for this user; does not lock unrelated users or businesses. |
| Business suspension | Target business X. | Blocks financial transactions holding business S for that tenant; does not block other businesses. |
| Role/permission definition or permission-code change | Target role/permission parent X; when multiple, role IDs then permission IDs sorted ascending. | Conflicts with financial S locks on the same dependencies; global policy changes may briefly pause transactions using that role/permission. |

For return eligibility aggregates, financial writers must acquire the original sale X before changing any return status/items. Return creation and sale cancellation read eligible return headers/items with current/locking reads in deterministic identifier order before summing. Return cancellation does not need an eligibility aggregate; it validates the target's POSTED state only after acquiring the target return X lock last. Never S-lock the target return and then upgrade it to X. The sale X lock is the serialization point; it prevents compliant writers from changing that sale's eligible pool while the aggregate is evaluated. Use business, original-sale, and POSTED predicates. Do not rely on gap locks over a missing return row.

Shared authorization locks are compatible with one another, so independent sales in the same business can proceed concurrently. They conflict with X locks used by suspension, revocation, role/permission changes, or ownership transfer, ensuring revalidation cannot go stale during the financial transaction. Authorization writers take X locks first and never convert a previously acquired S lock; this avoids the classic S-to-X lock-conversion deadlock. Deterministic parent and identifier ordering reduces, but does not eliminate, deadlocks from foreign-key checks, unique-key conflicts, or noncompliant writers. Any retry policy must roll back fully and be narrowly limited to tested transient lock/deadlock errors.

Missing `membership_permissions` or `role_permissions` rows are synchronized by stable parent locks, not by trying to lock a nonexistent child. Every application writer, administrative writer, and job that changes authorization must follow the same parent protocol; MySQL does not automatically impose this application-level protocol. If any writer bypasses it, the stale-authorization guarantee fails. Locking behavior and throughput remain unimplemented and require concurrent tests.

### Discounts and sale totals — D-04 proportional/largest-remainder policy approved

`discount_amount` is a sale-level discount. `allocated_discount` is its per-line
allocation; the schema has no separate line-level discount input. The Project Owner's
approval of proportional allocation from each eligible item's original `line_subtotal`,
using integer TZS cents, remains in force. Let `D` be the discount,
`S = SUM(L_i) > 0` the original sale subtotal, and `L_i` each eligible line subtotal;
the exact share is `D × L_i / S`.

The Project Owner has also approved largest-remainder rounding. Set
`q_i = floor(D × L_i / S)`, `r_i = (D × L_i) mod S`, and
`K = D - SUM(q_i)`; add one cent to the `K` largest remainders, breaking ties by
ascending `sale_item_id`. This replaces independent per-item half-up rounding and
assignment of the full signed residual to the final item. The previous procedure
failed the bounds for four 1-cent items and a 2-cent discount (`[1,1,1,-1]`);
largest remainder produces `[1,1,0,0]` in ascending ID order.

The sale-writing application transaction must verify
`SUM(line_subtotal) = sales.subtotal`,
`SUM(allocated_discount) = sales.discount_amount`, and
`SUM(line_total) = sales.total_payable`; each line total is
`line_subtotal - allocated_discount`. The database does not enforce proportional
calculation or cross-row reconciliation. The checked-in baseline already contains
`sales.discount_amount`, `sale_items.line_subtotal`, `sale_items.allocated_discount`,
and `sale_items.line_total`; no additional D-04 persistence column is needed. Partial
returns use the original recorded discounted `line_total`, never current catalog data.
Integer-cent multiplication at the DECIMAL(15,2) maximum can exceed signed 64-bit
range; use arbitrary-precision or proven overflow-safe arithmetic.

### Reporting perspectives and formulas

All ordinary reports include only ACTIVE sales and POSTED returns whose original sale is ACTIVE. PENDING_APPROVAL, REJECTED, and CANCELLED returns contribute neither money nor returned quantity. A cancelled sale and all returns linked to it are excluded from ordinary net-sales calculations; historical rows remain available for audit. Rejected returns consume no original-sale quantity or refund pool and are never treated as posted-return activity. Convert UTC timestamps to the business timezone only when assigning local date/period boundaries.

| Measure | Transaction-period perspective | Sale-cohort perspective |
|---|---|---|
| Gross sales before discounts | Sum `sales.subtotal` for ACTIVE sales with `sale_date` in the period. | Same sale-date cohort. |
| Sales after discounts | Sum `sales.total_payable` for those sales. | Same sale-date cohort. |
| Posted return value | Sum `sale_returns.return_total` for POSTED returns with `return_date` in the period and an ACTIVE original sale. | Sum POSTED return totals linked to cohort sales, regardless of return date, through an explicit report “as-of” timestamp. |
| Net sales | Sales after discounts recognized in the period minus posted return value recognized in the period. | Cohort sales after discounts minus all qualifying posted returns linked to those cohort sales through the “as-of” timestamp. |
| Value return rate | Period posted return value ÷ period sales-after-discount denominator; report undefined when denominator is zero. | Cohort posted return value ÷ cohort sales-after-discount denominator; report “as of” date and undefined when denominator is zero. |
| Returned quantity | Sum quantities from qualifying POSTED return items by `return_date`. | Sum qualifying POSTED quantities by original sale cohort, regardless of return date. |
| Product performance | Use sale-item snapshots and the same transaction-date basis; show sold quantity/value and posted returned quantity/value separately. | Attribute posted returns to the original sale-item cohort; show gross and net quantities/value. |
| Gross margin | For known-cost sale lines: `line_total - quantity × unit_cost`; aggregate only known-cost lines and show known-cost revenue/cost coverage. | Same formula over cohort lines, with returns shown separately unless cost-reversal policy is approved. |

For a 28 January sale returned on 5 February, transaction-period reporting recognizes the sale in January and the posted return in February; sale-cohort reporting attributes the return to January's original sale cohort. The design stores both dates and links each return item to its original sale item, so both views are possible without rewriting transactions. `unit_cost IS NULL` means margin is unknown, never zero; current catalog cost cannot fill the historical gap. Return-adjusted recognized margin is unresolved because return disposition/cost recovery is not defined and must not be invented as inventory/accounting policy.

## Indexing strategy

Retain existing business-scoped unique keys and indexes. The existing schema already indexes sales by `(business_id, sale_status, sale_date)`, items by sale and offering, and memberships by business/status. Index claims in this document must be checked against the actual DDL in `06-database-schema.sql` before migration approval; a live-schema inspection or an existing table index is not evidence that a proposed table has the corresponding key.

Return eligibility queries filter `sale_returns.business_id`, `original_sale_id`, and `return_status = 'POSTED'`, then join and aggregate `sale_return_items`. The draft includes `(business_id, original_sale_id, return_status)` for this repeated lookup, `(business_id, original_sale_id, return_date)` for date/cohort reporting, `(business_id, return_status, return_date)` for return-period reporting, and `(sale_item_id, original_sale_id, business_id)` for source-item aggregation. The eligibility index is justified by the expected equality predicates but remains untested; confirm with disposable-schema `EXPLAIN` and representative cardinalities before migration approval.

Correction audit queries need the proposed case and history indexes documented above. Their selectivity and the final duplicate/conflict strategy require validation after business decisions; no index or constraint is claimed to guarantee application authorization or conflict semantics.

Ownership and return status-history queries use `(business_id, assigned_at)` and `(business_id, return_id, changed_at)` respectively. Actor indexes support business-scoped audit review.

## Deployment and grants

The DDL intentionally contains no destructive statements or grant changes. The checked-in `database/schema/baseline.sql` is a full schema dump containing `DROP TABLE` statements and must never be executed for Phase 3 validation. MySQL DDL may implicitly commit; any future deployment requires an authorized migration identity, a reviewed versioned procedure, backup, and disposable-copy validation. No migration or privilege change is authorized here.

Earlier read-only `SHOW GRANTS` output reported table-level `SELECT, INSERT, UPDATE` on `users`, `businesses`, `business_memberships`, `sales`, and `sale_items`. The checked-in security review also recorded that output, but the raw result is not retained as a project evidence artifact and could not be refreshed because no database tool connection is configured. Table-level UPDATE on `sales`/`sale_items` does not enforce snapshot immutability. Effective privileges through global/schema grants or active roles must be rechecked from complete raw grant evidence.

Future runtime privilege recommendation, pending separate approval:

- `sales`: `SELECT, INSERT`; `UPDATE(sale_status)` only for the controlled cancellation workflow. No update of totals, identity, tenant, references, dates, currency, customer, or creator.
- `sale_items`: `SELECT, INSERT` only; no UPDATE/DELETE on snapshots or monetary facts.
- `sale_returns`: `SELECT, INSERT`; `UPDATE(return_status)` only if cancellation remains the approved status workflow.
- `sale_return_items`: `SELECT, INSERT` only.
- `business_ownerships`: `SELECT, INSERT`; `UPDATE(membership_id, assigned_by_membership_id, assigned_at)` only for authorized transfer.
- `business_ownership_history`, `sale_status_history`, `sale_return_status_history`: `SELECT, INSERT` only; no UPDATE/DELETE.
- Proposed tables currently have no verified direct runtime grants. Absence of a direct table grant is not proof of no effective access; all global, schema, table, column, and role grants must be evaluated.
- Reconcile existing table-level UPDATE with column-level restrictions by removing/replacing the broad grant before relying on column grants. No runtime account should have DELETE, TRUNCATE, or DDL privileges. Existing authentication privileges remain unchanged absent a separate approval.

Returns do not store a separate currency; their values inherit the original sale currency. D-01 approves TZS only for the first release, and `DECIMAL(15,2)` must reject unsupported currency codes and excess fractional precision.

## Review status and unresolved controls

The design status must be distinguished by control type:

- **Schema/database integrity controls:** composite foreign keys, `RESTRICT` actions, unique indexes, and row checks are represented in the proposed DDL, but not execution-tested.
- **Application authorization controls:** active user/business/membership checks, required-role checks, effective-permission resolution, explicit `DENY` precedence, and revalidation under locks require implementation and executable authorization tests.
- **Application return controls:** remaining quantity/refund pools, exact expected-refund comparison, half-up rounding, overflow-safe arithmetic, D-02 zero-value handling, D-03 pending approval and audit, return-header/item reconciliation, and final-tail allocation require implementation and boundary tests.
- **Discount/reporting controls:** D-04 proportional largest-remainder allocation from original line subtotals is approved; application implementation and reconciliation tests remain pending. Both reporting perspectives remain designed, while return-adjusted margin treatment remains unresolved.
- **Concurrency controls:** the mixed `FOR SHARE`/`FOR UPDATE` protocol, deterministic identifier sorting, deadlock handling, and stale-authorization prevention require executable concurrency tests.
- **Runtime privileges:** the final table and column grants remain pending human and database approval. No migration or runtime grant is assumed.
- **Deployment controls:** disposable-schema execution, migration rollback review, privilege deployment, and final independent verification remain pending.

No critical or high-risk statement is a substitute for evidence. Independent review has not established migration approval, implementation success, test success, or runtime readiness.
