# Phase 3 — Database Security Review

## Scope

This review covers the proposed additive MySQL 8.0.46 DDL and Phase 3 tenancy, authorization, referential-integrity, reporting, and authentication assumptions. Prior review output records read-only schema/grant observations; the current database inspection tool reports no configured connection and raw outputs are not retained as project evidence. The checked-in `database/schema/baseline.sql` is a full schema dump containing `DROP TABLE` statements and must never be executed for validation. No migration, data change, schema change, privilege change, or application-code change was performed.

## Authentication and account separation

The existing `users` table and Phase 1/2 authentication behavior remain unchanged. Password hashes, sessions, CSRF, and login behavior are outside this schema design.

Prior read-only `SHOW GRANTS` output reported these table-level privileges:

- `users`: `SELECT, INSERT, UPDATE`
- `businesses`: `SELECT, INSERT, UPDATE`
- `business_memberships`: `SELECT, INSERT, UPDATE`
- `sales`: `SELECT, INSERT, UPDATE`
- `sale_items`: `SELECT, INSERT, UPDATE`

The raw `SHOW GRANTS` output is not retained as a project artifact and could not be refreshed in this task. These are reported observations, not independently verifiable current privileges. Direct-grant absence does not prove absence of effective global/schema/role privileges. `SHOW GRANTS FOR CURRENT_USER()` plus active-role evidence is needed to evaluate effective permissions. `SHOW GRANTS` establishes privilege facts only; table existence requires `SHOW TABLES` or `information_schema.tables`, definitions require `SHOW CREATE TABLE`, and indexes require `SHOW INDEX`. No privilege change is proposed. Runtime use requires a separate approved privilege decision.

## Multi-tenant isolation

Every proposed tenant-owned fact carries `business_id`. Composite foreign keys keep memberships, sales, sale items, returns, status history, and source records in the same tenant.

Foreign keys are not authorization:

- Every query and mutation must include the authorized `business_id`.
- The authenticated user ID must resolve to an active membership.
- The business and membership must be active.
- The required role or effective permission must be present.
- Submitted tenant IDs must never be authorization evidence.

The authenticated session user is not a business role and must not grant access to another business.

An optional preliminary authorization check may run before transaction start, but it
is not sufficient to authorize a financial write. The financial transaction must
repeat the following final authorization checks only after all universal
authorization dependency locks are acquired:

1. Active authenticated user.
2. Active requested business.
3. Active business membership.
4. Required role or role combination.
5. Effective required permission.
6. Explicit membership `DENY` precedence.

Missing permission denies. A preliminary result may become stale; it must not
permit a mutation unless final locked revalidation succeeds. Submitted business
IDs are never authorization evidence.

## Enforcement classification

- **Database-enforced:** foreign keys, `RESTRICT` deletion/update actions, unique indexes, and MySQL `CHECK` constraints represented in `06-database-schema.sql`.
- **Application-enforced:** authorization resolution, status transitions, return eligibility, monetary reconciliation, ownership-role validation, and append-only transaction sequencing.
- **Deployment-enforced:** effective runtime table/column privileges. The previously reported table-level `UPDATE` on `sales` and `sale_items` does not enforce immutability; no database-enforced immutability is claimed until broad grants are replaced or another effective mechanism is verified.
- **Connection-enforced:** UTC MySQL session timezone configuration for every application database connection.

The proposed SQL does not independently guarantee append-only history, immutable snapshots, or a UTC session. Those controls require application policy, effective runtime/deployment privileges, and connection configuration. Source inspection of `App\Support\Database::connection()` found no explicit UTC-session initialization in that connection factory; no application code was changed.

## Ownership and authorization

`business_ownerships.business_id` is the primary key, limiting a committed business to one current owner row. The composite foreign key ensures the owner membership belongs to the same business.

SQL cannot validate that the membership role is `OWNER`, or that the membership and user are active. Onboarding and transfer mutations must validate these facts transactionally.

Managers require a business-scoped active membership. Role capabilities come from `role_permissions`; `membership_permissions` supplies effective `ALLOW` or `DENY` overrides. Missing or ambiguous permission resolution is deny. Detailed analytics require `ANALYTICS_VIEW`.

Permission resolution follows deny-first precedence: inactive user, inactive business, inactive membership, missing required permission, or explicit membership `DENY` each denies access. A role `ALLOW` never bypasses inactive-user, inactive-business, inactive-membership, or required-role requirements.

