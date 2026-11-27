# Revised MVP Implementation Roadmap

Implementation is intentionally paused. This roadmap becomes executable only after the Stage B review and separate implementation authorization.

## MVP modules

1. Business and membership management.
2. Tenant authorization.
3. Product and service catalog.
4. Sales management.
5. Essential returns and approvals.
6. Sales analysis and business decision support.

## Stage B prerequisites

- Human review of live evidence and live-versus-proposed comparison.
- Database-owner approval for a forward-only migration.
- Disposable-copy execution and rollback evidence.
- Resolution of D-06 through D-10.
- Resolution of D-05.1/D-05.2 technical specifications and D-05.3–D-05.12 where they affect future implementation.
- D-08 concurrency protocol approval.
- D-07 privilege model approval.

## Implementation sequence

1. Add UTC session setup and exact DECIMAL/minor-unit helpers.
2. Implement tenant, membership, role, permission, and deny-first authorization.
3. Implement business, ownership, and membership workflows.
4. Implement category, product/service, SKU, and customer workflows.
5. Implement atomic sales and D-04 largest-remainder allocation.
6. Implement sale status history and cancellation protection.
7. Implement atomic return creation, partial/repeated eligibility, D-02 values, and D-03 approvals.
8. Implement transaction-period and sale-cohort reports.
9. Implement product ranking, growth/decline, discount effects, and return trends.
10. Implement evidence-based recommendations with known-cost margin limitations.
11. Add concurrency, rollback, authorization, immutability, and reporting tests.
12. Complete release and deployment evidence.

## Explicit exclusions

- No inventory or stock management.
- No payment or accounting integrations.
- No tax engines or ledgers.
- No multi-currency support.
- No D-05 correction posting.
- No live migration or privilege changes without separate approval.
