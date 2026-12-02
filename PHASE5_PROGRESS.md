# Phase 5 checkpoint

Updated **2026-12-02**. **Implementation complete; application activation pending.** No configured application migrations/seeders, `.env`, accounts/platform grants or business records were changed. Service work ran only against isolated test/browser databases. No deployment, external messages or payments.

## Implemented and verified

- Customer-owned devices; named-customer intake, immutable device/customer/company snapshots, accessories/condition, staff-recorded acknowledgement, private validated images and printable job cards. No device passwords/PIN fields.
- Eligible technician assignment, assigned-only access, technical/financial redaction, optimistic versions, request-key idempotency and append-only reasoned history. Validated diagnosis/status, QC, paid delivery or explicitly authorized credit delivery, warranty and linked rework.
- Immutable estimate versions and explicit staff-recorded customer approval/rejection. New/increased scope requires fresh approval. No electronic signature or external notification claim.
- Company-locked ordinary/serial reservations, on-hand/reserved/available reads, explicit service issue/return stock documents. POS, negative adjustments, serial selection and receipt reversals respect reservations. Unused/uninstalled parts return at original issue cost; installed parts cannot silently return as new stock.
- Existing manual collections/registers reused for deposits and refunds. Earmarks prevent double spending; release is separate from refund. Unique final job invoice allocates deposits once and never issues consumed stock a second time. Generic service-invoice POS corrections are blocked clearly.
- Operational service list/detail/forms/history/reports/navigation, desktop/mobile layouts, permission seeding and original invoice printing. Existing authentication, company/branch/platform separation and earlier inventory/purchasing/sales remain intact.

## Demonstrated corrections

- Private-photo response explicitly sets private/no-store caching; download permission and MIME/type tests pass.
- Service options now use authorized user/branch register queries rather than passing a User into a Request-based reader.
- Existing-advance selector submits an empty hidden reference; request validation now allows null only when reusing an existing collection. New collections still require a reference. Browser and regression test confirm no second collection/cash entry.
- Cancelled estimates are excluded from current approved-charge totals. Linked child jobs use the same assigned/branch scope, preventing unauthorized child discovery.
- Nonfinancial undelivered jobs now serialize `delivery: null`, avoiding a false empty “Delivered to…” sentence. Targeted tests and a fresh restricted-technician browser view confirm the correction.

## Executed checks / provenance

Evidence directory: `storage/app/phase5-verification/`.

| Check | Actual result / evidence |
| --- | --- |
| Existing-flow baseline | 83 passed / 1,414 assertions, 33.99s (`baseline.txt`) |
| Initial full regression | 263 passed / 2,784 assertions, 106.37s (`full-regression-initial.txt`) |
| Final full regression | **265 passed / 2,838 assertions**, 103.09s (`full-regression-final.txt`) |
| Final affected service suite, SQLite | **22 passed / 445 assertions**, 12.92s (`service-final-boundaries.txt`) |
| Broad native PostgreSQL service/sales/inventory/purchasing | **103 passed / 1,803 assertions**, 77.25s (`postgres-integration-expanded.txt`) |
| Final affected service suite, native PostgreSQL | **22 passed / 445 assertions**, 16.96s (`postgres-service-final.txt`), `phase5_disposable:55439` |
| Independent-process native contention | **10 passed / 117 assertions**, 33.19s (`postgres-contention-initial.txt`); ten observed blocked-PID/query records in `postgres-contention-observed.jsonl` |
| Persisted browser reconciliation | **1 passed / 67 assertions** (`browser-reconciliation-result.txt`, `browser-reconciliation.json`), guarded read-only transaction on `phase5_browser:55439` |
| `npx tsc --noEmit` | Passed (`typescript-final.txt`) |
| `npx eslint .` | Passed (`eslint-final.txt`) |
| Targeted frontend Prettier | Passed (`prettier-final.txt`); corrected detail-page formatting |
| `vendor/bin/pint --dirty --format agent` | Succeeded; fixed 27 files (`pint-dirty.txt`); subsequent explicit affected-file Pint passed (`pint-final.txt`) |
| `npm run build` | Passed, 3.03s (`build-final.txt`) after final frontend formatting |
| `git diff --check` | Passed (`diff-check-final.txt`); `.env` has no working-tree change |
| Read-only application migration status | Prior nine Ran; only service migration Pending (`application-migration-status-final.txt`) |

The full run preceded the final small delivery-null DTO correction and its additional assertion. The complete affected 22-case service suite was then rerun on both engines against final PHP code. The broad native run remains valid for unchanged earlier workflows. No posting, costing, earmark, invoice or lock algorithm changed after the ten contention cases; validation/read-only/UI fixes and PHP formatting do not invalidate that evidence. No unnecessary repeat of the expensive contention suite was performed. Final source SHA-256 hashes are saved in `source-manifest-final.json`.

Native contention scenarios: POS versus reservation; last ordinary stock and serial competing reservations; consume versus release/cancel; negative stock reduction and receipt reversal versus reservations; deposit earmark versus refund and another job; duplicate final invoicing. Actual independent workers waited on the same company lock, with distinct PostgreSQL backend PIDs recorded. SQLite is not used as lock-correctness evidence.

## Browser and print verification

Firefox 157.0.1, disposable PostgreSQL `phase5_browser:55439`, isolated private photo root `storage/framework/testing/phase5-browser-private`, guarded temporary HTTP server on 8016. Existing application server and hot-file state preserved.

