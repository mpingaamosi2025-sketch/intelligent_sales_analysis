# Consolidated Implementation Baseline

Date: 2026-11-26

This report is the implementation baseline established from the repository, Phase 3 documents,
live read-only database evidence, source inspection, and the owner instruction supplied for
ISADBDS development.

## Repository and source status

The worktree contains documentation updates from the completed Stage A audit and Stage B
preparation. No application source, migration, grant, or live database object was changed.

The application is a PHP 8.5 modular monolith using PDO, MySQL, PSR-4 autoloading, HTML,
CSS, JavaScript, sessions, and a custom router.

## Functional baseline

Verified source modules:

- Registration, login, logout, and active-account checks.
- Argon2id password hashing and rehash detection.
- Session regeneration and CSRF protection.
- Dashboard authentication middleware.
- Routing, HTTP responses, HTML escaping, logging, and error handling.
- Standalone foundation tests.

No application implementation exists for:

- Business and membership services.
- Tenant authorization and business switching.
- Catalog or customer workflows.
- Sale recording or cancellation.
- Sale status history.
- Return submission, approval, posting, or cancellation.
- Financial adjustments.
- Sales reporting or business recommendations.

The live tables for forecasts and recommendations exist, but no corresponding PHP
repository, service, controller, route, or test implementation references them.

## Live database baseline

Read-only evidence confirms:

- MySQL 8.0.46 Community Server.
- Database `sales_intelligence_db`.
- InnoDB and foreign-key checks enabled.
- UTF-8mb4 server and connection configuration.
- Repeatable-read transaction isolation.
- No active database role.
- Live row counts: 1 user, 3 roles, 19 permissions, and no businesses, memberships,
  catalog, customers, sales, sale items, forecasts, forecast points, recommendations,
  audit rows, or platform-admin assignments.

The live database contains the core catalog/sales tables and authorization tables, but it
does not contain:

- `business_ownerships`
- `business_ownership_history`
- `sale_status_history`
- `sale_returns`
- `sale_return_items`
- `sale_return_status_history`
- `business_return_configuration_versions`
- `sale_return_approvals`

The proposed Phase 3 DDL is not live and has not been executed.

## Documentation authority

The approved policy baseline is:

- D-01: TZS-only, `DECIMAL(15,2)`, no excess scale or conversion.
- D-02: approved zero-value/zero-total Policy C returns.
- D-03: approved conditional approval and terminal `REJECTED` status.
- D-04: approved largest-remainder proportional allocation by integer minor units.
- D-05: approved controlled-correction direction.
- D-05.1: approved descriptive metadata correction policy.
- D-05.2: approved financial-adjustment policy.
- D-05.3 through D-05.12: pending.
- D-06 through D-10: pending.

D-05.2 has three unresolved technical specifications:

1. Exact partial-return monetary allocation.
2. Reversal and compensating-adjustment linkage and remaining reversible amount.
3. Universal financial concurrency and locking protocol with executable tests.

D-05.1 has outstanding technical implementation details. No D-05.1 or D-05.2 business
policy may be reopened or changed.

## Discrepancies and blockers

1. [Database.php](../../app/Support/Database.php) does not set a UTC MySQL session.
2. Table-level `UPDATE` grants exist on live `sales` and `sale_items`.
3. The live schema lacks proposed ownership and return entities.
4. D-07 runtime privileges remain pending approval.
5. D-08 universal concurrency and lock protocol remains unresolved.
6. D-09 return-adjusted margin/reporting treatment remains unresolved.
7. D-10 disposable migration validation and live reconciliation remain incomplete.
8. D-05.2 sensitive adjustment workflows cannot be implemented until its three technical
   specifications are resolved.

## Implementable next stage

The next implementation stage may proceed only with safe, ordinary technical foundations:

- UTC MySQL session setup.
- Exact decimal/minor-unit and quantity arithmetic helpers.
- Tenant authorization repositories and services.
- Business, membership, and catalog workflows that do not depend on missing ownership
  tables or unresolved sensitive adjustment rules.
- Focused unit and integration tests using transactions or a disposable test database.

Until migration and ownership evidence are separately authorized:

- Do not execute proposed DDL against the live database.
- Do not grant or revoke database privileges.
- Do not implement D-05.2 posting, reversal, or compensation.
- Do not implement D-05.3–D-05.12 workflows.
- Do not execute `database/schema/baseline.sql`.
