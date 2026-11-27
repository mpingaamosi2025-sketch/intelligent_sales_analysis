# Phase 3 — Data Dictionary

This dictionary covers every column in the domain and authorization entities shown in the ER diagram. Existing definitions are transcribed from the checked-in `database/schema/baseline.sql` and prior review notes; raw live-schema evidence is not retained and current live verification remains outstanding. `business_description`, `business_status`, `offerings.sku`, and the history/return tables are proposed additions. Timestamps are designed as UTC `DATETIME`; every application database session must establish UTC. `AUTO_INCREMENT` applies to surrogate primary keys where shown. Composite uniqueness and foreign-key details are in `06-database-schema.sql`.

## `users` — existing, unchanged

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `user_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Stable authenticated user identifier. |
| `full_name` | `VARCHAR(150)` | No / none | — | Display name of the user. |
| `email` | `VARCHAR(190)` | No / none | Unique | Login identity; unique across the system. |
| `password_hash` | `VARCHAR(255)` | No / none | — | Existing password hash; authentication-managed. |
| `account_status` | `ENUM('ACTIVE','SUSPENDED','DISABLED')` | No / `ACTIVE` | — | Account-level access gate, separate from business membership. |
| `created_at` | `DATETIME` | No / current timestamp | — | Account creation time. |
| `updated_at` | `DATETIME` | No / current timestamp, auto-update | — | Last account update time. |

## `businesses` — existing, add two columns

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `business_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Tenant identifier. |
| `business_name` | `VARCHAR(180)` | No / none | — | Business display/legal name. |
| `business_description` | `TEXT` | Yes / `NULL` | — | Optional summary; proposed additive column. |
| `business_type` | `ENUM('PRODUCT_ONLY','SERVICE_ONLY','MIXED')` | No / none | — | Existing classification of catalog focus. |
| `currency_code` | `CHAR(3)` | No / `TZS` | — | Default business currency; existing uppercase ISO-like code check. |
| `timezone` | `VARCHAR(64)` | No / `Africa/Dar_es_Salaam` | — | Business timezone for display and calendar periods. |
| `contact_information` | `VARCHAR(255)` | Yes / `NULL` | — | Existing optional business contact details. |
| `business_status` | `ENUM('ACTIVE','SUSPENDED','CLOSED')` | No / `ACTIVE` | — | Proposed operational state; preserve history rather than deleting. |
| `created_at` | `DATETIME` | No / current timestamp | — | Business creation time. |
| `updated_at` | `DATETIME` | No / current timestamp, auto-update | — | Last business update time. |

## `roles` — existing

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `role_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Role identifier. |
| `role_code` | `VARCHAR(50)` | No / none | Unique | Stable role key; observed values include `OWNER`, `MANAGER`, `SALES_STAFF`. |
| `role_name` | `VARCHAR(100)` | No / none | — | Human-readable role name. |
| `description` | `VARCHAR(255)` | Yes / `NULL` | — | Role summary. |

## `permissions` — existing

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `permission_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Permission identifier. |
| `permission_code` | `VARCHAR(100)` | No / none | Unique | Stable capability key, e.g. `ANALYTICS_VIEW`. |
| `description` | `VARCHAR(255)` | Yes / `NULL` | — | Permission purpose. |

## `role_permissions` — existing

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `role_id` | `BIGINT UNSIGNED` | No / none | PK, FK → `roles.role_id` | Role receiving the permission. |
| `permission_id` | `BIGINT UNSIGNED` | No / none | PK, FK → `permissions.permission_id` | Capability granted to the role. |

