# Phase 4 setup — POS and sales

Completed verification is recorded in `PHASE4_PROGRESS.md`; transaction and rounding rules are in `PHASE4_DESIGN.md`. This milestone adds customers, POS, invoices, manual collections/allocations, linked returns/refunds and branch cash registers. Application activation is a separate operator action.

## Activate this checkout

Read-only migration inspection on 2026-12-01 found the eight preceding migrations already applied. **Only this migration is pending:**

`2026_11_23_180344_create_pos_sales_and_register_tables`

It adds sales/customer/register history and extends existing stock documents/serial states. It does not seed transactions, create accounts or grant platform privileges. Preserve a normal database backup before activating an installation update. Inspect status again if this checkout changes.

Run from the project directory against your intended installation:

```bash
php artisan migrate:status --no-interaction
php artisan migrate --path=database/migrations/2026_11_23_180344_create_pos_sales_and_register_tables.php --no-interaction
php artisan db:seed --class=PermissionSeeder --no-interaction
php artisan permission:cache-reset --no-interaction
npm run build
composer run dev
```

These activation/permission-refresh commands were **not executed against the application database** during implementation. No package installation, authentication replacement, `.env` change or platform-admin grant is required. Existing invitation mail setup remains separate; POS sends no external payments or messages.

`Database\Seeders\PermissionSeeder` was inspected: it creates missing catalog permissions, refreshes the seven built-in company roles for each company and clears Spatie's permission cache. It retains custom named roles and existing membership assignments. Built-in role permissions are restored to the documented defaults; use controlled custom roles for different policies. No user or vendor account is created.

## Screens

Sign in at `http://localhost:8000/login`, select the company and an authorized branch in the header. The local application URL resolver returned `http://localhost:8000`; replace the origin for another installation.

| Route | Purpose |
| --- | --- |
| `/pos` | SKU/barcode/name lookup, quick customer, cart, serial selection, quote, split checkout |
| `/pos?cart_id={id}` | Resume an authorized editable held cart |
| `/sales/carts` | Held carts; no inventory reservations |
| `/sales/customers` | Searchable profiles; customer detail includes permitted branch-scoped statement/history |
| `/sales/invoices` | Posted invoice history; detail has original lines, allocations and linked return form |
| `/sales/invoices/{id}/print` | Original A4 invoice snapshot |
| `/sales/invoices/{id}/print?format=thermal` | Original 80mm thermal receipt snapshot |
| `/sales/collections` | Independent collections, advances, invoice allocations and reasoned reversals |
| `/sales/returns` | Immutable original-sale-linked credit history |
| `/sales/refunds` | Separate, bounded manual refund records |
| `/sales/registers` | Branch register profiles and session history |
| `/sales/sessions` | Opening float, assigned cashier, cash entries, count and closure |
| `/sales/receivables` | Gross unpaid invoices |
| `/sales/reports` | Separate sales totals, return credits, collections, refunds, unpaid invoices and unallocated credits |

List screens are scoped/paginated. Header branch selection restricts records and aggregate totals; company-wide customer profiles do not grant access to unauthorized branch finances. Existing stock/serial history remains under `/inventory/...`. Platform administration does not override tenant permissions.

## Roles and prerequisites

- Owner has full company scope. Manager has operational sales/discount/credit/return/refund/register approvals, preserving existing restrictions on company roles and supplier finance.
- Cashier has checkout, customer lookup/create and existing customer-profile authority, invoice/collection access and own register sessions. No automatic price override, discount, credit-sale, return/refund, inventory-cost or broad financial-report permission is granted.
- Accountant has invoice/collection/receivable/report access and allocation/collection corrections. Cash operations additionally require explicit register-use/session authority. Other roles receive no additional POS authority automatically.
- Create active locations and products; receive or open ordinary/serial stock before selling. Serial products need explicit available serials and whole quantities. Services never move stock.
- Create an active register before a cash session. Managers may assign an authorized company/branch cashier. Cashiers open/use/close their own sessions. Cash receipts/refunds require a valid open session; closed snapshots cannot accept entries.
- For a custom role, grant the related read permissions alongside its action permissions. Checkout needs `pos.use`, `sales.post`, and collection authority when payments are recorded. Later allocation needs both collection/invoice visibility and `collections.allocate`.

