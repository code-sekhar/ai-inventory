# Phase 3 — suppliers, purchasing and supplier payables

Implementation includes supplier profiles, purchase orders, partial receipts through the existing inventory service, supplier bills, manual payment records and allocations. **Application activation is pending.** This session did not migrate/seed the configured application database, change `.env`, modify existing accounts/platform access, send external messages or deploy.

## Activate this checkout

Dependencies are already installed. Read migration status before activation:

```bash
php artisan migrate:status --no-interaction
php artisan migrate
php artisan db:seed --class=PermissionSeeder
composer run dev
```

The only pending application migration is `2026_11_18_094831_create_purchasing_and_payables_tables`. It creates supplier/purchasing/payable tables, adds nullable purchase links to existing stock documents/lines and extends the PostgreSQL stock document kind check. Existing inventory rows remain intact. All seven earlier migrations, including Phase 2 and platform administration, are already applied.

The existing `Database\Seeders\PermissionSeeder` creates missing permission names and synchronizes protected built-in roles for each company through `PermissionCatalog`, then clears the permission cache. It creates no users, credentials, stock, bills or payments; custom roles/memberships and platform flags remain intact. Existing companies need this refresh. New-company onboarding seeds the roles automatically. Custom roles require explicit new grants within existing delegation limits; legacy purchasing permissions do not automatically unlock the new workflows.

Use your normal backup/release procedure before application schema changes. Never reset a real installation. The Phase 3 rollback refuses to discard retained orders/payments; use forward migrations after records exist.

Sign in at your existing `/login`, select a company and allowed branch, then use the Purchasing links. Development origin is normally `http://localhost:8000`. Platform status alone cannot authorize tenant screens. `composer run dev` starts the normal development services; alternatively run `php artisan serve` and `npm run dev` in separate terminals. Use `npm run build` for production assets. This milestone does not deploy the application or configure external services.

## Screens and routes

| Screen | Route |
| --- | --- |
| Suppliers: search/status/sort/pagination | `/purchasing/suppliers` |
| Supplier profile and branch-scoped statement/history | `/purchasing/suppliers/{id}` |
| Supplier create/edit | `/purchasing/suppliers/create`, `/purchasing/suppliers/{id}/edit` |
| Purchase orders and receiving progress | `/purchasing/orders` |
| Order create/edit/detail | `/purchasing/orders/create`, `/purchasing/orders/{id}/edit`, `/purchasing/orders/{id}` |
| Goods receipts | `/purchasing/receipts` |
| Receipt draft/review/detail | `/purchasing/receipts/create?purchase_order_id={id}`, `/purchasing/receipts/{id}` |
| Supplier bills | `/purchasing/bills` |
| Bill draft/create/edit/detail | `/purchasing/bills/create?purchase_order_id={id}`, `/purchasing/bills/{id}/edit`, `/purchasing/bills/{id}` |
| Manual payments and allocation history | `/purchasing/payments`, `/purchasing/payments/create`, `/purchasing/payments/{id}` |
| Unpaid, due and overdue bills | `/purchasing/payables`, `?status=due`, `?status=overdue` |

Detail screens expose only authorized confirmation, closure, posting, void and allocation/reversal actions. Receipts reuse the inventory document review and compensating reversal screen. Reversal results link to original/compensating documents under `/inventory/documents/{id}`. Supplier history previews link to complete filtered lists. Header branch selection filters operational lists, statements and totals; other staff also need explicit branch grants.

## Recommended manual sequence

Use a disposable/training company for trial transactions.