## `business_memberships` — existing

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `membership_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Business-scoped identity for a user’s membership. |
| `user_id` | `BIGINT UNSIGNED` | No / none | FK → `users.user_id` | Existing user account. |
| `business_id` | `BIGINT UNSIGNED` | No / none | FK → `businesses.business_id` | Tenant the membership grants access to. |
| `role_id` | `BIGINT UNSIGNED` | No / none | FK → `roles.role_id` | Membership role; authorization is per business. |
| `membership_status` | `ENUM('ACTIVE','SUSPENDED','REVOKED')` | No / `ACTIVE` | — | Business-level access state. |
| `joined_at` | `DATETIME` | No / current timestamp | — | Membership creation time. |

## `membership_permissions` — existing

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `membership_id` | `BIGINT UNSIGNED` | No / none | PK, FK → `business_memberships.membership_id` | Membership whose permission is adjusted. |
| `permission_id` | `BIGINT UNSIGNED` | No / none | PK, FK → `permissions.permission_id` | Permission being adjusted. |
| `permission_effect` | `ENUM('ALLOW','DENY')` | No / none | — | Membership-specific permission override. |

## `business_ownerships` — proposed

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `business_id` | `BIGINT UNSIGNED` | No / none | PK, FK → `businesses.business_id` | Also enforces at most one current ownership row per business. |
| `membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `business_memberships(membership_id,business_id)` | Owner membership in this same business; service verifies role `OWNER`. |
| `assigned_by_membership_id` | `BIGINT UNSIGNED` | Yes / `NULL` | Composite FK → `business_memberships(membership_id,business_id)` | Membership assigning ownership; null for initial owner setup. |
| `assigned_at` | `DATETIME` | No / current timestamp | — | Time current ownership was assigned. Ownership transfers are audited. |

## `business_ownership_history` — proposed

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `ownership_history_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Ownership event identifier. |
| `business_id` | `BIGINT UNSIGNED` | No / none | FK → `businesses.business_id` | Tenant whose ownership changed. |
| `previous_owner_membership_id` | `BIGINT UNSIGNED` | Yes / `NULL` | Composite FK → `business_memberships(membership_id,business_id)` | Previous owner; null for initial assignment. |
| `new_owner_membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `business_memberships(membership_id,business_id)` | Membership assigned as owner. |
| `actor_membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `business_memberships(membership_id,business_id)` | Authorized membership performing assignment or transfer. |
| `transfer_reason` | `VARCHAR(500)` | Yes / `NULL` | — | Optional reason for initial assignment or transfer. |
| `assigned_at` | `DATETIME` | No / current timestamp | — | UTC assignment or transfer time. |

## `categories` — existing

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `category_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Category identifier. |
| `business_id` | `BIGINT UNSIGNED` | No / none | FK → `businesses.business_id` | Tenant owning this category. |
| `category_name` | `VARCHAR(120)` | No / none | — | Business-scoped category label. |
| `description` | `VARCHAR(255)` | Yes / `NULL` | — | Optional category description. |
| `category_status` | `ENUM('ACTIVE','INACTIVE')` | No / `ACTIVE` | — | Prevents use in new catalog operations when inactive. |
| `created_at` | `DATETIME` | No / current timestamp | — | Category creation time. |