`business_ownership_history` preserves initial assignments and later transfers. Ownership updates and history insertion must be atomic, with all owner and actor memberships constrained to the business.

Ownership transfer, current ownership updates, and ownership history insertion must occur in one database transaction. The current `business_ownerships` row update must change `membership_id` and `assigned_by_membership_id`, and must set `assigned_at` through the controlled transfer workflow. `business_id` is the primary key and must not be changed. The history insert must populate `previous_owner_membership_id`, `new_owner_membership_id`, `actor_membership_id`, `transfer_reason`, `business_id`, and `assigned_at`. Initial assignment history uses a null `previous_owner_membership_id`.

## Composite foreign-key integrity

The checked-in `database/schema/baseline.sql` defines these parent unique keys in the corresponding order:

- `business_memberships(membership_id, business_id)`
- `sales(sale_id, business_id)`
- `sale_items(sale_item_id, sale_id, business_id)`
- `offerings(offering_id, business_id)`
- `customers(customer_id, business_id)`

The proposed SQL uses them to constrain ownership, sale creators, status actors, return creators, return source sales, and return source items to the same tenant. This is static comparison with the checked-in dump, not current live-database verification; collect fresh `SHOW CREATE TABLE` output before migration approval.

SQL cannot enforce owner role/activity, original-sale active status, or cross-row return eligibility. These remain application transactions with tenant predicates.

## Historical sale snapshots

The checked-in baseline `sale_items` definition stores offering name/type snapshots, unit price, nullable unit cost, quantity, allocated discount, and line amounts. The proposed design does not change or recalculate these values. Catalog changes must not alter historical sales. However, the previously reported live table-level `UPDATE` privilege on `sale_items` means this immutability is not currently enforced by the known grant set; existing broad UPDATE must be reconciled before relying on database privilege enforcement. `unit_cost IS NULL` means margin is unknown and cannot be backfilled from current catalog data.

### D-04 approved proportional largest-remainder discount allocation

The Project Owner's approval of proportional allocation using integer TZS cents and
original `line_subtotal` weights remains recorded. For eligible items,
`S = SUM(L_i) > 0` and the mathematical share is `D × L_i / S`. The Project Owner
approved largest-remainder rounding: compute `q_i = floor(D × L_i / S)` and
`r_i = (D × L_i) mod S`, then add one cent to the `K = D - SUM(q_i)` items with
largest remainders, breaking ties by ascending `sale_item_id`. This guarantees bounds
and exact reconciliation for `0 <= D <= S`. It supersedes the independent-half-up/
final-item-only residual procedure, which yielded `[1,1,1,-1]` for four 1-cent lines
and a 2-cent discount. The schema already
stores `sales.discount_amount`, `sale_items.line_subtotal`,
`sale_items.allocated_discount`, and `sale_items.line_total`; no additive D-04
financial column is needed. Baseline row CHECK constraints enforce the sale discount
bound, item allocation bounds, and item line equation, but not proportional arithmetic
or header/item aggregate sums. Those remain application-enforced and must be checked
transactionally; application implementation and tests remain pending. A partial return uses the original recorded discounted
`sale_items.line_total` snapshot; it must not recalculate the discount from current
prices, costs, or catalog data.

## Return integrity

Partial and repeated returns are supported because a source sale item can appear in different return records, while an item may appear at most once in one return.

Over-return protection requires:

1. Execute the universal authorization-first lock order before any financial decision.
2. Verify `sale_status = 'ACTIVE'` only after the original sale is locked.
3. Aggregate only `POSTED` return rows after all authorization and financial locks are held.
4. Calculate remaining eligible quantity independently as original sold quantity minus posted returned quantities.
5. Calculate remaining eligible refund independently as original line total minus posted return line amounts.
6. Reject the request if quantity or refund amount exceeds its independent remaining limit.
7. If `unit_refund_price` is stored, derive it only as optional descriptive metadata from the original historical discounted line value, never from current catalog price; it does not determine, validate, or replace `line_return_amount`.
8. Reconcile header and item totals.
9. Insert the return, initial status history, and return items atomically.

For each original sale item:

- `remaining_quantity = sold_quantity - POSTED returned_quantity`.
- `remaining_refund = original discounted line_total - POSTED line_return_amount`.
- Both limits are checked independently.
- A non-final amount is exact half-up proportional allocation from the remaining pool; the final remaining quantity consumes exactly all remaining refund minor units.
- The application computes the expected amount and rejects a client-submitted amount that differs. Clients cannot supply or override authoritative refund values.
- `unit_refund_price` is optional descriptive metadata, may be `NULL`, and never validates or replaces `line_return_amount`.
- Cancelled return rows are excluded from both eligibility aggregates.