## Practical manual test sequence

1. Select a company/branch. Create a customer and a register, open a session with an opening float. Confirm another cashier cannot use that session.
2. Search a stocked product by barcode; add a serial-tracked item and explicitly select its serial; add a service. Check quantities/on-hand. Hold the cart and resume it; inventory stays unchanged until posting.
3. Review server totals. With appropriate authority, try line/order discounts or a price override. Split cash and UPI/card, enter cash tendered separately from applied cash. Choose a named customer if part remains unpaid. Post once, retry safely, inspect the invoice and stock ledger.
4. Print A4 and thermal snapshots. Later customer/product edits and payments must not rewrite the original document. Choose the correct printer/paper in browser print settings; test actual hardware locally.
5. Record a later customer collection, allocate some to the invoice and leave the rest as an advance. Try an excessive allocation; inputs should remain available for correction. Review gross unpaid invoices and unallocated credits separately.
6. Return a fractional ordinary quantity or an originally sold serial. Choose sellable restock or a reasoned no-restock outcome. Check original-cost stock valuation and linked credit. Unpaid balances are credited before refundable funds arise.
7. Record the refund separately. Try exceeding refundable credit; it must fail. Cash refunds need an open authorized register. Verify refund records and customer statement independently of the return credit.
8. Add reasoned cash-in/out, count the till and close with a variance reason. Check expected cash and immutable closing snapshot; later cash posting to it must fail. Reopen a new session for subsequent cash activity.
9. Repeat as Cashier: costs/valuation, price override/discount/credit/refund/report actions should remain unavailable unless expressly granted. Verify another company/unauthorized branch and another owner's held cart are inaccessible.

## Verification and safe reruns

Normal feature tests use isolated SQLite and do not prove PostgreSQL locking:

```bash
php artisan test --compact
npx tsc --noEmit
npx eslint .
npm run build
```

Native verification used a private PostgreSQL server on `127.0.0.1:55439`, distinct from the configured application server. Provision **disposable** databases before these commands; never point RefreshDatabase tests at business data. Replace `test_operator` with the disposable database owner.

```bash
env DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55439 DB_DATABASE=phase4_disposable DB_USERNAME=test_operator DB_PASSWORD='' DB_URL='' php artisan test --compact tests/Feature/SalesTest.php

env PHASE4_POSTGRES_TEST=1 DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55439 DB_DATABASE=phase4_concurrency DB_USERNAME=test_operator DB_PASSWORD='' DB_URL='' CACHE_STORE=array MAIL_MAILER=array QUEUE_CONNECTION=sync vendor/bin/pest tests/Integration/SalesConcurrencyTest.php --compact
```

The contention suite checks database/port before migration, launches independent PHP workers, observes two distinct backend PIDs waiting on locks and verifies final invariants. Guarded browser fixture tests are opt-in and excluded from the normal suite; they create only disposable data. `SalesBrowserReconciliationTest` performs read-only checks against the explicit `phase4_browser` fixture after workflows are exercised. Evidence, screenshots and PDFs are under `storage/app/phase4-verification/`.

## Limits

One currency, tax-exclusive pricing and fixed currency discounts only. No tax/GST compliance, gateway/provider verification, offline sync, loyalty/promotions, exchange shortcut or full accounting/profit claims. Checkout corrections use linked returns; posted return/refund voiding or correction is not provided. No-restock items are not placed into a damaged/quarantine inventory bucket; their reason/disposition is retained. Historical customer opening balances are not supported. Former staff accounts with register/cart ownership history are retained; profile deletion returns validation instead of deleting historical ownership.

Company-level write serialization favors integrity over parallel throughput. Production load/throughput testing remains future work. PDF rendering is verified separately from physical printer operation; thermal media defaults to 80 × 200mm paginated output and requires printer/driver setup. Font/browser/PDF accessibility and hardware behavior vary. Existing Phase 3 statement aggregation limitations remain documented there.

**Next development milestone: Phase 5 — Service Management**, with device intake, assigned technicians, estimates/approvals, parts reservation/consumption, deposits and delivery/warranty workflows. None of that milestone is activated or implemented by Phase 4.