1. Create an active supplier with a company-unique code, contact information and payment terms. Confirm search/status filtering and profile editing. Referenced suppliers are retained/deactivated; there is no opening payable balance field.
2. Create a purchase draft for an authorized active location. Add stock or serial products with quantities and agreed tax-exclusive unit prices. Use an ordinary product's fractional unit when testing decimals; serial products require whole units. Save, edit and confirm. Confirmation freezes commercial lines and snapshots. Stale draft versions receive validation feedback.
3. Receive part of each ordered quantity with explicit actual unit costs and serials (`SERIAL | COST`, one per line). Review the receipt draft, then post it. Verify received/remaining quantities, location balances, ledger and serial states. No bill or payment should appear automatically.
4. Post a second receipt for the remaining quantities at different actual costs. Reject an excessive receipt without partial stock updates. Agreed order prices stay unchanged; actual receipts drive inventory valuation.
5. Create a supplier bill for **part** of an ordinary receipt quantity, with matching actual receipt cost. Partial quantities may use the unit's supported 0–6 decimal precision; they are not restricted to the entire receipt line. Select individual whole-unit serial portions where applicable. Enter invoice reference/date/due date, review the server total, optionally edit the draft, then post. Stale bill edit tokens and posted edits are rejected.
6. Bill the remaining quantity on another invoice. Verify cumulative currency rounding reconciles to the receipt total. Try an excessive quantity, mismatched cost or duplicate normalized invoice reference; each must fail. Inventory remains unchanged when posting bills.
7. Record/post a manual supplier payment larger than a bill. It remains an unallocated advance until explicitly allocated. No transfer or provider verification occurs. Allocate part of it, then another part; verify payment availability and bill outstanding independently.
8. Inspect the supplier statement and due/overdue lists. Gross unpaid bills and unallocated credits remain separate, with no automatic netting. Select one branch and verify other branches' bills/payments/totals disappear.
9. Try voiding an allocated bill/payment: it must require allocation reversal first. Reverse allocations with reasons, void the bill, then reverse eligible receipts. Later stock dependencies must still be reversed first. Verify exact stock and PO remaining restoration. A closed order is not silently reopened by reversal.
10. Close remaining order quantities with a reason, or cancel an order with no net receipts. Confirm receiving is unavailable for a closed/cancelled order. Void an unallocated manual payment with a reason while retaining its historical amount/state.
11. Test restricted staff: no supplier financial permissions means no bills/payments/statements or private amounts. Actual receipt costs require both existing cost permissions. Check mobile form validation retains input, tables scroll internally and navigation closes after selection.

## Precision and rounding

See PHASE3_DESIGN.md for the implemented algorithm and lock order.

- Quantities and costs remain decimal strings: quantity scale 6 constrained by the base unit; unit costs scale 8; inventory values scale 8. Brick Math performs authoritative arithmetic. No PHP/JavaScript financial floats.
- Ordinary receipt portions identify a source line and accept partial quantities. Each serial identity has its own whole-unit portion and actual receipt cost.
- Billing rounding accumulates **per source receipt**, not independently per portion. Cumulative billed quantities are valued at eight decimals across that receipt, then rounded HALF_UP to two currency decimals. Prior active billed amounts are subtracted. New lines are ordered by portion ID and receive deterministic incremental currency differences.
- Example: three invoices of 0.500001 units against a 1.500003-unit receipt at 1.11111111 cost post 0.56, 0.55 and 0.56, totaling 1.67. Across two half-cent portions of the same receipt, amounts can be 0.01 and 0.00, totaling the receipt's rounded 0.01.
- Zero currency amounts on low-value partial bills are valid. They still consume billed quantities and block receipt reversal until voided. Draft totals are previews; posting rechecks quantities and rounding after other bills.
- Voiding releases billed quantities/amounts. If earlier voids would make a new currency line negative, posting instructs you to void dependent bills and consolidate; it does not silently create a credit note or change valuation.
- Bill cost differences, tax, FX, landed costs and automatic product price changes are outside this milestone. All monetary totals are tax-exclusive. Payments and allocations use two decimals.

## Permissions and protection

New permissions:

- `suppliers.view`, `suppliers.manage`
- `purchases.view`, `purchases.create`, `purchases.update`, `purchases.confirm`, `purchases.close`
- `receipts.create`, `receipts.post`, `receipts.reverse`
- `supplier-bills.view`, `supplier-bills.create`, `supplier-bills.post`, `supplier-bills.void`
- `supplier-payments.view`, `supplier-payments.create`, `supplier-payments.post`, `supplier-payments.void`
- `supplier-allocations.create`, `supplier-allocations.reverse`, `payables.view`