D-01 is approved. TZS is the only supported currency for the first release. Monetary fields remain `DECIMAL(15,2)`. The application must reject unsupported currencies and values with more than two decimal places, and must not silently round or convert. Convert TZS database decimal strings to integer minor units with exact string operations. GMP, exact BCMath integer strings, or a proven overflow-safe bounded algorithm is required, together with explicit maxima and boundary tests. No arbitrary-precision implementation or test is claimed.

D-02 and D-03 are approved. Policy C permits zero-value and zero-total returns with strictly positive quantities. Ordinary positive-value returns may be posted by authorized staff. The approval workflow requires a pending state and append-only approval audit record for zero-value returns, threshold-exceeding returns, out-of-period returns, unusual corrections or adjustments, and previously cancelled or otherwise exceptional transactions.

D-03 configuration and status safety corrections:
- Configuration values are append-only versions; every return stores the exact version used at creation.
- Configuration history may not be updated or deleted by runtime application privileges.
- `sale_returns.return_status` has no SQL default. Application creation logic must explicitly set `POSTED` or `PENDING_APPROVAL`.
- `sale_return_approvals` may contain at most one record per return in the proposed DDL; this prevents duplicate/conflicting decisions. Rejected returns are permanently terminal and cannot be resubmitted or reversed.
- Approval records link to the exact status-history row and record approver, decision, reason, and UTC time.
- Rejection and cancellation remain distinct events. `REJECTED` is approved and terminal; `CANCELLED` is a separate event for an applicable posted or otherwise active return.

The Business Owner may approve. A Manager may approve only with the explicitly effective approval permission. Sales Staff cannot approve. The creator and approver must differ. The Business Owner controls the refund-threshold and allowed-return-period configuration; Managers may view it but cannot change it; Sales Staff cannot manage or change it.

Approval of an exceptional category does not authorize a return against a cancelled sale.

Cancelled returns consume neither quantity nor value. Approved zero-value POSTED returns may contribute returned quantity reporting but no monetary return value.

`sale_return_status_history` is intended to be append-only under application policy and runtime privileges; its DDL does not enforce this by itself. Return status updates and history insertion must use the same transaction.

## Sale cancellation

Ordinary cancellation is denied when a POSTED return exists. D-05 approves Option A —
Controlled Correction as the policy direction, not an exception to ordinary
cancellation or authorization to post any specific correction. Preserve every
sale, sale item, return, and existing history row. Until all D-05 decisions are
approved and the workflow is implemented, correction execution is denied.

### D-05 proposed correction authorization and audit controls

The proposed `sale_correction_cases` and `sale_correction_status_history` are
design-only additions. Each case must link to the original sale and business;
requester and every decision/posting actor must be an active membership in that
business. Final authorization must verify the active user, business, membership,
current owner or manager authority as applicable, effective permission, and
explicit `DENY` precedence. Neither a database role nor an FK alone authorizes an
actor. A required reason is captured at request and for each approval, rejection,
or posting transition. Preserve the exact proposal, approver/decision, actor,
timestamps, and evidence reference needed to reconstruct the event.

Permission names such as `SALE_CORRECTION_REQUEST`,
`SALE_CORRECTION_APPROVE`, and `SALE_CORRECTION_POST` are candidates only; no
role assignment or permission is approved. The Project Owner has not decided who
may request, approve, or post; whether an OWNER-only gate or explicitly-permitted
MANAGER applies; whether requester/approver/poster may be the same person; or
whether a separate authority or dual control is required. The return-specific
D-03 creator/approver separation rule and terminal return `REJECTED` policy do
not automatically establish correction workflow rules.

Proposed authorization model for owner review: permit requests only from an
active same-business membership with effective request permission; authorize the
current owner, or a manager with explicit effective approval permission, to
approve/reject; require fresh explicit posting permission for execution.
Confirm ownership through `business_ownerships` and use the existing
deny-first user/business/membership/permission checks at each stage. Recommend
that a requester cannot approve their own request. Whether the poster must also
differ from requester or approver remains open. These are recommendations only;
no role or permission grants are approved.

