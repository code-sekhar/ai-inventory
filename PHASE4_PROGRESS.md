# Phase 4 checkpoint

Updated **2026-12-01**. **Implementation and verification complete; application activation is pending.** This delivers POS/sales, not a declaration that the whole product is sale-ready. Repair/service management was not started.

## Completed work

- Preserved existing Laravel 12.70.2 / PHP 8.2 / React 19 / Inertia 2 / Spatie 6.25 architecture, authentication, company/branch isolation, custom-role delegation, platform separation, catalog, purchasing and inventory history. No dependency replacement or shell redesign.
- Company-scoped customer profiles, quick creation, deactivation, authorized sales history and branch-scoped statements. Walk-ins need full payment; credit/partial-payment sales need a named customer and explicit permission.
- POS barcode/SKU/name lookup, scoped on-hand, quantity/serial selection, service lines, price/discount permissions, exact server quotes, owned/versioned held carts without reservations and atomic idempotent checkout.
- Immutable invoice references/snapshots and explicit InventoryService sale/sale-return workflows. Ordinary stock uses existing weighted-average issues; serials use tracked actual costs; services never move stock. Cashiers post without cost/valuation access.
- Separate manual cash/UPI/card split collections, tendered/applied/change, advances, allocations and reasoned allocation/collection reversals. No provider verification or external transfer.
- Original-sale-linked fractional/serial returns, cumulative discount-credit rounding, original-issue-cost restock and explicit no-restock disposition. Credits settle unpaid balances first; separately recorded refunds consume real bounded paid credit.
- Branch registers, authorized cashier assignment, one open session, reasoned cash-in/out, expected cash, closing count/variance and immutable closed snapshots. Checkout/close/refund share the company lock.
- Paginated/scoped invoices, collections, credits/refunds, receivables, statements and register history. Exact SQL aggregates keep sales, collections, returns, unpaid invoices, unallocated credits and cash distinct.
- Existing-theme desktop/mobile React screens, permission-aware navigation/actions, validation/input retention, confirmations, empty/loading/forbidden states and internal table scrolling. Original A4/thermal print snapshots remain stable after later activity.

## Existing-flow verification and demonstrated corrections

- Independent initial baseline: **213 passed / 1,994 assertions**. Existing source matched saved Phase 3 fingerprints before extension.
- `existing-browser-http.json` records browser-authenticated purchasing requests: editable draft → confirmation/immutability; distinct-cost partial receipts; duplicate serial rejection; quantity-based half bills **0.17 + 0.16**; independent supplier advance/allocation; blocked premature bill void/receipt reversal; allocation reversal → bill void → later-first receipt reversals. Closed order remains closed with receiving counters restored to **0.000000**. Resulting purchasing/statement screens were captured separately. Not every step was driven by a visible form.
- Fixed a new compound stock-location migration FK mismatch detected in disposable tests; no application migration was applied.
- Fixed held-cart submission using stale client ID/version after an Inertia hold redirect. Current server cart identity/version is now used, including immediate checkout without reloading. Display names/types are reloaded through scoped safe product data.
- Fixed the final cashier selector's missing User import; final read-path tests pass. Search is case-insensitive and product availability uses a scoped subquery.
- New Phase 4 ownership FKs exposed an account-deletion error for former staff with register/cart history. Two tests first demonstrated the FK failure. Added explicit validation before logout/deletion; historical accounts remain retained and authenticated. Existing profile-deletion behavior without history still passes.
- Fixed invalid thermal media declaration, kept print rows/items/summaries together and disabled print ligatures after Firefox PDF text extraction lost `fi` characters. Final PDFs preserve full seller/customer text and totals.

## Actual verification evidence

All files below are in `storage/app/phase4-verification/`.

| Check | Actual result / evidence |
| --- | --- |
| Full SQLite regression | **241 passed / 2,377 assertions**, 65.61s — `full-regression-final.txt` |
| Final affected sales/profile regression after the account-retention fix | **35 passed / 422 assertions**, 11.77s — `affected-regression-final.txt` |
| Broad native PostgreSQL inventory/purchasing/sales integration | **79 passed / 1,365 assertions**, 44.76s — `postgres-integration.txt` |
| Final affected native PostgreSQL sales/profile checks | **35 passed / 422 assertions**, 15.24s — `postgres-affected-final.txt` |
| Native independent-process contention | **8 passed / 96 assertions**, 20.37s — `postgres-contention.txt` |
| Read-only persisted browser-fixture reconciliation | **1 passed / 397 assertions**, 0.21s — `browser-reconciliation-final.txt`, `browser-reconciliation.json` |
| TypeScript | `npx tsc --noEmit` passed — `typescript-final.txt` |
| ESLint | `npx eslint .` passed — `eslint-final.txt` |
| Frontend formatting | Targeted Prettier check passed — `prettier-check-final.txt` |
| PHP formatting | Explicit affected-file Pint completed — `pint-final.txt`, `pint-retention.txt`. `--dirty` is unavailable because this checkout has no Git directory. |
| Production build | `npm run build` passed, 4.24s — `build-final.txt` |
| Application migration inspection | Previous eight Ran; Phase 4 migration Pending — `application-migration-status-final.txt` |