- Desktop 1440px: intake/customer-owned device/accessories/condition, actual private upload, eligible assignment/diagnosis, estimates and increased-scope revision requiring fresh recorded approval, ordinary/serial reserve and missing-serial/scope validation, POS availability and rejected attempts to sell reserved ordinary stock/serial, consumption, explicit release, exact original-cost ordinary/serial unused returns.
- 40.00 cash deposit with 50.00 tendered/10.00 change, 90.00 final invoice, deposit allocation once, separate 50.00 UPI collection/allocation, QC, paid delivery, warranty and linked rework. Generic POS return rejected with explicit service-aware correction message.
- Independent 20.00 cash advance reused through selector without recollection; pre-invoice cancellation releases earmark; separate manual cash refund. Delivered original remains intact; reworks grant no automatic free parts/work.
- Restricted technician: assigned-only job reads and actions; no estimate prices/costs/deposits/invoice payload; unassigned job and platform console denied. Fresh Received job correctly has no delivery sentence.
- Mobile 390px: intake, job list/detail/reports, technician/forbidden views, navigation opens/closes, no page expansion; wide tables have internal `overflow-x: auto`. Invalid reservation preserved quantity `2` and surfaced inline feedback.
- Saved screenshots: `desktop-*.png`, `mobile-*.png`. Representative: `desktop-delivered-warranty.png`, `desktop-revised-estimate-awaiting-approval.png`, `desktop-serial-original-cost-return.png`, `desktop-service-invoice-return-restriction.png`, `mobile-service-jobs-1.png`, `mobile-technician-pending-no-false-delivery.png`.
- Three PDFs inspected via extracted text, page metadata and rendered images: `job-card.pdf` (one A4 page), `service-invoice-a4.pdf` (one A4 page), `service-invoice-thermal.pdf` (one 80×200mm page). Seller/customer/device/items, total 90.00, deposit 40.00 and original outstanding-at-issue 50.00 visible without clipping. Later collections do not rewrite original print snapshot. PDF render images are `pdf-*.png`. **Physical-printer and long multi-page stress testing not performed.**
- Browser evidence: `mobile-browser-results.json`, `technician-browser-security.json`, `browser-reserved-stock-rejection.json`, `browser-reserved-serial-rejection.json`, `browser-service-correction-rejection.json`, `browser-delivery-null-fix.json`; final BiDi console log has no errors. Boost browser log entries were stale and not counted as verification.

## Persisted fixture reconciliation

`browser-reconciliation.json` verifies ledger quantity/value against balances, serial physical/value states, reservations/available stock, consumption/return original values, service invoice consumption links without sale stock issues, collections/earmarks/allocations/refunds and expected register cash.

- Ordinary stock: **8.000000 on hand, 0 reserved, 8.000000 available, value 24.00000000**.
- Serial module: **1 in stock, 0 reserved, value 12.12345678**, restored after unused original-serial return.
- Service invoice: **90.00 total / 90.00 allocated collections / 0.00 outstanding**, one invoice only, no duplicate sale stock issue.
- Deposit history: 40.00 allocated once; cancelled 20.00 released and separately refunded; no active earmark on terminal jobs.
- Register: **100.00 opening + 40.00 original cash deposit + 20.00 advance − 20.00 refund = 140.00 expected**. UPI collection excluded; change never became credit or revenue.
- Delivered/cancelled jobs have no active reservations or earmarks; cancelled jobs have no unsettled consumption or final invoice. One fresh assigned Received rework remains as a technical empty-state fixture, without stock or money.

## Application activation and exact next action

Read-only configured PostgreSQL check: **1 existing user, 1 existing platform administrator, service migration not applied**. No automatic grant or application service seeding occurred. Git is now present in the checkout; earlier historical reports that Git was absent no longer describe the current workspace. No `.ai/rules` directory is present.

Only pending application migration:
`database/migrations/2026_12_01_182345_create_service_repair_management_tables.php`.

Operator activation (not executed against application):

```bash
php artisan migrate:status --no-interaction
php artisan migrate --path=database/migrations/2026_12_01_182345_create_service_repair_management_tables.php --no-interaction
php artisan db:seed --class=PermissionSeeder --no-interaction
php artisan permission:cache-reset --no-interaction
npm run build
composer run dev
```

Seeder source verified: seeds missing permission names and synchronizes seven built-in roles per company; custom roles, memberships and branch grants remain. It grants no platform access. Service screens: `/service/jobs`, `/service/jobs/create`, `/service/jobs/{id}`, `/service/jobs/{id}/card`, `/service/reports`. Login `http://localhost:8000/login`, jobs `http://localhost:8000/service/jobs` resolved through Boost. Full prerequisites/manual steps are in `PHASE5_SETUP.md`.

## Limits and bounded next milestone

No generic correction of posted service invoices or installed parts; these fail clearly. Cancellation is pre-invoice with consumed parts settled. Terminal jobs cannot consume or silently edit finances. Customer-visible notes are labelled for future use; no external customer portal/signing/notifications implemented. Warranty labels imply no free parts/charges. Tax/FX, gateways and full accounting remain outside scope. Company-wide locking is intentionally conservative; sustained load unbenchmarked.

Next bounded release work, **not started**: pilot permission/load/physical-printer acceptance and service-aware correction design; PostgreSQL/private-file backup plus restore drill; supported self-hosted installation/update packaging; later hosted platform subscriptions/limits separate from shop invoices. No claim that the whole product is sale-ready.

Verification cleanup complete: temporary HTTP server 8016, Firefox remote-debug session 9228 and private disposable PostgreSQL cluster 55439 stopped. Existing application server 8000 (PID 10065) remained running. Disposable fixture databases and isolated private files remain on disk for inspection/restart; no application data cleanup was performed. Final read-only reconciliation remained **1 passed / 67 assertions** after the fresh technician-view check. No implementation tasks remain; operator activation and the documented bounded release backlog are next.
