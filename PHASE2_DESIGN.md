# Phase 2 design — catalog and auditable inventory

Date: 2026-11-05. Scope: company catalog, serial identities, opening stock, adjustments, reversals, ledger, balances and low-stock reporting. Purchases, POS, transfers, reservations, service jobs, imports and attachments remain unavailable.

## Precision and valuation

- One company currency. Existing currency settings are retained; changing currency is blocked once inventory has been posted. There is no FX or tax engine in this milestone.
- Selling prices: fixed-point decimal (20,2). Receipt-cost suggestions and actual receipt unit costs: decimal (24,8). Suggestions never become actual cost without explicit input on a receipt/correction document.
- Quantities: decimal (24,6), constrained by unit precision (0–6); serial products require unit precision zero and integral quantities matching explicit serial entries.
- Inventory values and value movements: decimal (38,8). Intermediate arithmetic uses the already installed Brick Math 0.14.8 arbitrary-precision decimal library, never PHP/JS floats. All authoritative amounts travel as decimal strings.
- Ordinary stock: perpetual moving weighted average per company/product/location. Receipts add quantity × entered actual unit cost, rounded HALF_UP to eight value decimals. Issues remove current value × issue quantity ÷ current quantity, rounded HALF_UP to eight decimals. The displayed average is value ÷ quantity rounded to twelve decimals; it is never used as an authoritative rounded input for an issue.
- When issuing the entire balance, remove all remaining value exactly. A zero balance always has zero value. Receipt/issue rounding is represented in the posted value movement, so sum(ledger value deltas) equals cached inventory value exactly at eight decimals.
- Serials: receipt costs are stored per identity; issues use the selected identities' actual costs. Serialized line value is the exact sum of those costs. No valuation/profit is inferred from selling price.
- Currency display rounds HALF_UP to two decimals on the server; valuation storage and ledger reconciliation remain at eight decimals. UI forms submit strings and show posted server totals. No profit report.
- PostgreSQL uses native NUMERIC fields. SQLite functional tests use text for fixed-point fields to avoid SQLite REAL conversion; exact arithmetic remains in PHP. SQLite tests are not evidence of PostgreSQL locking behavior.

## Catalog and access

- Category, brand and unit names use trimmed, case-normalized company-unique keys. Codes, SKUs and optional barcodes are normalized to uppercase and unique within a company. Serials are trimmed and uppercased, unique per company/product; punctuation remains significant.
- Category/brand/unit references must belong to the product's company. Inactive references remain visible on existing products but cannot be newly assigned. Records are retained and deactivated, with no destructive catalog deletion endpoint; database foreign keys also restrict referenced deletion.
- Product types: stock, serial, service. Service products have no balances, serials or movements. Product type and base unit are frozen after any posted history, including reversed history. Unit quantity precision is frozen once used in posted history.
- Platform access never bypasses company membership, permissions or branch access. Catalog is company-wide; every inventory location is checked against explicit allowed branches (Owners retain their existing all-branch rule). Active branch selection filters inventory views when selected.
- Product cost suggestions require products.view_cost. Actual costs, values and average costs require both products.view_cost and inventory.view_valuation. Receipt creation/posting requires those rights as well as the operation permission. Negative adjustments and reversals may operate without exposing valuation, subject to their action permissions.
- Response serializers explicitly allow-list fields. Sensitive costs are omitted, not sent as hidden columns. Forged cost fields by a non-cost user are rejected. Inventory audit entries contain document metadata only; product audit entries omit cost suggestions. Errors never include private costs or values.
- Owner: all permissions. Manager: catalog, cost/valuation and inventory operations including reversal. Inventory Staff: catalog, costs/valuation, opening and adjustments; reversal requires a Manager/Owner or explicit custom grant. Cashier and Service Manager retain product lookup/selling price only. Accountant receives inventory/ledger/valuation read access. Existing custom roles are not silently expanded.

## Documents, posting and locking