The proposed case/status-history foreign keys and indexes can support
same-business references and audit retrieval. SQL cannot ensure actor authority,
valid transitions, append-only updates, immutable payloads, required meaningful
reasons, payload-to-sale consistency, or duplicate/conflicting-request prevention.
Those are application/deployment controls, not guaranteed by DDL. Do not rely on
the proposed index as a business-level concurrency safeguard. The conflict policy
and serialization protocol require approval and testing.

Proposed duplicate/conflict safeguard: serialize case creation and posting on the
original sale row, then check in-flight cases and their target fields under that
lock; use a business-scoped idempotency key if approved for retry deduplication.
An unresolved overlap is rejected fail-closed. A database index is for lookup,
not proof that semantic conflicts are prevented. Allowing multiple non-overlapping
open cases, resolving overlapping cases, and superseding requests remain owner
decisions; the locking/check protocol remains application-enforced.

Posting an approved correction must be atomic with its status-history event and
must preserve the source sale and return facts. Approval is not posting. Existing
sale and return status-history tables remain independent; a correction event
must not be represented as a sale-status or return-status transition. No
correction execution, permission, privilege, migration, or code change is
authorized by this proposed design.

The corrected protocol uses compatible shared locks for authorization state and exclusive locks for records that are mutated or serialize a sale's eligibility pool:

1. Optional preliminary authorization may occur before the transaction but cannot authorize a financial write.
2. Begin a transaction and establish the UTC MySQL session.
3. Acquire `SELECT ... FOR SHARE` on the business, authenticated user, relevant memberships ascending by `membership_id`, roles ascending by `role_id`, permissions ascending by `permission_id`, and any current ownership row used in authorization. Read existing `membership_permissions` and `role_permissions` with locking/current reads after parent locks.
4. Resolve final authorization after all authorization dependency locks. Revalidate user, business, membership, required role, effective permission, and explicit membership DENY precedence. Missing rows or permission deny.
5. Acquire `SELECT ... FOR UPDATE` on the original sale using its ID and authorized `business_id`.
6. Acquire `SELECT ... FOR SHARE` on relevant sale-item snapshot rows ascending by `sale_item_id`.
7. For return creation or sale cancellation, read eligible return headers/items with locking/current reads in deterministic `return_id`/`return_item_id` order; aggregate only POSTED returns for this tenant and original sale. Return cancellation does not require that aggregate.
8. For return cancellation, acquire `SELECT ... FOR UPDATE` on the target return last (do not first acquire a shared lock on it), verify it is POSTED and belongs to the locked sale/business, then change its status and append status history atomically.
9. For ordinary sale cancellation, reject if any POSTED return exists. Otherwise update sale status and append `sale_status_history` atomically.
10. Keep all locks until commit or rollback; roll back every failure.

The full operation/record lock matrix is in `02-database-architecture.md`. Shared authorization locks are compatible among independent financial transactions; the original sale X lock serializes only operations affecting that sale's return pool. Business/user/membership/role/permission changes acquire X locks on their stable parent records from the beginning and wait for affected financial readers. Never upgrade an authorization S lock to X in the same transaction; writers that need X acquire it first, avoiding S-to-X conversion deadlocks. Deterministic parent order and ascending identifiers reduce, but do not eliminate, deadlocks.

Authorization writers synchronize missing relationship rows using parents, not a nonexistent row:

- Membership-permission INSERT/UPDATE/DELETE: business S; membership's user S; membership X; permission X; then existing override row X if present. Sort all membership and permission IDs.
- Role-permission INSERT/UPDATE/DELETE: role X, then permission X, each ID set ascending; existing relationship row X if present. These are global mappings, so no unrelated business/user/membership locks are invented.
- Membership role change: business S; user S; membership X; old/new roles X sorted ascending.
- Membership suspension/revocation: business S; user's row S; membership X; current role X. For a role change, lock old/new role rows X in ascending `role_id` order. Preserve business, user, membership, then role ordering.
- User suspension/disable: target user X.
- Business suspension/closure: target business X.
- Ownership transfer: business X first, relevant users/memberships/roles/permissions in the shared-lock dependency order for eligibility validation, then current `business_ownerships` row X and atomic update/history insert.
- Role/permission definition changes: relevant role/permission parents X in deterministic order.

Financial authorization reads lock the same stable parent rows in S mode. The shared parent locks let independent transactions continue concurrently while blocking relevant auth writers. Parent locking protects absent override/mapping rows only if every application, administrative, and background writer uses the same protocol; MySQL does not automatically enforce this application-level rule. All authorization checks after lock acquisition must be current/locking reads, not stale consistent-snapshot reads.

