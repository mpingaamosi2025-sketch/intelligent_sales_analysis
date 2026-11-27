# Corrected Stage A Audit Report

This report supersedes the preliminary Stage A report. It preserves the first-release scope and does not authorize implementation or database changes.

## Project structure

- PHP 8.5 modular monolith with PDO/MySQL, modular monolith classes, HTMl/CSS/JavaScript.
- Existing authentication and HTTP foundation is working.
- Existing live domain tables cover businesses, memberships, roles, permissions, catalog, customers, sales, sale items, forecasts, forecast points, recommendations, audit logs, and platform administrators.
- Proposed Phase 3 entities for ownership, sale/return history, returns, approval, and configuration versions are absent from the live database.

## Documentation status

- D-01 TZS-only currency: approved.
- D-02 zero-value returns: approved.
- D-03 conditional approval and REJECTED status: approved.
- D-04 largest-remainder discount allocation: approved; application arithmetic/tests pending.
- D-05 controlled-correction direction: approved.
- D-05.1 metadata-correction policy: approved; technical field/presentation specifications pending.
- D-05.2 financial-adjustment policy: approved; technical delta, precision, allocation, and reporting specifications pending.
- D-05.3 through D-05.12: pending.
- D-06 through D-10: pending.

D-05.1/D-05.2 must not be reopened or re-decided. Correction execution remains disabled until their technical specifications and D-05.3–D-05.12 are resolved.

## Completed functionality

- Registration and login.
- Active-user account validation.
- Argon2id hashing and rehash detection.
- Session regeneration and logout.
- CSRF middleware and login route protection.
- Routing, escaping, logging, HTTP error handling, and standalone tests.
- Read-only live database verification.

## Missing functionality

- Business and membership administration.
- Effective tenant authorization and deny-first permission resolution.
- UTC database sessions.
- Catalog and customer application workflows.
- Sale creation and status history.
- D-04 exact-cent discount allocation.
- Sale cancellation with posted-return protection.
- Returns and approval workflow.
- Sales analysis and decision recommendations.
- Least-privilege snapshot immutability controls.

## Database readiness

- Live MySQL version: 8.0.46.
- Live and proposed schemas differ materially.
- The proposed migration was not executed.
- The baseline dump was not executed.
- Live effective grants confirm table-level UPDATE on sales and sale_items, a known immutability conflict.

## Revised MVP scope

1. Business and membership management.
2. Tenant authorization.
3. Product and service catalog.
4. Sales management.
5. Essential return creation and approval.
6. Sales reporting and evidence-based decision support.

Correction workflows remain disabled. Inventory, payments, accounting integrations, and multi-currency support remain out of scope.
