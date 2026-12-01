# Phase 2 — catalog and auditable inventory

Phase 2 implements company catalog and inventory corrections. Authentication, company memberships, branch access, role delegation and the separate platform console remain in place. Application activation is **pending**; this implementation session did not migrate, seed or create transactions in the configured application PostgreSQL database, change `.env`, or grant/revoke platform access.

## Activate this checkout

Dependencies are already installed; no package installation is required. The six earlier migrations, including platform administration, are applied. The only pending application migration is:

`2026_11_05_102213_create_catalog_and_inventory_tables`

From the project directory, run these operator commands after reviewing the change:

```bash
php artisan migrate:status --no-interaction
php artisan migrate
php artisan db:seed --class=PermissionSeeder
composer run dev
```

The additive migration creates catalog/inventory tables and adds a compound location identity constraint. It does not seed stock, accounts, passwords or platform privileges. Do not reset the database. Follow your normal backup procedure before applying schema changes to a real installation.

`Database\Seeders\PermissionSeeder` is the existing seeder. It creates missing permission names, iterates all companies, synchronizes the seven protected built-in roles through `PermissionCatalog::seedCompany`, and clears Spatie's permission cache. It creates no demo records. It leaves custom roles and memberships intact. New companies receive these roles during onboarding automatically. Existing companies need the refresh before the new navigation and operations become available. Legacy permission names remain for compatibility; custom roles need the explicit new permissions rather than assuming `products.manage` or `adjustments.manage` unlocks Phase 2.

Use separate terminals instead of `composer run dev` if preferred:

```bash
php artisan serve
npm run dev
```

Sign in at `http://localhost:8000/login`, select your company and an allowed branch in the header. Company Owners have all company branches; other staff need explicit branch access. Select the document's branch, or all allowed branches, before posting/reversing. Platform access alone does not authorize these screens. Use your installation's actual server origin when it differs.

For production assets, `npm run build`. A running Vite server is used while `public/hot` exists. This milestone does not deploy the application or configure production services.

## Screens

| Navigation | Route | Purpose |
| --- | --- | --- |
| Categories / Brands / Units | `/catalog/categories`, `/catalog/brands`, `/catalog/units` | Search, sort, paginate, add/edit and deactivate catalog setup |
| Products | `/products` | Search/filter, create/edit and inspect catalog records |
| Product detail | `/products/{id}` | Product fields, permitted balances and ledger tabs |
| Stock overview | `/inventory` | Physical on-hand, low-stock status and authorized valuation by location |
| Stock documents | `/inventory/documents` | Filter drafts, posted documents and linked reversals |
| Opening stock | `/inventory/documents/create?kind=opening` | Enter stock only before the product/location's first posted movement |
| Increase / Decrease stock | `/inventory/documents/create?kind=positive` or `kind=negative` | Reasoned inventory corrections |
| Stock ledger | `/inventory/ledger` | Immutable signed quantity/value movements and compensating entries |
| Serial identities | `/inventory/serials` | Identity states and authorized movement history |
| Low-stock report | `/inventory/low-stock` | Active stock at/below a positive threshold, including unreceived zero balances |

Search, sorting, filters and pagination use backend queries. Wide operational tables scroll within their containers. Costs are removed from backend payloads when unauthorized; hidden columns are not the protection.

## Recommended manual test sequence

Use a disposable or designated training company when trying transactions.

1. Create a category, brand and unit. Use precision 0 for pieces/serials, or up to 6 for fractional ordinary stock. Edit a setup record and confirm status filtering; retain referenced records by deactivation.
2. Create an ordinary stock product, a serial-tracked product with a whole-unit base unit, and a non-stock service. Supply company-unique SKUs and optional barcodes, selling prices and positive low-stock thresholds where relevant. Cost suggestions are optional suggestions only.
3. Open a multi-line opening document for an active location. Enter quantities and actual costs explicitly. For serial products enter one `SERIAL | COST` per line; the explicit count must equal the whole quantity. Save the draft, review it, then confirm posting. Services are excluded from stock forms.
4. Check the product's location balances and ledger, serial history and Stock overview. Drafts make no movements. Posted totals are calculated on the server. A second opening for that product/location must fail, even after reversing the first.
5. Post a positive correction with actual costs and a reason. Post a negative correction with a reason; choose explicit serials for serialized stock. Ordinary issues use current weighted-average valuation; serialized issues use selected receipt costs. Oversized issues must fail without any partial lines posting.
6. Try reversing an older document while later dependent movements remain. The form must reject it. Reverse later documents first, with reasons, then reverse the eligible earlier document. Original rows remain visible and linked to compensating history.
7. Confirm low-stock results after reducing a balance below its threshold. A threshold of 0 disables alerts. Test validation errors and preserved inputs, mobile navigation, table scrolling, and product type/unit controls disabled after history.
8. With a Cashier/custom restricted company member, verify product lookup/selling prices but no private costs. With branch-restricted staff, verify unauthorized locations/documents are inaccessible. Do not grant platform access to perform company tasks.

## Permissions

