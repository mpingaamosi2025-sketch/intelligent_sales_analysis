# Phase 3 — Entity Relationship Diagram

The diagram shows the relevant existing entities and the proposed additive entities. Existing attributes are based on the checked-in `database/schema/baseline.sql` and prior review notes; raw live-schema evidence is not retained and current live verification remains outstanding. Attributes marked `PK` and `FK` correspond to that baseline or `06-database-schema.sql`. `business_description`, `business_status`, and `offerings.sku` are proposed additions. Ownership membership role validation and return aggregate eligibility are application-enforced rules, not cross-table SQL constraints.

```mermaid
erDiagram
    USERS {
        BIGINT user_id PK
        VARCHAR full_name
        VARCHAR email UK
        VARCHAR password_hash
        ENUM account_status
        DATETIME created_at
        DATETIME updated_at
    }
    BUSINESSES {
        BIGINT business_id PK
        VARCHAR business_name
        TEXT business_description
        ENUM business_type
        CHAR currency_code
        VARCHAR timezone
        VARCHAR contact_information
        ENUM business_status
        DATETIME created_at
        DATETIME updated_at
    }
    ROLES {
        BIGINT role_id PK
        VARCHAR role_code UK
        VARCHAR role_name
        VARCHAR description
    }
    PERMISSIONS {
        BIGINT permission_id PK
        VARCHAR permission_code UK
        VARCHAR description
    }
    ROLE_PERMISSIONS {
        BIGINT role_id PK, FK
        BIGINT permission_id PK, FK
    }
    BUSINESS_MEMBERSHIPS {
        BIGINT membership_id PK
        BIGINT user_id FK
        BIGINT business_id FK
        BIGINT role_id FK
        ENUM membership_status
        DATETIME joined_at
    }
    MEMBERSHIP_PERMISSIONS {
        BIGINT membership_id PK, FK
        BIGINT permission_id PK, FK
        ENUM permission_effect
    }
    BUSINESS_OWNERSHIPS {
        BIGINT business_id PK, FK
        BIGINT membership_id FK
        BIGINT assigned_by_membership_id FK
        DATETIME assigned_at
    }
    BUSINESS_OWNERSHIP_HISTORY {
        BIGINT ownership_history_id PK
        BIGINT business_id FK
        BIGINT previous_owner_membership_id FK, nullable
        BIGINT new_owner_membership_id FK
        BIGINT actor_membership_id FK
        VARCHAR transfer_reason
        DATETIME assigned_at
    }
    CATEGORIES {
        BIGINT category_id PK
        BIGINT business_id FK
        VARCHAR category_name
        VARCHAR description
        ENUM category_status
        DATETIME created_at
    }
    OFFERINGS {
        BIGINT offering_id PK
        BIGINT business_id FK
        BIGINT category_id FK
        ENUM offering_type
        VARCHAR offering_name
        VARCHAR sku
        TEXT description
        DECIMAL default_unit_price
        DECIMAL unit_cost
        ENUM offering_status
        DATETIME created_at
        DATETIME updated_at
    }
    CUSTOMERS {
        BIGINT customer_id PK
        BIGINT business_id FK
        VARCHAR customer_name
        VARCHAR phone_number
        VARCHAR email
        TEXT notes
        ENUM customer_status
        DATETIME created_at
        DATETIME updated_at
    }
    SALES {
        BIGINT sale_id PK
        BIGINT business_id FK
        BIGINT customer_id FK
        BIGINT created_by_membership_id FK
        VARCHAR sale_reference
        DATETIME sale_date
        CHAR currency_code
        DECIMAL subtotal
        DECIMAL discount_amount
        DECIMAL total_payable
        ENUM sale_status
        TEXT notes
        DATETIME created_at
        DATETIME updated_at
    }
    SALE_ITEMS {
        BIGINT sale_item_id PK
        BIGINT sale_id FK
        BIGINT business_id FK
        BIGINT offering_id FK
        VARCHAR offering_name_snapshot
        ENUM offering_type_snapshot
        DECIMAL quantity
        DECIMAL unit_price
        DECIMAL unit_cost
        DECIMAL line_subtotal
        DECIMAL allocated_discount
        DECIMAL line_total
        DATETIME created_at
    }
    SALE_STATUS_HISTORY {
        BIGINT status_history_id PK
        BIGINT sale_id FK
        BIGINT business_id FK
        ENUM previous_status
        ENUM new_status
        BIGINT changed_by_membership_id FK
        VARCHAR change_reason
        DATETIME changed_at
    }
    SALE_RETURNS {
        BIGINT return_id PK
        BIGINT original_sale_id FK
        BIGINT business_id FK
        BIGINT configuration_version_id FK
        BIGINT created_by_membership_id FK
        VARCHAR return_reference
        DATETIME return_date
        ENUM return_status
        VARCHAR reason
        DECIMAL return_total
        DATETIME created_at
    }
    BUSINESS_RETURN_CONFIGURATION_VERSIONS {
        BIGINT configuration_version_id PK
        BIGINT business_id FK
        DECIMAL refund_threshold
        SMALLINT allowed_return_period_days
        BIGINT changed_by_membership_id FK
        DATETIME changed_at
    }
    SALE_RETURN_APPROVALS {
        BIGINT approval_id PK
        BIGINT return_id FK
        BIGINT business_id FK
        BIGINT status_history_id FK
        BIGINT approver_membership_id FK
        ENUM approval_decision
        VARCHAR approval_reason
        DATETIME decided_at
    }
    SALE_RETURN_ITEMS {
        BIGINT return_item_id PK
        BIGINT return_id FK
        BIGINT original_sale_id FK
        BIGINT sale_item_id FK
        BIGINT business_id FK
        DECIMAL quantity
        DECIMAL unit_refund_price
        DECIMAL line_return_amount
        VARCHAR reason
        DATETIME created_at
    }
    SALE_RETURN_STATUS_HISTORY {
        BIGINT return_status_history_id PK
        BIGINT return_id FK
        BIGINT business_id FK
        ENUM previous_status, nullable
        ENUM new_status
        BIGINT changed_by_membership_id FK
        VARCHAR change_reason
        DATETIME changed_at
    }
    SALE_CORRECTION_CASES {
        BIGINT correction_id PK
        BIGINT sale_id FK
        BIGINT business_id FK
        VARCHAR correction_type
        VARCHAR correction_status
        BIGINT requested_by_membership_id FK
        JSON proposed_changes
        VARCHAR correction_reason
        VARCHAR supporting_evidence_reference
        DATETIME requested_at
    }
    SALE_CORRECTION_STATUS_HISTORY {
        BIGINT correction_status_history_id PK
        BIGINT correction_id FK
        BIGINT sale_id FK
        BIGINT business_id FK
        VARCHAR previous_status
        VARCHAR new_status
        BIGINT changed_by_membership_id FK
        VARCHAR change_reason
        DATETIME changed_at
    }

    USERS ||--o{ BUSINESS_MEMBERSHIPS : joins
    BUSINESSES ||--o{ BUSINESS_MEMBERSHIPS : has
    ROLES ||--o{ BUSINESS_MEMBERSHIPS : assigns
    ROLES ||--o{ ROLE_PERMISSIONS : maps
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : maps
    BUSINESS_MEMBERSHIPS ||--o{ MEMBERSHIP_PERMISSIONS : overrides
    PERMISSIONS ||--o{ MEMBERSHIP_PERMISSIONS : targets
    BUSINESSES ||--o| BUSINESS_OWNERSHIPS : designates
    BUSINESS_MEMBERSHIPS ||--o{ BUSINESS_OWNERSHIPS : owns
    BUSINESS_MEMBERSHIPS o|--o{ BUSINESS_OWNERSHIPS : assigns
    BUSINESSES ||--o{ BUSINESS_OWNERSHIP_HISTORY : records
    BUSINESS_MEMBERSHIPS o|--o{ BUSINESS_OWNERSHIP_HISTORY : previous_owner
    BUSINESS_MEMBERSHIPS ||--o{ BUSINESS_OWNERSHIP_HISTORY : new_owner
    BUSINESS_MEMBERSHIPS ||--o{ BUSINESS_OWNERSHIP_HISTORY : acted
    BUSINESSES ||--o{ CATEGORIES : classifies
    CATEGORIES o|--o{ OFFERINGS : groups
    BUSINESSES ||--o{ OFFERINGS : catalogs
    BUSINESSES ||--o{ CUSTOMERS : records
    BUSINESSES ||--o{ SALES : records
    CUSTOMERS o|--o{ SALES : may_be_buyer
    BUSINESS_MEMBERSHIPS ||--o{ SALES : records
    SALES ||--|{ SALE_ITEMS : contains
    OFFERINGS ||--o{ SALE_ITEMS : snapshots
    SALES ||--o{ SALE_STATUS_HISTORY : changes
    BUSINESS_MEMBERSHIPS ||--o{ SALE_STATUS_HISTORY : changes
    SALES ||--o{ SALE_RETURNS : returned_by
    BUSINESS_MEMBERSHIPS ||--o{ SALE_RETURNS : records
    SALE_RETURNS ||--|{ SALE_RETURN_ITEMS : contains
    SALE_ITEMS ||--o{ SALE_RETURN_ITEMS : returned_from
    SALE_RETURNS ||--o{ SALE_RETURN_STATUS_HISTORY : changes
    BUSINESS_MEMBERSHIPS ||--o{ SALE_RETURN_STATUS_HISTORY : changes
    BUSINESSES ||--o{ BUSINESS_RETURN_CONFIGURATION_VERSIONS : configures
    BUSINESS_MEMBERSHIPS ||--o{ BUSINESS_RETURN_CONFIGURATION_VERSIONS : changes
    BUSINESS_RETURN_CONFIGURATION_VERSIONS ||--o{ SALE_RETURNS : snapshots
    SALE_RETURNS ||--o{ SALE_RETURN_APPROVALS : is_decided_by
    BUSINESS_MEMBERSHIPS ||--o{ SALE_RETURN_APPROVALS : approves
    SALE_RETURN_STATUS_HISTORY ||--o| SALE_RETURN_APPROVALS : records_status_transition
    SALES ||--o{ SALE_CORRECTION_CASES : may_be_corrected_by
    BUSINESS_MEMBERSHIPS ||--o{ SALE_CORRECTION_CASES : requests
    SALE_CORRECTION_CASES ||--|{ SALE_CORRECTION_STATUS_HISTORY : records
    BUSINESS_MEMBERSHIPS ||--o{ SALE_CORRECTION_STATUS_HISTORY : changes
```

