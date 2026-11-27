# Database Evidence Report

This is a read-only evidence report for the live `sales_intelligence_db` database. Raw evidence is retained in [evidence/](./evidence/).

## Server and connection

- MySQL server: 8.0.46 Community Server.
- Database: `sales_intelligence_db`.
- Application account: `sis_app@127.0.0.1`.
- Server character set/collation: `utf8mb4` / `utf8mb4_0900_ai_ci`.
- Connection character set/collation: `utf8mb4` / `utf8mb4_general_ci`.
- Session SQL mode is strict and includes `ONLY_FULL_GROUP_BY`.
- Foreign-key checks: enabled.
- Transaction isolation: `REPEATABLE-READ`.
- Session timezone: `SYSTEM`; system timezone: `E. Africa Standard Time`.
- No active database role: `CURRENT_ROLE() = NONE`.

## Raw evidence artifacts

- [live-tables.txt](./evidence/live-tables.txt): actual table inventory.
- [live-show-create.txt](./evidence/live-show-create.txt): relevant `SHOW CREATE TABLE` output.
- [live-show-index.txt](./evidence/live-show-index.txt): relevant `SHOW INDEX` output.
- [live-column-inventory.txt](./evidence/live-column-inventory.txt): complete live column inventory.
- [live-table-constraints.txt](./evidence/live-table-constraints.txt): constraint inventory.
- [live-checks.txt](./evidence/live-checks.txt): live CHECK constraints.
- [live-foreign-keys.txt](./evidence/live-foreign-keys.txt): foreign-key inventory.
- [live-grants.txt](./evidence/live-grants.txt): complete effective grants for the application account.
- [live-server-session.txt](./evidence/live-server-session.txt): server/session settings.
- [live-account-role.txt](./evidence/live-account-role.txt): account and role context.

No passwords or connection credentials are recorded.

## Table inventory

`audit_logs`, `business_memberships`, `businesses`, `categories`, `customers`, `forecast_points`, `forecasts`, `membership_permissions`, `offerings`, `permissions`, `platform_admin_assignments`, `recommendations`, `role_permissions`, `roles`, `sale_items`, `sales`, and `users`.

## Relevant structures

- Core tenant, catalog, customer, sale, sale-item, authorization, audit, forecasting, recommendation, and platform-administration entities exist.
- Proposed ownership, ownership history, sale status history, return, return item, return status history, return configuration, and approval entities do not exist.
- The live `sales` and `sale_items` tables use the required composite tenant relationships and DECIMAL storage described by the architecture.
- Live sale and sale-item row constraints protect positive values and some line relationships, but cannot enforce D-04 proportional allocation or cross-row reconciliation.

## Effective grants

The account has table-level:

- UPDATE on `businesses`, `business_memberships`, `categories`, `customers`, `offerings`, `membership_permissions`, `forecasts`, `forecast_points`, `recommendations`, and `sales/sale_items`.
- INSERT/SELECT on most operational tables.
- SELECT-only access to `roles`, `permissions`, `role_permissions`, and `platform_admin_assignments`.
- INSERT/SELECT-only access to `audit_logs`.

There are no direct grants for proposed return, ownership, or status-history entities because those entities are absent.

## Security implications

- The broad UPDATE grants on `sales` and `sale_items` conflict with historical snapshot immutability.
- Runtime UTC setup is not present in the PHP database connection evidence; this must be addressed before date-sensitive workflows.
- No active MySQL role was discovered for `CURRENT_USER()`.
- Grant changes require separate authorization and must not be inferred from this report.
