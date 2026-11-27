# Phase 3 — Outstanding Decisions Register

This register records decisions that block implementation or migration approval. Recommendations are proposals only; none is approved by being documented here. Record the decision owner, date, and evidence when a human decision is made. Until then, retain the current fail-closed draft behavior where specified.

| ID | Decision and options | Impact if unresolved | Recommendation for review | Status |
|---|---|---|---|---|
| D-01 | **Supported currencies and minor-unit precision.** The project owner has approved TZS as the only supported currency for the first release. `DECIMAL(15,2)` remains the monetary storage type, values with more than two decimal places must be rejected, and no silent rounding or automatic currency conversion is permitted. Additional currencies require a separately reviewed and approved change. | Applying unsupported currencies or fractional scales would misrepresent monetary facts. | Retain TZS-only validation and exact two-decimal minor-unit conversion; reject all other currencies and excess scale. | **APPROVED BY PROJECT OWNER** |
| D-02 | **Zero-value returns.** Policy C is approved: zero-value return lines and zero-total returns are permitted, while a physical return quantity remains strictly positive and cannot exceed the remaining returnable quantity. A zero monetary value does not mean that no physical return occurred. | The temporary positive-only checks could strand remaining quantity and would prohibit approved quantity-only returns. | Permit zero-cent lines and zero-total return headers, with positive quantity enforcement. Zero-value returns require conditional approval under D-03. | **APPROVED BY PROJECT OWNER** |
| D-03 | **Conditional return approval.** Ordinary positive-value returns may be posted by authorized staff without separate approval. Approval is required for zero-value returns, returns exceeding the configured refund threshold, returns outside the configured return period, unusual corrections or adjustments, and previously cancelled or otherwise exceptional transactions. Approval of an exceptional category does not authorize return against a cancelled sale; that workflow remains blocked. The Business Owner may approve. An Authorized Business Manager may approve only when explicitly granted the required effective permission. Sales Staff cannot approve. The creator and approver must be different people regardless of whether the creator is OWNER or MANAGER. The Business Owner exclusively controls the refund-threshold and allowed-return-period configuration; Authorized Managers may view it but cannot change it; Sales Staff cannot view or change configuration-management values. Configuration versions are append-only historical snapshots; every pending or posted return retains the version applicable at creation. `REJECTED` is a distinct approved terminal status. A rejected return remains permanently rejected, cannot be resubmitted or reversed, consumes no quantity or money, and is not equivalent to `CANCELLED`. | The schema must represent versioned configuration, pending approval, append-only approval audit evidence, explicit status determination, and terminal rejection. The proposed SQL has no return-status default and links approval decisions to status history. | Implement append-only configuration versions and return snapshots, explicit `POSTED`/`PENDING_APPROVAL` creation, duplicate/conflict prevention, creator/approver separation, append-only approval/status audit, and application enforcement of all prohibited outward transitions from `REJECTED`. Keep cancelled-sale correction returns blocked. Resubmission or reversal of a rejected return requires separately approved future policy. | **APPROVED BY PROJECT OWNER** |
| D-04 | **Sale-level discount allocation. APPROVED BY PROJECT OWNER:** allocate proportionally over eligible sale items using original pre-discount `line_subtotal` weights and integer TZS cents. Use largest-remainder rounding: floor each exact proportional share, then distribute the remaining cents by descending exact remainder, breaking ties by ascending `sale_item_id`. This supersedes independent per-item half-up rounding and assigning the full signed residual to the final item. | Existing `sales.discount_amount`, `sale_items.line_subtotal`, `sale_items.allocated_discount`, and `sale_items.line_total` persist the necessary values. Row-level CHECK constraints cover bounds/equations, but SQL does not enforce proportional arithmetic or cross-row reconciliation. | Implement the approved integer-cent formula, bounds, exact transactional reconciliation, and overflow-safe arithmetic. Partial returns continue to use original recorded discounted `line_total`; no separate line discount is introduced. | **APPROVED BY PROJECT OWNER** |
| D-05 | **Controlled correction policy direction.** The Project Owner approved Option A — Controlled Correction: preserve the original sale and all posted returns; do not silently overwrite/delete historical financial records; record exceptional corrections as separate auditable events linked to the original sale; require explicit authorization and a documented reason; prohibit ordinary cancellation when posted returns exist. This is a direction, not approval of every correction scenario or the detailed workflow. | Corrections could otherwise mutate financial history, alter return eligibility, or produce inconsistent transaction-period and sale-cohort reports. | Preserve D-05.1 and D-05.2 as approved policies. Keep correction execution unavailable until D-05.3–D-05.12 and the technical specifications for D-05.1/D-05.2 are resolved and approved. | **POLICY DIRECTION APPROVED BY PROJECT OWNER** |
| D-06 | **Historical cost completeness and margin.** Decide whether future sale creation must require a non-NULL `sale_items.unit_cost`; decide how unknown costs and return-adjusted gross margin are reported. | Existing cost snapshots may be NULL. Current catalog cost cannot reliably reconstruct historical cost, and return-adjusted margin needs cost disposition/accounting rules out of scope. | Preserve NULL as unknown; never backfill current catalog cost. Report margin only for known-cost lines and separately disclose coverage. Leave return-adjusted margin undefined until accounting treatment is approved. | Pending business/accounting approval. |
| D-07 | **Runtime privilege and immutability model.** Review effective global/schema/table/column privileges and active roles; decide separate identities and least-privilege rights for runtime, authorization administration, and migration. Resolve earlier reported table-level `UPDATE` on `sales` and `sale_items`. | Table-level UPDATE defeats column-limited recommendations and permits changes to financial history/snapshots. Proposed history tables are not append-only by DDL alone. Direct grant output may omit privileges inherited through other scopes or roles. | Capture current `SHOW GRANTS FOR CURRENT_USER()` and active-role evidence. Replace broad runtime UPDATE with approved column-scoped status/current-owner rights; prohibit runtime history/snapshot UPDATE/DELETE/TRUNCATE/DDL. Do not apply grants until separately authorized. | Pending security/database-owner approval and evidence collection; no grant change applied. |
| D-08 | **Authorization locking and concurrency protocol.** Approve the mixed `SELECT ... FOR SHARE` authorization-parent reads and `SELECT ... FOR UPDATE` financial serialization in 02, or select a different tested protocol. Confirm deterministic order, current reads, target-return locking, retry policy, and all application/admin writer participation. | If any writer bypasses parent locking, stale authorization or missing relationship-row races are possible. Excessive X locking can serialize unrelated transactions; a compliant design still may deadlock. | Review the mixed lock matrix in 02 and 07, retain one universal deterministic parent order, and require executable concurrency/deadlock tests before implementation. Treat the protocol as application-enforced, not MySQL-enforced. | Design proposed; engineering/security approval and tests pending. |
| D-09 | **Reporting and return-adjusted margin policy.** Confirm transaction-period recognition (sales by `sale_date`, returns by `return_date`) and sale-cohort attribution (returns linked to the original cohort through an as-of time). Decide any future adjustment/correction treatment. | Reports can show different period results depending on recognition basis. Cancellation and return-linked-to-cancelled-sale filtering must be consistent. Margin after return cannot be derived without cost/disposition policy. | Retain both documented perspectives, label the basis and as-of time, exclude cancelled sales/returns from ordinary net sales, and report returns separately from margin until a policy is approved. | Definitions proposed; business/accounting approval pending. |
| D-10 | **Live schema evidence and migration validation.** Confirm target MySQL version, actual tables/columns/parent indexes, effective grants, and compatibility using retained raw evidence and a disposable copy. | The checked-in baseline is a dump, not proof of current schema; the current inspection tool has no configured connection. DDL compatibility and index plans are not verified. | Before migration approval, retain `SHOW TABLES`/`information_schema.tables`, `SHOW CREATE TABLE`, `SHOW INDEX`, `SHOW GRANTS FOR CURRENT_USER()` plus active roles, successful disposable-copy DDL execution, rollback evidence, and representative `EXPLAIN` results. Never execute the checked-in destructive baseline dump. | Pending independent database evidence and validation. |