| Role | Phase 2 additions |
| --- | --- |
| Owner | Full catalog/inventory access |
| Manager | Catalog, products/costs, stock/valuation, opening, adjustments, reversal and ledger |
| Inventory Staff | Catalog, products/costs, stock/valuation, opening, adjustments and ledger; no reversal by default |
| Accountant | Product/cost and inventory/valuation/ledger read access |
| Cashier / Service Manager | Product lookup and selling price; no costs or inventory operations |
| Technician | No new catalog/inventory access |

Custom roles can explicitly grant `catalog.categories.manage`, `catalog.brands.manage`, `catalog.units.manage`, `products.view`, `products.create`, `products.update`, `products.view_cost`, `inventory.view`, `inventory.view_valuation`, `inventory.opening.create`, `inventory.adjust`, `inventory.reverse` and `inventory.ledger.view`, subject to existing delegation limits. Grant required view permissions alongside action permissions.

Actual inventory costs/valuation require **both** `products.view_cost` and `inventory.view_valuation`. Incoming opening/increase operations require those plus their operation permission. Negative adjustments can be delegated without revealing costs. Reversal can be delegated independently of valuation visibility. Product receipt-cost suggestions require `products.view_cost` only. Company audit entries omit costs; inventory events are filtered to authorized branches.

## Rules and limits

- One company currency, two-decimal currency display, no FX/tax/profit engine. Monetary values and quantities are decimal strings; the authoritative calculations use Brick Math. See PHASE2_DESIGN.md for precision and rounding.
- Ordinary stock uses perpetual moving weighted average per product/location. Serials retain actual receipt costs. Zero stock clears residual valuation exactly.
- Quantities support up to six decimal places, constrained by the base unit. Serials are whole units. Form inputs accept up to 12 integer digits for quantities, receipt costs, selling prices and thresholds; costs allow 8 fractional digits, selling prices 2.
- Documents allow up to 50 distinct product lines and 200 explicit serials per line. Posting order determines costing/dependencies; effective dates may be historical but cannot be future dates in the company timezone.
- Drafts are retained for review. Incorrect drafts can be abandoned and recreated; draft edit/delete/cancel is not exposed. Posted documents/ledger cannot be edited/deleted through the application.
- Reversal is whole-document and latest-dependency-only, requires a reason and cannot be repeated or itself reversed. React forms generate request UUIDs; repeat submissions are idempotent.
- Serial identity is normalized uppercase/trimmed within company/product; punctuation stays significant. The same manufacturer number on a different product is legitimate. Adjusted-out identities are not silently recreated. Reverse an issue to restore it. A fully reversed receipt may be re-entered at the same location only through the explicit positive-correction option, requiring reversal authority and new explicit receipt costs.
- Inactive branches, locations and products retain authorized history but block new posting/reversal until activated. Product type/base unit, unit precision and company currency are protected after posted history, including reversed history.
- Reconciliation tests sum signed ledger quantities and values for each cached balance. No public endpoint allows direct balance updates. Extensions must post through InventoryService, never bulk-update ledger/balance rows.

## Executed verification

See PHASE2_PROGRESS.md and `storage/app/phase2-verification/verification-results.json` for final command results and source fingerprints. The normal suite uses isolated SQLite; separate native PostgreSQL cases and real independent-process contention were also executed. Browser verification used a disposable PostgreSQL database and Firefox at desktop 1440px/mobile 390px. Screenshots contain only verification fixture data.

For normal regression checks (default isolated SQLite):

```bash
php artisan test --compact
npx tsc --noEmit
npx eslint .
npm run build
```

The PostgreSQL contention suite is deliberately excluded from default test discovery. It requires an explicitly provisioned disposable PostgreSQL server on **127.0.0.1:55439** and databases `phase2_disposable` / `phase2_concurrency`. Never point functional RefreshDatabase tests at application data. The concurrency suite verifies its server port/database before running additive migrations; it appends unique fixtures and does not reset existing records. Each worker independently verifies the same disposable configuration.

With that isolated server and test-only database owner already provisioned, use:

```bash
# Replace test_operator with the disposable server's database owner.
env DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55439 DB_DATABASE=phase2_disposable DB_USERNAME=test_operator DB_PASSWORD='' DB_URL='' php artisan test --compact tests/Feature/CatalogTest.php tests/Feature/InventoryTest.php

env PHASE2_POSTGRES_TEST=1 DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=55439 DB_DATABASE=phase2_concurrency DB_USERNAME=test_operator DB_PASSWORD='' DB_URL='' vendor/bin/pest tests/Integration/InventoryConcurrencyTest.php --compact
```

The recorded local tests used a private PostgreSQL 18 cluster, Unix owner `sekhar`, loopback-only trust authentication, and separate database names. That temporary verification server is not application infrastructure. Do not use its authentication settings for hosted/production databases. No application `.env` changes are needed for the test commands.

## Remaining product scope

This delivers catalog and inventory corrections, not a sale-ready complete product. Purchases/receiving/payables, POS/sales/returns, transfers/reservations, service jobs, subscriptions, imports and attachments remain unavailable. Figma matching remains unverified; the existing orange/navy theme was retained. The contention checks cover the specified races, not production load/capacity testing. External invitation email remains a Phase 1 setup prerequisite.

Next milestone: **supplier profiles, purchase drafts and partial goods receiving** using this stock ledger/costing service, serial capture and separate supplier payment/bill allocation workflows. Receiving inventory and paying suppliers must remain distinct. POS and repair management follow later.