`business_ownerships` may be temporarily absent only while a business is being created inside its onboarding transaction; a committed/onboarded business must have one ownership row. Initial ownership history has a null previous-owner membership. Ownership transfer updates the current row and inserts history atomically.

Return item links carry `original_sale_id` and `business_id`, and return status history carries `return_id` and `business_id`, so composite foreign keys enforce that the records belong to the same original sale, return, and tenant.

`sale_return_items.line_return_amount` is the authoritative calculated refund amount. `unit_refund_price` is optional descriptive metadata derived from the historical discounted sale-line value when useful; it does not determine, validate, or replace the line amount. D-02 Policy C permits zero monetary values while quantities remain positive. D-03 requires a pending return state and append-only approval audit record. `REJECTED` is an approved terminal status: it consumes no quantity or money, cannot be resubmitted or reversed, and remains distinct from `CANCELLED`.

D-04 is represented without extra entities or line-discount columns:
`sales.discount_amount` is allocated proportionally to each eligible item's original
`sale_items.line_subtotal` and persisted in `sale_items.allocated_discount`;
`sale_items.line_total` persists `line_subtotal - allocated_discount` as the original
discounted item amount. The Project Owner approved largest-remainder allocation in
integer TZS cents: compute `q_i = floor(D × L_i / S)` and
`r_i = (D × L_i) mod S`, then add one cent to the `K = D - SUM(q_i)` items with
largest remainders, breaking ties by ascending `sale_item_id`. This supersedes
independent per-item half-up and assigning the full signed residual to the final item,
which produced a negative allocation for four 1-cent lines and a 2-cent discount.
The existing columns are sufficient to persist each allocation and discounted line
amount; no extra D-04 column is required.