For return eligibility aggregates, the original sale X lock is the serialization point. All compliant return creation, return cancellation, and sale cancellation writers must acquire it before changing/reading eligibility facts. Use current reads for POSTED header/item rows after taking the sale lock; do not rely on gap locks over missing return rows. Roll back before any retry; if later tests approve retries, limit them to MySQL deadlock `1213` or lock wait timeout `1205` and a bounded attempt count. Never retry authorization, tenant, currency, status, or validation errors. The protocol is a design proposal, not implemented or concurrency-tested.

The SQL must not use `ROUND(quantity * unit_refund_price, 2)`: the unit is optional descriptive metadata. The application calculates the authoritative expected line refund from original discounted `line_total` and the remaining POSTED quantity/refund pool. Reject a submitted amount unless it exactly equals the expected amount; clients cannot override it. Header total must equal the sum of item amounts. Manual refund adjustments require a separate approved/audited policy.

Counterexample for two-decimal unit prices:

- Quantity: 2.001 units.
- Line refund: 1 cent.
- No cent-denominated unit price in `DECIMAL(...,2)` satisfies a correct cent rounding result.

The actual required unit is approximately 0.004997501... currency units. A two-decimal unit would have to be 0.00 or 0.01; neither is authoritative.

Six- or twelve-decimal unit storage improves display precision but the cent allocation is what determines financial validity. This design does not reject a valid cent line solely because unit metadata is not exact.

## Cancellation behavior

Cancelled sales and sale items remain stored and are excluded from ordinary sales and revenue. A new or posted return cannot target a cancelled sale.

Cancelled returns remain stored and are excluded from posted-return sums and eligibility. Neither cancellation operation deletes history or reactivate a sale.

## Monetary precision and reporting

Money uses `DECIMAL(15,2)` and quantities use `DECIMAL(12,3)`. Binary floating point is not used for money.

- Gross sales before discounts: sum active-sale `subtotal`.
- Sales after discounts: sum active-sale `total_payable`.
- Posted returns: sum posted return totals linked to active original sales.
- Transaction-period net sales: active-sale `total_payable` grouped by `sale_date`, less qualifying POSTED return totals grouped by `return_date`.
- Sale-cohort net sales: active-sale `total_payable` for a sale-date cohort, less qualifying POSTED returns linked to that cohort through an explicit report as-of time.
- Only `POSTED` returns reduce net sales.
- `CANCELLED` returns contribute neither returned quantity nor monetary refund totals.
- Returns linked to `CANCELLED` original sales are excluded from net sales.
- Product and margin calculations use sale-item snapshots.
- Gross margin may be estimated only where historical `unit_cost` is known; NULL cost means unknown. Return-adjusted margin treatment is unresolved.

All application database connections must use UTC sessions. UTC is used for storage and input serialization. Business timezone conversion is reserved for display and reporting period boundaries.

D-01 is approved: TZS is the only supported first-release currency. `DECIMAL(15,2)` supports that two-fractional-digit currency. Unsupported currency codes and excess scale must be rejected. Integer minor units and integer thousandths do not by themselves guarantee arithmetic safety. PHP signed 64-bit integer multiplication is not acceptable for unrestricted `DECIMAL(15,2)` and `DECIMAL(12,3)` values. Implementation must use verified GMP arbitrary precision, BCMath with exact integer-string arithmetic, or a mathematically proven overflow-safe bounded algorithm with explicit maximum-value checks.

Half-up rounding and exact halfway cases must be executable-tested. Required
test boundaries include ordinary allocations, exact `.5` cases, maximum permitted
minor units and thousandths, zero-minor-unit allocations under any approved future policy,
cancellation-restored eligibility, final-tail allocations, repeated cancellations,
and subsequent returns.

No implementation or test evidence is claimed by this document. Binary floating
point is not acceptable for money or eligibility calculations. Refund currency
must equal the original sale currency.

Cross-currency totals require a separately designed conversion policy.

## Referential deletion

All proposed and related foreign keys use `RESTRICT`. The design uses cancellation/deactivation instead of deletion for historical records.

## Query indexing

The draft explicitly defines indexes for ownership lookup, sale-status history, return headers, eligibility aggregation, return-item lookup, and return-status history. Static inspection of the checked-in baseline shows candidate existing keys for business-scoped composite FKs and business/date/item queries; target-live `SHOW INDEX` evidence is unavailable in this task. The draft's `(business_id, original_sale_id, return_status)` index matches the eligibility filter pattern and is included as a justified but untested recommendation. Validate using representative disposable-schema `EXPLAIN` and data cardinalities before migration approval. Do not claim it exists live.