## `offerings` — existing, add SKU

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `offering_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Product/service identifier. |
| `business_id` | `BIGINT UNSIGNED` | No / none | FK → `businesses.business_id` | Tenant owning the offering. |
| `category_id` | `BIGINT UNSIGNED` | Yes / `NULL` | Composite FK → `categories(category_id,business_id)` | Optional category in the same business. |
| `offering_type` | `ENUM('PRODUCT','SERVICE')` | No / none | — | Distinguishes product from service. |
| `offering_name` | `VARCHAR(180)` | No / none | — | Current catalog name. |
| `sku` | `VARCHAR(80)` | Yes / `NULL` | Unique with `business_id` when non-NULL | Optional business-scoped product code; proposed additive column. |
| `description` | `TEXT` | Yes / `NULL` | — | Optional catalog description. |
| `default_unit_price` | `DECIMAL(15,2)` | No / none | — | Current selling price for future sales only. |
| `unit_cost` | `DECIMAL(15,2)` | Yes / `NULL` | — | Optional current unit cost; not inventory valuation. |
| `offering_status` | `ENUM('ACTIVE','INACTIVE')` | No / `ACTIVE` | — | Catalog availability for new sales. |
| `created_at` | `DATETIME` | No / current timestamp | — | Catalog record creation time. |
| `updated_at` | `DATETIME` | No / current timestamp, auto-update | — | Last catalog update time. |

## `customers` — existing

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `customer_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Customer identifier. |
| `business_id` | `BIGINT UNSIGNED` | No / none | FK → `businesses.business_id` | Tenant owning the customer profile. |
| `customer_name` | `VARCHAR(150)` | No / none | — | Customer display name when recorded. |
| `phone_number` | `VARCHAR(30)` | Yes / `NULL` | — | Optional contact detail. |
| `email` | `VARCHAR(190)` | Yes / `NULL` | — | Optional contact detail; not globally unique. |
| `notes` | `TEXT` | Yes / `NULL` | — | Optional business notes. |
| `customer_status` | `ENUM('ACTIVE','INACTIVE')` | No / `ACTIVE` | — | Soft availability state. |
| `created_at` | `DATETIME` | No / current timestamp | — | Customer creation time. |
| `updated_at` | `DATETIME` | No / current timestamp, auto-update | — | Last customer update time. |

## `sales` — existing

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `sale_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Sale identifier. |
| `business_id` | `BIGINT UNSIGNED` | No / none | FK → `businesses.business_id` | Tenant owning the sale. |
| `customer_id` | `BIGINT UNSIGNED` | Yes / `NULL` | Composite FK → `customers(customer_id,business_id)` | Optional same-business customer. |
| `created_by_membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `business_memberships(membership_id,business_id)` | Authorized membership recording the sale. |
| `sale_reference` | `VARCHAR(60)` | No / none | Unique with `business_id` | Human-readable receipt/transaction number. |
| `sale_date` | `DATETIME` | No / current timestamp | — | Business transaction time, stored in UTC. |
| `currency_code` | `CHAR(3)` | No / none | — | Currency used for immutable transaction amounts. |
| `subtotal` | `DECIMAL(15,2)` | No / none | — | Sum of line subtotals before discount. |
| `discount_amount` | `DECIMAL(15,2)` | No / `0.00` | — | Approved D-04 sale-level discount in TZS; baseline row CHECK requires `0 <= discount_amount <= subtotal`. Exact reconciliation to item allocations is an application-enforced cross-row invariant, not a SQL CHECK. |
| `total_payable` | `DECIMAL(15,2)` | No / none | — | Sale total after discount; stored transaction amount. |
| `sale_status` | `ENUM('ACTIVE','CANCELLED')` | No / `ACTIVE` | — | Reporting state; cancelled rows are retained and excluded from active-sale calculations. |
| `notes` | `TEXT` | Yes / `NULL` | — | Optional sale notes. |
| `created_at` | `DATETIME` | No / current timestamp | — | Record creation time. |
| `updated_at` | `DATETIME` | No / current timestamp, auto-update | — | Last sale header update time. |