The checked-in baseline has row-level checks for `discount_amount <= subtotal`,
`0 <= allocated_discount <= line_subtotal`, and
`line_total = line_subtotal - allocated_discount`. These checks do not enforce the
proportional formula or header-to-item aggregate reconciliation; those remain
application-transaction invariants. The original recorded discounted line snapshot
remains the basis for partial returns and must not be recalculated from current catalog
prices or costs.

The D-05 additions above are proposed structures only. A correction case is
business-scoped and references its original sale through a composite
`(sale_id, business_id)` relationship; its requester and every history actor must
be a membership of the same business. `proposed_changes` is an immutable,
versioned structured snapshot of the requested change; type-specific payload
validation and exact field/value representation remain unresolved. The case is
the correction event only if and when a separately authorized workflow posts it.
The history captures request/decision/posting transitions; it does not extend or
replace `sale_status_history` or `sale_return_status_history`.

D-05 has approved the controlled-correction direction, not these final status
values, transition rules, correctable fields, authorization grants, financial
effects, or reporting formulas. The case/status-history relationships and
candidate indexes are proposed; application-enforced authorization, immutability,
duplicate/conflict prevention, and atomic sequencing are not guaranteed by
database constraints. See the decision register. Ordinary cancellation remains
blocked when a POSTED return exists.