## SQL compatibility

Static comparison with the checked-in `database/schema/baseline.sql` indicates that the proposed parent keys use unsigned BIGINTs and matching composite column order for `business_memberships(membership_id,business_id)`, `sales(sale_id,business_id)`, `sale_items(sale_item_id,sale_id,business_id)`, `offerings(offering_id,business_id)`, and `customers(customer_id,business_id)`. The proposed status enums and DECIMAL declarations are internally aligned with that baseline. This checked-in dump contains `DROP TABLE` statements and is not safe to execute.

The current database client returned “Connection not found.” The proposed migration was not executed, and no disposable-copy validation was performed. Prior review notes report live MySQL 8.0.46 and parent-key/grant inspection, but raw `SHOW CREATE TABLE`, `SHOW INDEX`, and `SHOW GRANTS` output is not retained as a project artifact; current live facts remain independently unverified.

Evidence categories:

- **Checked-in schema evidence:** `database/schema/baseline.sql`; static source only, not proof of current live schema.
- **Earlier reported observations:** live grants and parent keys described in prior review output; raw results are not attached/retained for independent reproduction.
- **Proposed DDL:** `06-database-schema.sql`; no claim of execution or successful compatibility test.
- **Outstanding:** fresh `SHOW TABLES`/`information_schema.tables`, `SHOW CREATE TABLE`, `SHOW INDEX`, complete `SHOW GRANTS FOR CURRENT_USER()` and active roles, disposable-copy DDL execution, and EXPLAIN testing.

## Privilege matrix

No `GRANT` or `REVOKE` statement is included or executed. "Current reported" below means prior `SHOW GRANTS` output, not a freshly retained independent evidence artifact. Effective privileges through global/schema grants or active roles are outstanding for every object. Future privileges are recommendations only. `SELECT` without a column list means all columns; INSERT and UPDATE column lists are exact recommendations. Auto-generated primary keys are omitted from INSERT lists.