## `sale_items` — existing

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `sale_item_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Sale line identifier. |
| `sale_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `sales(sale_id,business_id)` | Parent sale. |
| `business_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `sales` and `offerings` | Tenant consistency for line and offering. |
| `offering_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `offerings(offering_id,business_id)` | Catalog reference; not the source of historical price. |
| `offering_name_snapshot` | `VARCHAR(180)` | No / none | — | Name as sold. |
| `offering_type_snapshot` | `ENUM('PRODUCT','SERVICE')` | No / none | — | Type as sold. |
| `quantity` | `DECIMAL(12,3)` | No / none | — | Sold quantity; must be positive. |
| `unit_price` | `DECIMAL(15,2)` | No / none | — | Actual unit selling price at transaction time. |
| `unit_cost` | `DECIMAL(15,2)` | Yes / `NULL` | — | Optional cost snapshot at transaction time. |
| `line_subtotal` | `DECIMAL(15,2)` | No / none | — | Original quantity times selling price before sale-level discount allocation. |
| `allocated_discount` | `DECIMAL(15,2)` | No / `0.00` | — | Persisted D-04 largest-remainder per-item share in integer TZS cents. The baseline row CHECK enforces `0 <= allocated_discount <= line_subtotal`; proportionality and total-to-header reconciliation are application-enforced. |
| `line_total` | `DECIMAL(15,2)` | No / none | — | Original discounted item amount, `line_subtotal - allocated_discount`; the baseline row CHECK enforces this row equation and positivity. This immutable sale-time value is the financial basis for partial returns; never recompute the historical discount from current catalog values. |
| `created_at` | `DATETIME` | No / current timestamp | — | Line creation time. |

### D-04 persistence and approved largest-remainder calculation

The eligible items are those included in the original sale subtotal, and
`S = SUM(L_i)` must be positive. Existing header and item columns are sufficient to
persist D-04: `sales.discount_amount`, `sales.subtotal`, `sales.total_payable`, and
`sale_items.line_subtotal`, `sale_items.allocated_discount`, `sale_items.line_total`.
No additional sale-item column is required.

The Project Owner approved largest remainder for the proportional integer-cent policy.
For each eligible item, calculate `q_i = floor(D × L_i / S)` and
`r_i = (D × L_i) mod S`, then `K = D - SUM(q_i)`. Add one cent to the `K` items
with the largest remainders, breaking ties by ascending `sale_item_id`; all other
items receive `q_i`. This supersedes the earlier independent-half-up/final-item-only
residual procedure, which can violate the item bounds.

Convert monetary inputs to integer TZS cents with exact scale validation and use
arbitrary-precision or proven overflow-safe multiplication; valid DECIMAL(15,2)
products can exceed signed 64-bit range. Header/item sums and proportional arithmetic
are application-enforced; SQL row checks do not enforce cross-row aggregate equality.
Partial-return calculations use the stored discounted `sale_items.line_total`
snapshot, not current prices or catalog information.