The full 241-case run preceded the final two account-retention cases/guard. The subsequent 35-case sales/profile runs verify that final change on both engines; the complete expensive suite was not repeated unnecessarily. Broad native integration used `phase4_disposable`; concurrency used `phase4_concurrency`, both on private PostgreSQL port **55439**, separate from application data.

Each concurrency race asserts two **distinct independent worker backend PIDs** visibly waiting with `wait_event_type=Lock` before release: last ordinary stock, same serial, duplicate checkout key, competing original-sale returns, advance allocation, refunds, session opening and close/cash checkout. Transaction logic remained unchanged after those passing cases; later changes were formatting, response/UI and separate account-retention validation. The original evidence was retained instead of rerunning unaffected contention tests.

`verification-final.json` records source hashes, test evidence and screenshot inventory for resumption/review.

## Browser, PDF and reconciliation

Firefox with production-built assets and **disposable `phase4_browser:55439` only**, desktop **1440px**, mobile **390px**. Prior tablet evidence was not repeated or claimed as a new Phase 4 check.

- Exercised login/logout and company/branch selection, catalog barcode edit/lookup, quick customer creation, ordinary/serial/service sales, hold/resume and immediate checkout, discounts, split/partial payments, cash change, later collections/allocations, fractional sellable/no-restock returns, excessive-refund rejection, separate cash refund, cash-in/out, count/variance and register closure.
- Validation preserved amount/allocation/reference inputs. Mobile tables scroll inside their containers; final list/navigation check has viewport/document width **390/390** and navigation closes after selection.
- Cashier browser checks: reports/refunds/platform/another owner's held cart **403**; another cashier's session **404**; no private cost keys in product JSON; price input read-only and discount controls absent. Own cash session, cash checkout/change and closing were exercised. `cashier-browser-checks.json` records response evidence.
- **43 PNG artifacts** include development captures and final checks. Representative final screenshots: `desktop-final-split-held-review.png`, `desktop-final-collection-validation.png`, `desktop-final-partial-return.png`, `desktop-final-no-restock-return.png`, `desktop-final-excess-refund-rejected.png`, `desktop-final-register-closed.png`, `mobile-final-cashier-checkout.png`, `mobile-final-cashier-invoice.png`, `mobile-final-restricted-navigation.png`. Images were inspected.
- Final **44-line** invoice PDFs: `long-invoice-a4-final.pdf` (**4 A4 pages**) and `long-receipt-thermal-final.pdf` (**7 pages, 80 × 200mm**). All 44 items, seller/customer names and **43.87** total are present. First/last rendered pages inspected for clipping, table headers and totals. `split-invoice-original-snapshot.pdf` retains original **35.00** issue balance/tenders after later collection/returns. `print-inspection.json` records results. **Physical printers were not tested.**
- Reconciliation found no mismatch: ledger/balances, serial on-hand/value, original issue/restock values, return quantities/credits, allocation reversals, collection/refund funding, invoice outstanding and register expected cash all agree. Final ordinary quantity/value **16.500000 / 495.00000000**; serial **1.000000 / 600.00000001**. Register 1 expected/counted/variance **268.75 / 268.00 / -0.75**; cashier session **110.00 / 110.00 / 0.00**. Closed purchase receiving counter remains zero.
- No application-rendering exception was observed in final production-asset flows. Earlier transient Vite formatting/HMR errors were development-only; final production checks had no console errors.

## Activation, limitations and exact next steps

**Pending migration:** `2026_11_23_180344_create_pos_sales_and_register_tables` only. Operator commands:

```bash
php artisan migrate:status --no-interaction
php artisan migrate --path=database/migrations/2026_11_23_180344_create_pos_sales_and_register_tables.php --no-interaction
php artisan db:seed --class=PermissionSeeder --no-interaction
php artisan permission:cache-reset --no-interaction
npm run build
composer run dev
```

`PermissionSeeder` was inspected and its command/options verified. It refreshes built-in roles in each company and permission cache; custom named roles and membership assignments are retained. No automatic platform grant or account creation occurs.

1. Operator activates the pending additive migration and permission refresh, then signs in at `http://localhost:8000/login` and opens `/pos` or `/sales/customers`, `/sales/registers`, `/sales/sessions`, `/sales/invoices`, `/sales/collections`, `/sales/returns`, `/sales/refunds`, `/sales/receivables`, `/sales/reports`, `/sales/carts`.
2. Follow the manual sequence in `PHASE4_SETUP.md`; test actual receipt/A4 printer settings before using physical output.
3. Review controlled custom-role requirements and production throughput. Coarse company write serialization is intentional; production load testing remains unperformed.
4. **Next milestone: Phase 5 — Service Management.** Do not infer offline sync, payment gateways, tax/GST/FX, loyalty, full accounting, profit reporting, repair jobs or SaaS subscriptions from Phase 4.

Posted return/refund voiding is not provided; corrections require a later audited workflow. No-restock retains disposition/reason without a damaged-stock bucket. Existing Phase 3 report-scaling limitations and external invitation-mail prerequisites remain documented separately. No `.env`, application account/platform grant or business record changes; no application migrations/seeding, deployment or external messages occurred. Temporary verification services are stopped after final evidence capture; the existing application server is preserved.