| Database object | Current privilege evidence | Proposed runtime privilege | Purpose / protected columns | Approval and enforcement status |
|---|---|---|---|---|
| `users` | Reported `SELECT, INSERT, UPDATE` | Preserve existing Phase 2 table-level `SELECT(all), INSERT(all), UPDATE(all)`; no DELETE and no Phase 3 change | Authentication identity; do not alter authentication schema/behavior | Mandated unchanged. Current output needs evidence refresh; no claim of immutability. |
| `businesses` | Reported `SELECT, INSERT, UPDATE` | `SELECT(all)`; `INSERT(business_name, business_description, business_type, currency_code, timezone, contact_information, business_status, created_at)`; column-limited `UPDATE(business_name, business_description, business_type, currency_code, timezone, contact_information, business_status, updated_at)` only if business editing is approved | `business_id` auto-generated; `updated_at` auto-maintained; `created_at` insert only | Broad current UPDATE is not narrowed by this design; least privilege pending. |
| `business_memberships` | Reported `SELECT, INSERT, UPDATE` | `SELECT(all)`; `INSERT(user_id, business_id, role_id, membership_status, joined_at)`; column-limited `UPDATE(role_id, membership_status)` for approved membership workflows | `membership_id` auto-generated; `user_id`, `business_id`, and `joined_at` immutable after creation | Existing broad UPDATE remains; future narrowing/approval outstanding. |
| `roles`, `permissions`, `role_permissions`, `membership_permissions` | Not evidenced in retained grant output | Runtime `SELECT` only; authorization administration through a separately approved controlled identity | Relationship mutations require the lock protocol; no runtime DDL | Current/effective privileges and admin workflow unverified/pending. |
| `offerings` | Not evidenced in retained grant output | `SELECT(all)`; `INSERT(business_id, category_id, offering_type, offering_name, sku, description, default_unit_price, unit_cost, offering_status, created_at)`; column-limited `UPDATE(category_id, offering_type, offering_name, sku, description, default_unit_price, unit_cost, offering_status, updated_at)` only if catalog editing is approved | `offering_id` auto-generated; `business_id` and `created_at` not update targets; `updated_at` auto-maintained | Existing/effective grants unverified; no privilege change proposed or applied. |
| `sales` | Reported table-level `SELECT, INSERT, UPDATE` | `SELECT(all), INSERT`; `UPDATE(sale_status)` only | Insert: `business_id, customer_id, created_by_membership_id, sale_reference, sale_date, currency_code, subtotal, discount_amount, total_payable, sale_status, notes, created_at`. Update only `sale_status`; other header/monetary facts immutable. | Existing table-level UPDATE defeats this proposed restriction until replaced. No current DB-enforced immutability. |
| `sale_items` | Reported table-level `SELECT, INSERT, UPDATE` | `SELECT(all), INSERT` only | Insert: `sale_id, business_id, offering_id, offering_name_snapshot, offering_type_snapshot, quantity, unit_price, unit_cost, line_subtotal, allocated_discount, line_total, created_at`. No UPDATE/DELETE; `sale_item_id` auto-generated. | Existing table-level UPDATE defeats immutability until replaced. No current DB-enforced immutability. |
| `business_ownerships` | New proposed object; earlier output did not report a direct grant | `SELECT(all), INSERT`; `UPDATE(membership_id, assigned_by_membership_id, assigned_at)` only | Insert: `business_id, membership_id, assigned_by_membership_id, assigned_at`; `business_id` is PK and never updated | Effective global/schema/role access unverified; approval pending. |
| `business_ownership_history` | New proposed object; earlier output did not report a direct grant | `SELECT(all), INSERT` only | Insert: `business_id, previous_owner_membership_id, new_owner_membership_id, actor_membership_id, transfer_reason, assigned_at`; no UPDATE/DELETE | Append-only not enforced until effective grants and application policy verified. |
| `sale_status_history` | New proposed object; earlier output did not report a direct grant | `SELECT(all), INSERT` only | Insert: `sale_id, business_id, previous_status, new_status, changed_by_membership_id, change_reason, changed_at`; no UPDATE/DELETE | Append-only not enforced until effective grants and application policy verified. |
| `sale_returns` | New proposed object; earlier output did not report a direct grant | `SELECT(all), INSERT`; `UPDATE(return_status)` only for approved cancellation | Insert: `original_sale_id, business_id, created_by_membership_id, return_reference, return_date, return_status, reason, return_total, created_at`; no updates to identity/financial fields | Approval/status workflow and effective access pending. |
| `sale_return_items` | New proposed object; earlier output did not report a direct grant | `SELECT(all), INSERT` only | Insert: `return_id, original_sale_id, sale_item_id, business_id, quantity, unit_refund_price, line_return_amount, reason, created_at`; no UPDATE/DELETE | Append-only/immutability not enforced until effective grants and application policy verified. |
| `sale_return_status_history` | New proposed object; earlier output did not report a direct grant | `SELECT(all), INSERT` only | Insert: `return_id, business_id, previous_status, new_status, changed_by_membership_id, change_reason, changed_at`; no UPDATE/DELETE | Append-only not enforced until effective grants and application policy verified. |
| `business_return_configuration_versions` | New proposed object; no direct grant | `SELECT(all)` for authorized Owner/Manager viewers; append-only `INSERT` only for an approved Business Owner control identity; no UPDATE/DELETE | Sales Staff cannot view configuration-management state; runtime and admin identities remain unapproved | Configuration ownership, historical immutability, and effective grants require implementation and approval. |
| `sale_return_approvals` | New proposed object; no direct grant | `SELECT(all), INSERT` only | Append-only decision, approver membership, UTC time, and reason; no UPDATE/DELETE | Approver permission, creator/approver separation, and effective grants require implementation and approval. |
| `sale_correction_cases` | New proposed object; no grant evidence | `SELECT, INSERT`; narrowly controlled status update only if the final workflow requires a current-state projection | Insert immutable original-sale link, requester, reason, proposal, and evidence reference; updates to submitted proposal are prohibited | Object, permission model, any status-write mechanism, effective grants, and append-only protection are proposed only; no grant change authorized. |
| `sale_correction_status_history` | New proposed object; no grant evidence | `SELECT, INSERT` only | Append-only request/decision/posting audit with same-business actor, reason, and UTC time | Append-only protection and actor authorization require application/deployment controls and separate approval. |

`sale_id`, `sale_item_id`, `return_id`, `return_item_id`, `ownership_history_id`, `status_history_id`, and `return_status_history_id` are auto-generated primary keys in their respective existing/proposed tables and are not application insert/update targets. `updated_at` appears in the proposed update lists for `businesses` and `offerings`, where it exists in the checked-in baseline; no unverified `updated_at` column is assumed for other tables. No runtime account should have DELETE, TRUNCATE, or DDL privileges. Existing table-level UPDATE grants on `sales` and `sale_items` must be removed/replaced before column-limited recommendations can be effective; column grants do not narrow an existing table-level grant. No privilege change has been applied.

