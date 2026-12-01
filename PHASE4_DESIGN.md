# Phase 4 design — POS and sales

2026-11-23. Customers, editable held carts, tax-exclusive sales, manual collections, linked returns/refunds and cash sessions. No offline sync, gateways, tax/FX engine, promotions, accounting, repair work or subscriptions.

## Exact amounts, discounts and snapshots
- Reuse Brick Math/InventoryDecimal: quantity scale 6 constrained by snapshotted unit precision; sale prices and discounts scale 2; private stock values scale 8. All authoritative numbers are strings.
- Gross line amount = HALF_UP(quantity × selling price, 2). Apply each fixed currency line discount first; reject discounts beyond gross. Apply fixed order discount proportionally to remaining eligible line amounts using cumulative HALF_UP currency differences in stable line order. Last cumulative difference clears residual; sum allocated order discounts equals the requested order discount exactly. No percentage/promotion engine.
- Store original gross, line/order discounts and net per line. Selling price override, discounts and partial/credit sales require explicit action permissions. Walk-ins require full applied payment; named active customers are required for unpaid/partially paid sales.
- Invoice snapshots include company/branch/customer/seller/product/unit/serial/price/discount data plus initial tenders and balance. Print these snapshots, not mutable profile/catalog fields. Later collections/returns appear in operational views, without rewriting the original printed invoice.
- Held carts are editable and versioned, owned by their creator unless pos.carts.manage. They reserve nothing. Checkout revalidates membership, prices, permissions, activity, quantities and serial availability under locks. Optional expected_total rejects changed quote totals.

## Stock operations
- InventoryService gets explicit sale and sale_return document workflows. Sales issue ordinary stock through the existing moving-average calculation and serial stock at tracked receipt cost. Services never create stock documents/movements.
- Store private original issue value per sale line and serial receipt-cost snapshots. Cashiers need sales posting permission, not stock adjustment or valuation permissions. Cost data stays out of response/print/error/audit payloads unless both existing cost permissions are held.
- Returns append new movements, never rewind prior stock history. Ordinary restocks use cumulative pro-rata original issue value at scale 8; serial restocks use the originally issued identity/cost. Only exact originally sold serials, once. No-restock records a disposition/reason and credits without adding sellable stock. Service returns credit only.
- Direct inventory reversal of sale/return documents is forbidden. Corrections use original-sale-linked returns. Posted returns/refunds are immutable; return/refund voiding is not exposed in this milestone.

## Collections, allocations and return credits
- Each tender is a separate manually recorded collection. Cash amount is the amount applied/recorded, tendered cash must cover it, and change = tendered − applied; change is not revenue or customer credit. Electronic tendered values, if provided, must equal recorded amount. Checkout payments cannot exceed the invoice total.
- Named-customer later collections can be partly allocated or explicitly left as advances. Immutable allocation originals plus reasoned partial reversal events preserve history. Transactional sale/collection counters remain reconcilable to the records.
- Return credit per line = round(original net × cumulative returned quantity / sold quantity, 2) minus prior return credit. Cumulative eligible quantities/serials cannot exceed the sale.
- Return credits first reduce original outstanding receivables. Any excess releases existing paid allocations (latest allocation first), creating actual unallocated collection credit. No collected money means no refundable credit. Returning goods and refunding money are separate actions.
- Refunds consume real unallocated collection balances. Linked return refunds are additionally capped by that return's refundable amount less prior refunds. Named customer advance refunds may use real unallocated credits; gross unpaid invoices must be settled/credited before that money is refundable. Walk-in refunds require their original linked return and source sale collections.
- Collection reversal requires zero active allocations and no refunds. A cash reversal requires its original session still open and appends a corrective cash-out entry; after closure, use an authorized credit refund through a current open session instead. Noncash reversals preserve their originals. No external payment verification or transfer occurs.

## Registers and locking
- Branch registers have one open session at a time, backed by a partial unique index. Session is assigned to an authorized company/branch cashier. Cashiers use their own sessions; register managers may manage other assigned sessions.
- Cash receipts use recorded applied amounts, excluding change and electronic tenders. Cash refunds and reasoned cash-in/out create signed immutable entries. Expected cash = opening float + signed entries; a transactional cache supports exact bounded closing calculation. Reject cash outflows beyond expected cash.
- Close stores counted cash, expected snapshot, variance and reason. No entries into closed sessions. Close/checkout/refund/open all acquire the same exclusive company row first, so a close cannot orphan a cash entry.
- Lock order: exclusive company → cart/sale/return/collection/register session as needed → stock document → ascending products → balances/serials. Exclusive company serialization is compatible with purchasing and existing inventory shared company locks; no lock upgrade. Revalidate action/state inside transactions. Unique company request keys/stock links/invoice references and constraints complement locks.

## Authorization and read/report boundaries
- Extend protected built-in roles deliberately; custom roles and delegation unchanged. Cashier: POS, customer lookup/create, branch sales/collections, own carts/register operations; no automatic overrides, discounts, returns/refunds, costs or broad financial reports. Manager: explicit operational overrides/discount/credit/return/refund/register approvals. Accountant: receivable/collection/report access, not cashier pricing overrides. Owner: full company scope. Platform capability alone grants nothing in a tenant.
- Company/branch/location/action/record checks on every read/write. Sales snapshots are public operational amounts; private inventory costs need both products.view_cost and inventory.view_valuation. Audit metadata includes identifiers/actor/reason, not automatic financial/cost values.
- Paginated scoped database queries and fixed-point SQL aggregates for reports; no unbounded whole-company in-memory aggregation. SQLite tests use exact custom decimal aggregate support where native SQL numeric arithmetic would coerce strings to floats. PostgreSQL uses NUMERIC.
- Distinguish gross sales, return credits, collections, refunds, receivables, unallocated credits and register cash; no profit or full-accounting metrics.

## Verification / activation
Baseline regression and representative existing browser flows; focused HTTP/security/precision/reconciliation tests for each slice; independent-process PostgreSQL contention for stock/serial checkout, duplicate keys, returns, collection/refund spending, register opens and close/cash races, with actual observed lock waits. Desktop/mobile/printing with disposable fixtures. Additive application migrations and permission refresh are operator actions only.

## Verified printing and implementation refinements (2026-12-01)
- Held-cart submissions use the current server-provided cart ID/version after Inertia redirects, including immediate checkout without reloading. Display metadata is reloaded from company-scoped products; names/types never enter authoritative client pricing or cost calculations.
- Product/customer/reference searches use case-insensitive database operators. Product on-hand search uses a scoped correlated balance subquery; response DTOs omit private cost fields.
- Registers support explicit authorized cashier assignment; the selector exposes only minimal company-member names/IDs to register managers. A missing model import in that new selector was detected and corrected during final tests.
- Browser printing preserves original snapshots and initial balances/tenders; live allocation/return history stays on the operational invoice. A4 uses 15mm margins; thermal uses valid 80 × 200mm media with 3mm margins. Rows/thermal items and summary blocks avoid internal page breaks. Print ligatures are disabled to retain reliable seller/item text in Firefox PDF extraction. No physical printer certification is implied.
- A guarded 44-service-line paid fixture exercises real print pagination without inventory changes. Read-only fixture reconciliation verifies ledger/balance totals, original issue/restock costs, allocation/reversal/funding caches, invoice balances, register cash and restored purchase receiving counters.

Former staff accounts referenced by register sessions or held carts are retained after membership removal. Profile deletion checks those references and returns validation before logging out, preserving historical ownership and avoiding a foreign-key failure. This is independent of company stock/cash posting locks.