## Decision record

D-01, D-02 and D-03 are approved by the project owner. D-01 permits TZS only; D-02
permits zero-value/zero-total Policy C returns; D-03 establishes conditional approval
and separation of duties, including an approved permanent `REJECTED` status.
D-04's proportional integer-cent sale-level discount policy from original line
subtotals and the largest-remainder rounding algorithm are approved by the Project
Owner. The original independent-half-up/final-item-only residual procedure was
superseded after mathematical validation found it can violate item bounds. The
Project Owner also approved the D-05 controlled-correction policy direction,
D-05.1 the metadata-correction policy, and D-05.2 the financial-adjustment policy.
These two approved policies preserve immutable original facts and require
separate auditable correction events. Their technical specifications and D-05.3
through D-05.12 remain pending as listed below. D-06 through D-10 remain pending
or require separate implementation/evidence approval. No migration, grant,
application workflow, or concurrency test is approved as implemented merely by
these decisions.

### D-05 policy direction and unresolved business decisions

The approved D-05 direction is Option A — Controlled Correction. This approval
does not authorize any correction to be posted and does not resolve any item below.
Each item requires an explicit Project Owner decision:

| ID | Unresolved decision | Choices requiring owner direction | Status |
|---|---|---|---|
| D-05.1 | Metadata correction policy | Approved policy: non-financial metadata may be corrected only as a separately recorded controlled-correction event; the original sale facts remain immutable and the correction must preserve audit evidence and an explicit reason. | **APPROVED POLICY; TECHNICAL SPECIFICATION PENDING** |
| D-05.2 | Financial adjustment policy | Approved policy: financial corrections must be recorded as separate auditable financial records; positive and negative adjustments are supported, zero-value adjustments are rejected, adjusted totals cannot become negative, written reasons and applicable evidence are required, independent approval is required, requester self-approval is prohibited, posting is atomic and idempotent, and reversals preserve history. Pending-return values must be reserved and conflicts with posted returns or active reservations prohibited. | **APPROVED POLICY; THREE TECHNICAL SPECIFICATIONS PENDING** |
| D-05.3 | Sale-item and quantity correction | Whether item identity or sold quantity may be corrected; how correction affects item/product reporting and returnable quantities; and how the event records before/proposed values without changing the sale-item snapshot. | Pending |
| D-05.4 | Customer and transaction information | Whether customer association or other transaction identifiers are correctable; same-business customer validation; and how any corrected association is represented without altering the original sale. | Pending |
| D-05.5 | Corrections with posted returns | Whether a correction may target a returned item or sale with posted returns; whether/how it may affect the remaining returnable quantity/value; and what happens if an adjustment would make existing posted returns exceed a newly considered corrected amount. Posted return rows/amounts must remain unchanged. | Pending |
| D-05.6 | Requester authority | Which active business memberships may submit requests and which role/permission checks apply. | Pending |
| D-05.7 | Approver authority and separation of duties | Whether approval is owner-only or may be delegated to a manager with explicit permission; whether requester may approve; whether approver and poster must differ; and whether dual control is required. D-03 return separation rules do not automatically apply. | Pending |
| D-05.8 | Lifecycle states and transitions | Exact state names and allowed transitions, rejection finality, repeat requests after rejection, withdrawal/cancellation before posting, post-approval amendments, reversal/compensating corrections, and required reasons for each transition. | Pending |
| D-05.9 | Posting authority and atomicity | Whether the approver may also post, which membership/permission may execute posting, and the required atomic transaction boundary between correction event and lifecycle history. Approval must not be treated as posting. | Pending |
| D-05.10 | Duplicate and conflicting requests | Idempotency-key policy; whether multiple open requests per sale or overlapping target fields are allowed; how concurrent requests are serialized; and whether correction cases may be superseded. | Pending |
| D-05.11 | Reporting and effective date | Transaction-period recognition date, sale-cohort attribution/as-of treatment, separate versus adjusted measures, and historical snapshot/report reproducibility. | Pending |
| D-05.12 | Supporting evidence and retention | Whether evidence is mandatory for specific correction types; permitted evidence references/storage; who may access it; and retention, redaction, and audit requirements. | Pending |

