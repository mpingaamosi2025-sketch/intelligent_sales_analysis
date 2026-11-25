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
| `discount_amount` | `DECIMAL(15,2)` | No / `0.00` | — | Transaction discount; constrained not to exceed subtotal. |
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
| `line_subtotal` | `DECIMAL(15,2)` | No / none | — | Quantity times selling price before allocated discount. |
| `allocated_discount` | `DECIMAL(15,2)` | No / `0.00` | — | Portion of sale discount allocated to this line. |
| `line_total` | `DECIMAL(15,2)` | No / none | — | Line amount after allocated discount. |
| `created_at` | `DATETIME` | No / current timestamp | — | Line creation time. |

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
| `return_status` | `ENUM('POSTED','CANCELLED')` | No / `POSTED` | — | Only posted returns count against eligible quantity/value and net sales. |
| `reason` | `VARCHAR(500)` | No / none | — | Return reason. |
| `return_total` | `DECIMAL(15,2)` | No / none | — | Stored return amount; must equal the sum of its return-item amounts. The current draft requires a positive total as a temporary fail-closed safeguard; any zero-total policy remains unresolved and unapproved. |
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
| `line_return_amount` | `DECIMAL(15,2)` | No / none | — | Authoritative refund amount in minor units; current draft requires a positive amount as a temporary fail-closed safeguard. Zero-value return policy is unresolved. The application calculates the expected amount from the original discounted line's remaining POSTED quantity/refund pool; this column is never determined or validated by `unit_refund_price`. |
| `reason` | `VARCHAR(500)` | Yes / `NULL` | — | Optional item-specific reason overriding/clarifying the header reason. |
| `created_at` | `DATETIME` | No / current timestamp | — | Return line creation time. |

## `sale_return_status_history` — proposed

| Column | Type | Null / default | Key | Description and business purpose |
|---|---|---|---|---|
| `return_status_history_id` | `BIGINT UNSIGNED` | No / auto-increment | PK | Return status event identifier. |
| `return_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `sale_returns(return_id,business_id)` | Return whose status changed. |
| `business_id` | `BIGINT UNSIGNED` | No / none | Composite FK to return and actor membership | Tenant-scoped status event. |
| `previous_status` | `ENUM('POSTED','CANCELLED')` | Yes / `NULL` | — | Prior state; null for initial return creation. |
| `new_status` | `ENUM('POSTED','CANCELLED')` | No / none | — | State after the event. |
| `changed_by_membership_id` | `BIGINT UNSIGNED` | No / none | Composite FK → `business_memberships(membership_id,business_id)` | Authorized membership changing or creating the return status. |
| `change_reason` | `VARCHAR(500)` | Yes / `NULL` | — | Optional status-change explanation. |
| `changed_at` | `DATETIME` | No / current timestamp | — | UTC status-change time. |
