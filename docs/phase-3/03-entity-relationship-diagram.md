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
        BIGINT created_by_membership_id FK
        VARCHAR return_reference
        DATETIME return_date
        ENUM return_status
        VARCHAR reason
        DECIMAL return_total
        DATETIME created_at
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
```

`business_ownerships` may be temporarily absent only while a business is being created inside its onboarding transaction; a committed/onboarded business must have one ownership row. Initial ownership history has a null previous-owner membership. Ownership transfer updates the current row and inserts history atomically.

Return item links carry `original_sale_id` and `business_id`, and return status history carries `return_id` and `business_id`, so composite foreign keys enforce that the records belong to the same original sale, return, and tenant.

`sale_return_items.line_return_amount` is the authoritative calculated refund amount. `unit_refund_price` is optional descriptive metadata derived from the historical discounted sale-line value when useful; it does not determine, validate, or replace the line amount. The draft's positive-only return checks are temporary while the zero-value policy remains unresolved.