## `sale_status_history` — proposed

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `status_history_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Status event identifier. |
| `sale_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `sales(sale_id,business_id)` | Sale whose state changed. |
| `business_id` | `BIGINT UNSIGNED` | No / none | Composite FK to sale and actor membership | Tenant-scoped event. |
| `previous_status` | `ENUM('ACTIVE','CANCELLED')` | Yes / `NULL` | — | Prior state; null for initial sale creation event. |
| `new_status` | `ENUM('ACTIVE','CANCELLED')` | No / none | — | State after this event. |
| `changed_by_membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → membership in same business | Actor changing or creating the sale. |
| `change_reason` | `VARCHAR(500)` | Yes / `NULL` | — | Optional cancellation or status-change explanation. |
| `changed_at` | `DATETIME` | No / current timestamp | — | Event time. |

## `sale_returns` — proposed

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `return_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Return transaction identifier. |
| `original_sale_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `sales(sale_id,business_id)` | Original sale; must be active when return is posted. |
| `business_id` | `BIGINT UNSIGNED` | No / none | Composite FK to original sale and creator membership | Tenant-scoped return. |
| `created_by_membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → membership in same business | Authorized return creator. |
| `return_reference` | `VARCHAR(60)` | No / none | Unique with `business_id` | Human-readable return reference. |
| `return_date` | `DATETIME` | No / current timestamp | — | Return transaction time, UTC. |
| `configuration_version_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `business_return_configuration_versions(configuration_version_id,business_id)` | Configuration snapshot applicable when the return was created. |
| `return_status` | `ENUM('PENDING_APPROVAL','POSTED','REJECTED','CANCELLED')` | No / no SQL default | — | Approved state set. Ordinary positive-value returns are explicitly POSTED; approval-required returns are explicitly PENDING_APPROVAL. REJECTED is permanent and terminal, consumes no quantity or money, and cannot be resubmitted or reversed. CANCELLED is a separate event. |
| `reason` | `VARCHAR(500)` | No / none | — | Return reason. |
| `return_total` | `DECIMAL(15,2)` | No / none | — | Stored return amount; must equal the sum of its return-item amounts. Approved D-02 permits zero totals while each return quantity remains positive. |
| `created_at` | `DATETIME` | No / current timestamp | — | Return record creation time. |

## `sale_return_items` — proposed

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `return_item_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Return line identifier. |
| `return_id` | `BIGINT UNSIGNED` | No / none | Composite FK → return header with original sale/business | Parent return. |
| `original_sale_id` | `BIGINT UNSIGNED` | No / none | Composite FK → return header and source sale item | Enforces matching original transaction. |
| `sale_item_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `sale_items(sale_item_id,sale_id,business_id)` | Original sale line being returned. |
| `business_id` | `BIGINT UNSIGNED` | No / none | Composite FK → return and source sale item | Enforces tenant consistency. |
| `quantity` | `DECIMAL(12,3)` | No / none | — | Partial returned quantity; must be positive and within remaining eligibility. |
| `unit_refund_price` | `DECIMAL(25,12)` | Yes / `NULL` | — | Optional historical-derived refund price per unit; informational only. Never the current offering price. `line_return_amount` is authoritative. |
| `line_return_amount` | `DECIMAL(15,2)` | No / none | — | Authoritative refund amount in minor units. Policy C permits zero amounts. The application calculates the expected amount from the original discounted line's remaining POSTED quantity/refund pool; this column is never determined or validated by `unit_refund_price`. |
| `reason` | `VARCHAR(500)` | Yes / `NULL` | — | Optional item-specific reason overriding/clarifying the header reason. |
| `created_at` | `DATETIME` | No / current timestamp | — | Return line creation time. |

## `sale_return_status_history` — proposed

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `return_status_history_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Return status event identifier. |
| `return_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `sale_returns(return_id,business_id)` | Return whose status changed. |
| `business_id` | `BIGINT UNSIGNED` | No / none | Composite FK to return and actor membership | Tenant-scoped status event. |
| `previous_status` | `ENUM('PENDING_APPROVAL','POSTED','REJECTED','CANCELLED')` | Yes / `NULL` | — | Prior state; null for initial return creation. |
| `new_status` | `ENUM('PENDING_APPROVAL','POSTED','REJECTED','CANCELLED')` | No / none | — | State after the event. |
| `changed_by_membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `business_memberships(membership_id,business_id)` | Authorized membership changing or creating the return status. |
| `change_reason` | `VARCHAR(500)` | Yes / `NULL` | — | Optional status-change explanation. |
| `changed_at` | `DATETIME` | No / current timestamp | — | UTC status-change time. |

## `business_return_configuration_versions` — proposed append-only history

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `configuration_version_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Immutable configuration-version identifier. |
| `business_id` | `BIGINT UNSIGNED` | No / none | Composite unique with configuration version | Tenant whose configuration is captured. |
| `refund_threshold` | `DECIMAL(15,2)` | No / none | — | Refund-threshold value captured in this version. |
| `allowed_return_period_days` | `SMALLINT UNSIGNED` | No / none | — | Allowed return-period value captured in this version. |
| `changed_by_membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → membership in the same business | Business Owner membership that created this configuration version. |
| `changed_at` | `DATETIME` | No / current timestamp | — | UTC configuration-change time. |

