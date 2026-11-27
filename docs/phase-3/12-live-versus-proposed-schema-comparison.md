# Live-versus-Proposed Schema Comparison

## Existing entities absent from the proposed architecture

The live database contains entities not included as the primary proposed Phase 3 domain model:

- `audit_logs`: administrative/audit records.
- `forecasts` and `forecast_points`: forecast definitions and periods.
- `recommendations`: generated decision-support recommendations.
- `platform_admin_assignments`: platform-level administrator assignments.

These live entities must be reconciled and preserved. They should not be dropped or assumed to have no application dependencies.

## Proposed entities absent from the live database

- `business_ownerships`
- `business_ownership_history`
- `sale_status_history`
- `sale_returns`
- `sale_return_items`
- `sale_return_status_history`
- `business_return_configuration_versions`
- `sale_return_approvals`

No proposed correction tables have live DDL.

## Existing column differences

Compared with the proposed architecture:

- `businesses.business_description`: absent; proposed nullable TEXT.
- `businesses.business_status`: absent; proposed ACTIVE/SUSPENDED/CLOSED.
- `offerings.sku`: absent; proposed optional business-scoped SKU.
- Live `sales.currency_code` is not TZS-only constrained; proposed migration would add a TZS-only constraint.
- Live `offerings.unit_cost` is nullable, matching the proposed historical-cost gap.
- Live `sale_items` has the required snapshots and discount/line columns.
- Live `sales` and `sale_items` already have relevant row CHECK constraints, but not D-04 or cross-row aggregate reconciliation.

## Constraint and index differences

- Live composite foreign keys preserve tenant relationships for sales, sale items, memberships, forecasts, and recommendations.
- Live sale/item/sales indexes include common business/status/date and offering lookups.
- Proposed return eligibility, return period/cohort, status-history, and ownership indexes are absent.
- Proposed append-only and column-scope controls do not exist.
- Proposed composite uniqueness and FKs for return and ownership entities require disposable DDL validation.

## Application dependencies

No application source currently references the live forecasting, recommendation, platform-administrator, or audit entities. Their live existence is therefore a database/domain dependency, but application usage remains to be verified with a complete source search and runtime inventory.

## Security reconciliation

- Existing table-level UPDATE access on `sales` and `sale_items` permits unauthorized snapshot mutation at the database-account level.
- Runtime grants must be narrowed and approved separately before snapshot immutability can be relied upon.
- No live proposed table has direct grant evidence.
- No proposed migration or privilege change is approved.

## Preservation requirements

- Do not drop or rename the live forecasting, recommendation, platform-administration, audit, or core sales entities.
- Do not execute the baseline dump.
- Preserve live historical data until an approved forward-only migration and rollback procedure exist.