A separate migration identity may receive only the approved DDL capabilities needed during a controlled migration window (`ALTER` for `businesses`/`offerings`, `CREATE`/`INDEX` for proposed objects, and required `REFERENCES` privileges). It must not be used by the runtime application. Exact current deployment-account privileges are unverified, and this is a recommendation only.

## Findings

### Schema-level safeguards represented in the DDL

- Business-scoped composite foreign keys are represented for ownership, sale, sale-item, return, and history relationships.
- `RESTRICT` deletion and update actions preserve historical records.
- Ownership and status-history table structures are represented; DDL alone does not make them append-only.
- D-02 permits nonnegative return monetary values while return quantities remain strictly positive. D-03 requires pending approval and append-only approval audit evidence for exceptional returns.
- The proposed DDL contains no DROP, DELETE, TRUNCATE, or GRANT statements.

These safeguards are structural only. They have not been execution-tested in a disposable copy.

### Application controls pending implementation

- Active user, business, membership, required-role, permission, and explicit-DENY revalidation.
- Remaining-quantity and remaining-minor-unit return aggregation.
- Overflow-safe GMP, BCMath, or proven bounded arithmetic.
- Half-up rounding and the approved D-02/D-03 zero-value and approval workflow.
- D-01 implementation of TZS-only validation and two-decimal exact arithmetic.
- D-04 proportional largest-remainder sale discount allocation and exact reconciliation.
- Atomic initial status-history insertion.
- Header/item reconciliation and append-only status transitions.
- Membership and ownership state revalidation during financial transactions.
- Ownership transfer, current ownership update, and ownership history insertion in one transaction.

### Concurrency controls pending executable tests

- Universal authorization/financial lock order.
- Deterministic membership and role/permission identifier ordering.
- Sale and sale-item lock serialization.
- Target-return locking for cancellation.
- Deadlock and lock-wait retry behavior.
- State changes during a financial transaction.
- Concurrent return transactions attempting to exceed eligible quantity or refund amount must reject exactly one or both contenders, without partial inserts or eligibility leakage.
- Concurrent return creation and sale cancellation must serialize; ordinary cancellation must fail if a POSTED return exists or creation wins atomically against the original sale.
- Membership revocation racing with a financial operation must prevent stale authorization and roll back the financial transaction.
- Ownership transfer racing with financial authorization must prevent the transfer or financial operation from using stale membership/role state and must leave current ownership and history atomic.
- Before every deadlock or lock-timeout retry, the complete transaction must be rolled back, including no retained row locks or partial inserts. A retry may occur only for the documented lock/deadlock error after rollback.

### Runtime privilege decisions awaiting approval

- Proposed table and column privileges remain recommendations only; current effective privileges are unverified.
- `sale_items`, return-item snapshots, and all history tables require runtime non-update/non-delete enforcement; earlier reported table-level `UPDATE` on `sale_items` must be reconciled.
- Return status and current ownership updates require narrowly limited UPDATE privileges; earlier reported table-level `UPDATE` on `sales` must be reconciled.
- D-05 correction case/history privileges and authorization remain proposed only; determine whether a case status projection needs any update permission without granting mutation rights to the immutable proposal or audit history.
- Absence of a direct table grant in reported output does not establish table absence or lack of effective global/schema/role access.

### Deployment controls awaiting approval

- D-01 through D-04 business decisions and D-04 largest-remainder rounding are approved; D-04 application implementation and reconciliation tests remain pending technical evidence.
- D-05 Option A policy direction is approved. Correction scope, lifecycle transitions, authorization/separation of duties, financial and return-eligibility effects, reporting, conflict policy, and evidence retention remain separate pending decisions; the proposal is not implementation-ready.
- Treatment of NULL historical cost and return-adjusted gross margin.
- Disposable-copy DDL execution.
- Migration rollback and effective privilege verification.
- Independent database and concurrency review.
- Deployment confirmation that UTC sessions are configured and append-only privileges are effective.

No absence of critical findings establishes production readiness. Phase 3 remains unapproved until the pending controls, evidence, and policy decisions are resolved. No migration, grants, locking implementation, concurrency-test success, or approval is claimed.