## `sale_return_approvals` — proposed

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `approval_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Approval-event identifier. |
| `return_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `sale_returns(return_id,business_id)` | Exceptional return under decision. |
| `business_id` | `BIGINT UNSIGNED` | No / none | Composite FK to return and approver membership | Tenant-scoped approval fact. |
| `status_history_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `sale_return_status_history(status_history_id,return_id,business_id)` | Status-transition event caused by the approval decision. |
| `approver_membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → membership in the same business | Membership making the approval decision. |
| `approval_decision` | `ENUM('APPROVED','REJECTED')` | No / none | — | Append-only approval outcome. |
| `approval_reason` | `VARCHAR(500)` | No / none | — | Required decision reason. |
| `decided_at` | `DATETIME` | No / current timestamp | — | UTC decision time. |

## `sale_correction_cases` — proposed D-05 structure

The Project Owner approved Option A — Controlled Correction. The following
structure is a proposal only; it does not approve correction types, payload
semantics, status transitions, authorizations, or reporting treatment.

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `correction_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Identifier for the correction request and, only if posted, its distinct correction event. |
| `sale_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `sales(sale_id,business_id)` | Original sale being corrected; the original row is retained. |
| `business_id` | `BIGINT UNSIGNED` | No / none | Composite FK → original sale and requester membership | Tenant-scoped correction case. |
| `correction_type` | `VARCHAR(50)` | No / none | — | Proposed correction category; final category set remains a Project Owner decision. |
| `correction_status` | `VARCHAR(32)` | No / none | — | Current workflow state, synchronized with append-only status history by the application. Candidate state labels and transitions are not approved. |
| `requested_by_membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `business_memberships(membership_id,business_id)` | Requesting membership; authorization is application-enforced. |
| `proposed_changes` | `JSON` | No / none | — | Immutable structured proposal containing target/field and before/proposed values. Exact payload schema and correctable fields remain unresolved; represent monetary/quantity values as canonical decimal strings if this JSON proposal is retained, never binary floating-point numbers. |
| `correction_reason` | `VARCHAR(500)` | No / none | — | Required documented reason for the request. |
| `supporting_evidence_reference` | `VARCHAR(500)` | Yes / `NULL` | — | Optional controlled reference to supporting evidence; storage, access, and retention rules remain unresolved. |
| `requested_at` | `DATETIME` | No / current timestamp | — | UTC request time. |

Proposed indexes: `(business_id, sale_id, correction_status, requested_at)` for
sale/status review; `(business_id, requested_by_membership_id, requested_at)`
for requester audit; and a unique key on `correction_id, sale_id, business_id`
to support tenant-safe child references. A one-open-case-per-sale constraint and
an idempotency key are not specified until conflict policy is approved.

## `sale_correction_status_history` — proposed D-05 structure

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `correction_status_history_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Append-only correction lifecycle event identifier. |
| `correction_id` | `BIGINT UNSIGNED` | No / none | Composite FK → correction case | Case whose request, decision, or posting state changed. |
| `sale_id` | `BIGINT UNSIGNED` | No / none | Composite FK with `correction_id,business_id` → correction case | Carries the original-sale key through its parent case, which references the original sale. |
| `business_id` | `BIGINT UNSIGNED` | No / none | Composite FK → case and actor membership | Tenant scope for the audit event. |
| `previous_status` | `VARCHAR(32)` | Yes / `NULL` | — | Prior workflow state; null for initial request event. |
| `new_status` | `VARCHAR(32)` | No / none | — | State recorded by this event; allowed states/transitions are pending owner decision. |
| `changed_by_membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → membership in same business | Actor requesting, deciding, or posting, subject to application authorization. |
| `change_reason` | `VARCHAR(500)` | No / none | — | Required reason for each state transition, including decision/posting rationale. |
| `changed_at` | `DATETIME` | No / current timestamp | — | UTC time of the recorded event. |

Proposed index: `(business_id, correction_id, changed_at)` for chronological
audit, plus an actor index `(business_id, changed_by_membership_id, changed_at)`.
Composite foreign keys can enforce same-business relationships and restrictive
history retention. They cannot enforce actor authority, state-transition validity,
payload semantics, append-only behavior, or duplicate/conflict policy. Those
remain application/deployment controls and require approval and testing.