Proposed authorization baseline for review (not approved): an active same-business
membership with an effective request permission may request; the current Business
Owner, or an active Manager with explicit effective approval permission, may
approve/reject; a fresh explicit permission is required to post. Ownership is
validated through `business_ownerships`, with existing deny-first user, business,
membership, and permission checks applied at every stage. Recommend requester/
approver separation; whether the poster must also be a different person remains
open. No role grants, permission grants, or self-approval rules are authorized by
this proposal.

Until these decisions are resolved, correction posting is denied. The proposed
case and status-history entities are a documentation-level architecture only;
they do not finalize any pending policy or make D-05 implementation-ready.

### D-04 mathematical validation and recorded owner decision

With four eligible line subtotals of 1 cent each (`S = 4`) and a 2-cent sale
discount (`D = 2`), each exact share is 0.5 cents. Independent half-up gives
`[1,1,1,1]`; the residual is `-2`; assigning it to the final item gives
`[1,1,1,-1]`. This violates nonnegative allocation, even though `0 <= D <= S`.
The fixed-last rule can therefore reconcile the total but cannot guarantee both
bounds and support for every otherwise valid input.

Additional checks confirm the issue is not isolated: for ten 1-cent lines and a
5-cent discount the final allocation becomes -4 cents. Exhaustive enumeration of
17,294 small positive-weight cases found 483 out-of-bounds results with the
documented rule. A 1-cent discount over weights `[1,2,3]` and a near-full discount
of 11 cents over four 3-cent lines happened to remain in bounds; passing individual
examples does not prove the rule generally safe. Equal remainders require a stable
tie-break. Zero line-subtotal items are disallowed by the existing baseline row check
(`line_subtotal > 0`) and therefore are not eligible under that schema.

