-- Phase 3 proposed additive migration for the target sales_intelligence_db schema
-- represented by the checked-in baseline; the current live schema is unverified.
-- MySQL 8.0.46 / InnoDB / utf8mb4.
--
-- NOT a clean-install dump. Existing tables/columns and the users table are preserved.
-- Review the live schema and test in a disposable copy before deployment.
-- This file has NOT been executed. It contains no DROP, DELETE, TRUNCATE, or GRANT.
-- MySQL DDL implicitly commits; deploy through a reviewed, versioned migration.
--
-- All ownership, sale, and return writes are required to be tenant-authorized
-- and atomic at the application layer. Foreign keys protect referential
-- integrity, but they cannot by themselves enforce role, status, or aggregate
-- eligibility invariants.
--
-- Proposed DDL has been statically compared with parent definitions in the
-- checked-in database/schema/baseline.sql, not independently verified against
-- the current live database. It has not been executed and must be validated
-- against retained live-schema evidence in a disposable copy before deployment.
-- Return currency is intentionally not duplicated: the application derives
-- and validates it from sales.currency_code while the original sale is locked.
-- Money columns use DECIMAL(15,2), so only approved two-decimal currencies
-- are representable. The supported currency list/minor-unit policy is pending;
-- the three-character currency check does not establish a whitelist.
-- Partial quantity uses thousandths. Convert DECIMAL strings to integer minor
-- units using an approved currency scale; never use binary floating point.
-- Remaining quantity = sold quantity - POSTED returned quantity.
-- Remaining refund = original discounted line total - POSTED return amounts.
-- A non-final return uses decimal half-up proportional allocation against
-- the remaining pool. A final remaining-quantity return consumes exact
-- remaining minor units. The application-calculated amount is authoritative;
-- a submitted amount that differs must be rejected.
-- unit_refund_price uses DECIMAL(25,12); line_return_amount is authoritative
-- and is calculated in exact minor units. unit_refund_price is optional
-- informational metadata. There is no multiplication-based line constraint.
-- Zero-value approval and return-approval workflow are unresolved. Positive-
-- only checks below are a fail-closed temporary safeguard, not an approved
-- business policy; a different approved policy requires revised checks/status
-- handling. This draft contains no approval fields/workflow.
-- Proposed sale-level discount allocation is proportional largest-remainder
-- in exact minor units with accepted sale-line input order as the tie-break.
-- That application rule is not enforced by this DDL and awaits approval.

ALTER TABLE `businesses`
    ADD COLUMN `business_description` TEXT NULL AFTER `business_name`,
    ADD COLUMN `business_status` ENUM('ACTIVE', 'SUSPENDED', 'CLOSED')
        NOT NULL DEFAULT 'ACTIVE' AFTER `contact_information`;

ALTER TABLE `offerings`
    ADD COLUMN `sku` VARCHAR(80) NULL AFTER `offering_name`,
    ADD UNIQUE KEY `uq_offerings_business_sku` (`business_id`, `sku`);