- Each document belongs to exactly one company, branch and location, with reference, effective date, recorded/posting times, reason, actor snapshots, line items, state and unique company/request UUID.
- Opening, positive adjustment and negative adjustment start as immutable drafts, then are explicitly posted. Drafts can be reviewed before posting. Incorrect drafts may be abandoned and recreated; there is no posted edit/delete endpoint.
- One product per document line, at most one line per product in a document. Multiple products are posted atomically. Draft lines snapshot product type/unit and must still match at posting.
- Valuation/dependency order follows posting sequence. Effective dates do not retroactively reorder costing. A zero threshold disables low-stock alerts.
- Request keys provide draft-creation idempotency. Repeating the same canonical payload returns the original document; changing the payload under the same key is rejected. Posting an already posted document is a no-op; it never repeats ledger entries.
- Draft creation takes the existing company write lock to serialize request-key claims. Posting first holds a shared company lock, revalidates membership/permissions, locks the document, then locks products in ascending ID order, balance keys in product/location order and serial identities in normalized order. Product locks intentionally serialize a product across locations as well, protecting product tracking rules and cross-location serial uniqueness. This is a documented coarse lock, not an unlocked first-balance upsert.
- First balance creation occurs only while holding the product lock, with a company/product/location unique database constraint. Subsequent writes lock the same balance row. Company configuration/role edits take the existing exclusive company lock and cannot race active posting. Inactive products, branches and locations cannot receive new stock postings.
- Opening is permitted only when no posted movement has ever existed for the product/location, including reversed movements. Concurrent/duplicate openings are rejected after acquiring the inventory locks; uniqueness and request keys provide further safeguards.
- Negative adjustments reject insufficient physical stock and require explicit available serials. Positive adjustments are corrections, not purchase receipts, and require a reason plus explicit actual costs.
- Balances are a transactionally maintained cache. Each immutable ledger entry records signed quantity/value deltas, resulting balances, document/line/product/location/branch/company, actor snapshot and optional serial identity. Summing deltas reconciles to the cache. There is no balance-edit endpoint.

## Reversal and serial lifecycle

- A reversal is a reason-required posted compensating document linked uniquely to its original. An original remains posted with reversal metadata. Reversals cannot themselves be reversed in this milestone, and an original cannot be reversed twice.
- Every affected balance and serial must still point to the original as its latest unreversed posting. Later dependencies must be reversed first. All eligibility checks run before compensation; a multi-line reversal either restores all lines or none.
- Lines preserve exact before/after quantities/values and prior active-line pointers. Reversal appends negated ledger entries and restores the exact prior snapshots and pointers. Historical rows are never edited or deleted. Zero balances clear residual value.
- Serial identities retain current location, in_stock/adjusted_out state, actual receipt cost, active-line pointer and receipt-reversed marker. Negative issues retain the identity and cost. Reversing an issue restores the same identity and exact previous cost/state.
- Reversing a serial receipt retains the identity as adjusted_out with a reversed-receipt marker. Ordinary receipt submissions cannot silently recreate it. An explicit positive-adjustment correction option may reuse a fully reversed receipt identity at the same location only, requiring inventory.reverse in addition to adjustment/cost rights. That correction snapshots and audits the old state. An ordinary adjusted-out serial must be restored by reversing its issue; re-entry is not a transfer workflow.

## Verification and activation

- Existing regression tests plus catalog, isolation, leakage, precision, posting, idempotency, lifecycle, reversal and reconciliation tests.
- Dedicated disposable PostgreSQL integration/concurrency tests must use independent processes/connections and prove actual contention on the same product/balance. Test concurrent decrements, duplicate openings and duplicate requests. Refuse application-database destructive setup.
- Application migrations and permission refresh are operator actions after implementation. No application resets, .env changes, demo transactions, email or deployment.

## Implemented boundaries and extension points

- `InventoryDecimal` owns exact arithmetic; `CatalogService` validates company-wide catalog changes; `InventoryService` owns document creation/posting/reversal; `InventoryRead` builds explicit permission-filtered responses. Controllers and Form Requests keep HTTP validation/authorization separate from posting transactions.
- Database composite foreign keys prevent cross-company references; unique identity/request/reversal constraints and PostgreSQL state/nonnegative-balance checks complement transaction locks. Eloquent guards protect normal posted document/line/ledger mutation. Database owners and bulk SQL remain trusted infrastructure, not an application workflow; future modules must call the posting service.
- Lock ordering is company → document → ascending products → balance/serial rows. Product locks are deliberately coarser than location-only locks: this milestone favors safe first-balance creation and serial identity uniqueness over maximum throughput. Reversal also locks products first, so serial lock order cannot deadlock concurrent postings of the same product. Future throughput changes require renewed PostgreSQL contention tests.
- Historical dates are descriptive and bounded by the company-local current date; posting sequence controls valuation. Actor names are snapshotted so history survives later account renames/removal where existing account-retention policies permit it.
- Draft inputs are not editable in this milestone. Posting rechecks membership, current permissions, branch/location/product activity and product tracking/unit snapshots. Failed posting/reversal rolls back every balance, identity and ledger write.
- Input limits: 50 distinct product lines/document, 200 serial entries/line, 12 integer digits for entered quantity/cost/price/threshold; quantity fractional scale follows the unit, cost scale is 8, selling-price scale is 2. Cache quantity/value bounds are checked before commit.
- Purchases, sales, returns, transfers and repair-parts workflows are extension points, not enabled document kinds. They must preserve idempotency, costing, company/branch checks and immutable history. No reservation/available figures or profit claims are inferred in this milestone.