The Project Owner selected and approved largest remainder. Compute exact integer
quotients/remainders:

`q_i = floor(D × L_i / S)`, `r_i = (D × L_i) mod S`,
`K = D - SUM(q_i)`.

Since `sum(D × L_i / S) = D`, `K` is the integer sum of fractional parts, so
`0 <= K < n` for `n` positive-weight items. Add one cent to the `K` largest
remainders; break equal remainders by ascending `sale_item_id`. Each final
allocation is either `q_i` or `q_i + 1`, and the allocations sum to `D`.
Because `0 <= D <= S`, each exact share is within `[0,L_i]`; a line with `q_i=L_i`
has zero remainder and cannot need an extra cent. Thus the algorithm preserves
per-item bounds, deterministic tie-breaking, proportionality, and exact
reconciliation. It does not preserve independent half-up rounding or the rule that
the entire residual goes to the last item. A bounded redistribution beginning from
half-up values also changes final per-item rounding/residual placement and needs an
explicitly approved priority and tie-break.

A more general bounded-residual procedure could first compute the independent
half-up targets `h_i`, then apply `R = D - SUM(h_i)` one cent at a time without
crossing bounds. Since each exact share is within `[0,L_i]` and `L_i` is an integer,
each initial half-up target is also individually within those bounds. When
`R < 0`, remove cents only from positive allocations; when
`R > 0`, add cents only where `L_i - h_i` leaves headroom. Such a redistribution is
feasible for `0 <= D <= S` because the total removable amount is `SUM(h_i) >= -R`
when `R < 0`, and total headroom is `S - SUM(h_i) >= R` when `R > 0`. However,
the recipient order materially affects the result. If the correction selects exactly
the `K` highest remainders, breaking ties by ascending `sale_item_id`, it is
equivalent to largest remainder; other orderings require their own owner-approved
proportionality and tie-break rules. This preserves half-up only as an intermediate
target, not as the final independent rounding of every line.

At the `DECIMAL(15,2)` maximum, the valid near-full case
`S = L = 999999999999999` cents and `D = 999999999999998` cents produces
`D × L = 999999999999997000000000000002`, exceeding signed 64-bit range, while
the final line total is 1 cent. Implementations need arbitrary-precision integer
arithmetic or a proven overflow-safe method.

**Decision recorded:** the Project Owner approved largest-remainder allocation with
descending exact remainder and ascending `sale_item_id` ties, superseding independent
half-up/final-item-only residual. The D-04 rounding-policy decision is resolved;
application implementation, overflow-safe arithmetic, and invariant tests remain
pending. D-05's controlled-correction direction is approved, as are D-05.1 and
D-05.2 policies. D-05.1/D-05.2 technical specifications, D-05.3 through D-05.12,
and D-06 through D-10 remain unresolved and are not changed by this decision.