CREATE TABLE `business_ownerships` (
    `business_id` BIGINT UNSIGNED NOT NULL,
    `membership_id` BIGINT UNSIGNED NOT NULL,
    `assigned_by_membership_id` BIGINT UNSIGNED NULL,
    `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`business_id`),
    KEY `idx_business_ownership_membership` (`membership_id`, `business_id`),
    KEY `idx_business_ownership_assigned_by` (`assigned_by_membership_id`, `business_id`),
    CONSTRAINT `fk_business_ownership_business`
        FOREIGN KEY (`business_id`) REFERENCES `businesses` (`business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_business_ownership_membership`
        FOREIGN KEY (`membership_id`, `business_id`)
        REFERENCES `business_memberships` (`membership_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_business_ownership_assigned_by`
        FOREIGN KEY (`assigned_by_membership_id`, `business_id`)
        REFERENCES `business_memberships` (`membership_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `business_ownership_history` (
    `ownership_history_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `business_id` BIGINT UNSIGNED NOT NULL,
    `previous_owner_membership_id` BIGINT UNSIGNED NULL,
    `new_owner_membership_id` BIGINT UNSIGNED NOT NULL,
    `actor_membership_id` BIGINT UNSIGNED NOT NULL,
    `transfer_reason` VARCHAR(500) NULL,
    `assigned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`ownership_history_id`),
    KEY `idx_business_ownership_history_business_time`
        (`business_id`, `assigned_at`),
    KEY `idx_business_ownership_history_previous`
        (`previous_owner_membership_id`, `business_id`),
    KEY `idx_business_ownership_history_new`
        (`new_owner_membership_id`, `business_id`),
    KEY `idx_business_ownership_history_actor`
        (`actor_membership_id`, `business_id`),
    CONSTRAINT `fk_business_ownership_history_business`
        FOREIGN KEY (`business_id`) REFERENCES `businesses` (`business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_business_ownership_history_previous`
        FOREIGN KEY (`previous_owner_membership_id`, `business_id`)
        REFERENCES `business_memberships` (`membership_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_business_ownership_history_new`
        FOREIGN KEY (`new_owner_membership_id`, `business_id`)
        REFERENCES `business_memberships` (`membership_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_business_ownership_history_actor`
        FOREIGN KEY (`actor_membership_id`, `business_id`)
        REFERENCES `business_memberships` (`membership_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `sale_status_history` (
    `status_history_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sale_id` BIGINT UNSIGNED NOT NULL,
    `business_id` BIGINT UNSIGNED NOT NULL,
    `previous_status` ENUM('ACTIVE', 'CANCELLED') NULL,
    `new_status` ENUM('ACTIVE', 'CANCELLED') NOT NULL,
    `changed_by_membership_id` BIGINT UNSIGNED NOT NULL,
    `change_reason` VARCHAR(500) NULL,
    `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`status_history_id`),
    KEY `idx_sale_status_history_business_sale_time`
        (`business_id`, `sale_id`, `changed_at`),
    KEY `idx_sale_status_history_actor_time`
        (`changed_by_membership_id`, `business_id`, `changed_at`),
    CONSTRAINT `fk_sale_status_history_sale`
        FOREIGN KEY (`sale_id`, `business_id`)
        REFERENCES `sales` (`sale_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_sale_status_history_actor`
        FOREIGN KEY (`changed_by_membership_id`, `business_id`)
        REFERENCES `business_memberships` (`membership_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `sale_returns` (
    `return_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `original_sale_id` BIGINT UNSIGNED NOT NULL,
    `business_id` BIGINT UNSIGNED NOT NULL,
    `created_by_membership_id` BIGINT UNSIGNED NOT NULL,
    `return_reference` VARCHAR(60) NOT NULL,
    `return_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `return_status` ENUM('POSTED', 'CANCELLED') NOT NULL DEFAULT 'POSTED',
    `reason` VARCHAR(500) NOT NULL,
    `return_total` DECIMAL(15, 2) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`return_id`),
    UNIQUE KEY `uq_sale_return_business` (`return_id`, `business_id`),
    UNIQUE KEY `uq_sale_return_original_business`
        (`return_id`, `original_sale_id`, `business_id`),
    UNIQUE KEY `uq_sale_return_reference_business`
        (`business_id`, `return_reference`),
    KEY `idx_sale_returns_business_original_date`
        (`business_id`, `original_sale_id`, `return_date`),
    -- Eligibility lookup by tenant, source sale, and POSTED status; retain
    -- pending disposable-schema EXPLAIN validation before deployment.
    KEY `idx_sale_returns_eligibility`
        (`business_id`, `original_sale_id`, `return_status`),
    KEY `idx_sale_returns_business_status_date`
        (`business_id`, `return_status`, `return_date`),
    KEY `idx_sale_returns_creator` (`created_by_membership_id`, `business_id`),
    CONSTRAINT `fk_sale_return_original_sale`
        FOREIGN KEY (`original_sale_id`, `business_id`)
        REFERENCES `sales` (`sale_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_sale_return_creator`
        FOREIGN KEY (`created_by_membership_id`, `business_id`)
        REFERENCES `business_memberships` (`membership_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `chk_sale_return_total` CHECK (`return_total` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `sale_return_items` (
    `return_item_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `return_id` BIGINT UNSIGNED NOT NULL,
    `original_sale_id` BIGINT UNSIGNED NOT NULL,
    `sale_item_id` BIGINT UNSIGNED NOT NULL,
    `business_id` BIGINT UNSIGNED NOT NULL,
    `quantity` DECIMAL(12, 3) NOT NULL,
    `unit_refund_price` DECIMAL(25, 12) NULL,
    `line_return_amount` DECIMAL(15, 2) NOT NULL,
    `reason` VARCHAR(500) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`return_item_id`),
    UNIQUE KEY `uq_sale_return_item_per_source`
        (`return_id`, `sale_item_id`),
    KEY `idx_sale_return_items_header`
        (`return_id`, `original_sale_id`, `business_id`),
    KEY `idx_sale_return_items_source`
        (`sale_item_id`, `original_sale_id`, `business_id`),
    CONSTRAINT `fk_sale_return_item_return`
        FOREIGN KEY (`return_id`, `original_sale_id`, `business_id`)
        REFERENCES `sale_returns` (`return_id`, `original_sale_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_sale_return_item_source`
        FOREIGN KEY (`sale_item_id`, `original_sale_id`, `business_id`)
        REFERENCES `sale_items` (`sale_item_id`, `sale_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `chk_sale_return_item_quantity` CHECK (`quantity` > 0),
    CONSTRAINT `chk_sale_return_item_price`
        CHECK (`unit_refund_price` IS NULL OR `unit_refund_price` >= 0),
    CONSTRAINT `chk_sale_return_item_amount` CHECK (`line_return_amount` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `sale_return_status_history` (
    `return_status_history_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `return_id` BIGINT UNSIGNED NOT NULL,
    `business_id` BIGINT UNSIGNED NOT NULL,
    `previous_status` ENUM('POSTED', 'CANCELLED') NULL,
    `new_status` ENUM('POSTED', 'CANCELLED') NOT NULL,
    `changed_by_membership_id` BIGINT UNSIGNED NOT NULL,
    `change_reason` VARCHAR(500) NULL,
    `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`return_status_history_id`),
    KEY `idx_sale_return_status_history_business_return_time`
        (`business_id`, `return_id`, `changed_at`),
    KEY `idx_sale_return_status_history_actor`
        (`changed_by_membership_id`, `business_id`, `changed_at`),
    CONSTRAINT `fk_sale_return_status_history_return`
        FOREIGN KEY (`return_id`, `business_id`)
        REFERENCES `sale_returns` (`return_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_sale_return_status_history_actor`
        FOREIGN KEY (`changed_by_membership_id`, `business_id`)
        REFERENCES `business_memberships` (`membership_id`, `business_id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