Owner has all company permissions. Manager gets supplier/order/receiving operations, without supplier bills/payments/reports by default. Inventory Staff gets supplier/order lookup and receipt creation/posting alongside existing stock cost rights, without receipt reversal or supplier financial permissions. Accountant gets supplier/order lookup plus bills/payments/allocations/reports and existing cost rights. Cashier, Technician and Service Manager receive no new purchasing rights.

Grant view permissions alongside action permissions. Bill draft editing uses `supplier-bills.create` plus bill view, purchase view and actual-cost rights, with an optimistic edit token. Supplier statements/unpaid reports require payables and bill/payment view rights. Custom roles remain constrained by delegable authority.

Agreed order prices require `products.view_cost`. Actual receipt/unit valuation requires **both** `products.view_cost` and `inventory.view_valuation`. Incoming receipt and bill creation/posting require these rights; supplier financial totals additionally require their explicit bill/payment/report permissions. Safe backend DTOs omit unauthorized cost fields. Audit metadata stores document IDs, branch and reasons without automatic financial values. Platform access does not bypass membership or branch policies.

Purchasing writes serialize on the company row before relevant downstream locks, revalidate current membership/permissions, and commit documents/counters/ledger/audit atomically. This coarse lock favors correctness; it limits parallel write throughput within one company. No external I/O occurs inside posting transactions.

Currency freezes once an order/payment exists, and product type/unit/precision are protected after confirmed purchasing or inventory history. Referenced locations are retained. Active supplier/branch/location/product checks apply to receipt posting. Historical visibility and financial settlement survive supplier deactivation; stock reversals require active stock destinations/products/supplier.

## Verification and repeatable commands

Final observed results and evidence are in PHASE3_PROGRESS.md and `storage/app/phase3-verification/`. The normal suite is isolated SQLite; it is not locking evidence. Native PostgreSQL and independent-process contention used the private loopback-only server on port **55439**, separate from application port 5432.

```bash
php artisan test --compact
npx tsc --noEmit
npx eslint .
npm run build
```

For native tests, explicitly provision separate disposable databases `phase3_disposable` and `phase3_concurrency` on 127.0.0.1:55439. Never point functional RefreshDatabase tests at application data. Replace `test_operator` below with the disposable database owner; do not copy production credentials into test logs.

```bash
env DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55439 DB_DATABASE=phase3_disposable DB_USERNAME=test_operator DB_PASSWORD='' DB_URL='' php artisan test --compact tests/Feature/PurchasingTest.php

env PHASE3_POSTGRES_TEST=1 DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55439 DB_DATABASE=phase3_concurrency DB_USERNAME=test_operator DB_PASSWORD='' DB_URL='' vendor/bin/pest tests/Integration/PurchasingConcurrencyTest.php --compact
```

The contention suite verifies the expected database/server port before migrations, launches independent PHP processes and observes both backend PIDs waiting on a held company row lock. It covers over-receiving, competing partial bills, competing payments on one bill, one payment across bills and duplicate submissions. The default test suite does not automatically run these integration cases. No test dependency was added.

## Limitations and next milestone

This delivers purchasing and supplier payables, not full accounting or a sale-ready entire product. Supplier returns after later stock movements, opening payable migration, tax/FX/landed costs, bank integrations, POS and repair management are not included. Receipt/payment drafts may be abandoned and recreated; draft edit/cancel/delete is not exposed for them. Orders and bill drafts are editable; posted records retain history.

Supplier statement history previews are bounded and link to paginated lists. Exact statement/unpaid calculations currently read the authorized scoped records in memory; production-scale report aggregation/export optimization and load testing remain future work. Figma was not retried; the current theme was preserved. External invitation email setup remains a Phase 1 operational prerequisite.

Next milestone: POS and sales, including stock-safe checkout, customer invoices, manual split/partial payments and original-sale-linked returns. No POS/repair work was started here.
