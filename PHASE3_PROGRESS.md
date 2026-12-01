# Phase 3 checkpoint

Updated: **2026-11-23**. **Implementation and verification complete. Application activation remains pending.** Purchasing/supplier payables only; no POS or repair implementation.

## Implemented and verified

- Inspected project instructions/skills, Phase 1/2 docs, actual schema, permissions/context, stock services, reusable UI and tests. PHP 8.2.12; Laravel 12.70.2; React 19.0.0 / Inertia React 2.0.3, Laravel adapter 2.0.28; TypeScript 5.7.3; Tailwind 4.0.8; Spatie 6.25; existing Brick Math retained. No dependency changes or Git repository.
- Company-scoped suppliers with unique normalized codes, contact/tax/terms fields, activation, search/filter/sort/pagination and profile/history. No opening payable field or destructive supplier UI.
- Editable, version-checked purchase drafts; immutable confirmed commercial lines/snapshots; partial/full receiving progress per line/unit; reason-required closure/cancellation. Referenced locations and historical tracking/currency are protected.
- Purchase receipts extend **InventoryService**, with a distinct purchase document kind and PO/line links. Draft/review/post uses existing weighted-average/serial valuation and atomic stock ledger/cache updates. Net PO received counters update in the same transaction. No automatic bill/payment.
- Linked receipt reversals restore exact stock and remaining quantities, reject later stock dependencies and linked posted bills, and remain idempotent. Fully reversed serial identities need an explicit same-product/location correction flag plus receipt-reversal authority; ordinary adjusted-out identities require issue reversal.
- Supplier bills allocate posted, unreversed receipt quantities; normalized invoice references remain unique including voided history. Drafts are editable with optimistic tokens. Posting rechecks quantities/costs/rounding, creates payables only and freezes lines. Void requires removal of active payment allocations.
- Independent manual payment drafts/posting; advances/unallocated credit; same-company/supplier/branch/currency allocations; audited allocation reversal; whole-payment void after unallocation. No external transfer/provider verification.
- Branch-scoped supplier statements, gross unpaid bills and separate unallocated credits, receiving progress, due/overdue lists. Explicit financial and cost permissions; safe response DTOs and redacted branch-scoped audit metadata. Platform status does not bypass tenant access.
- Functional responsive React list/form/detail/confirmation workflows and navigation reuse the existing orange/navy theme, tables and components. Setup/design guides completed.

Primary files: `app/PurchasingService.php`, `app/PurchaseReceiptWorkflow.php`, `app/PurchasingRead.php`, purchasing request/controller/policy, eight models/factories; InventoryService/read/policies and foundation guards; `resources/js/pages/purchasing`, types, shared navigation/inventory screen; additive migration and purchasing feature/concurrency tests/worker.

## Partial billing — verified scope

Ordinary receipt portions identify source lines; **they do not force whole-line billing**. Any positive quantity at the unit's 0–6 decimal precision can be billed partially. Serial portions remain whole units.

Rounding accumulates eight-decimal billed valuation **per source receipt**, then uses incremental two-decimal currency differences in ascending portion order. It reconciles across multiple partial invoices and across half-cent portions. Tests include three 0.500001-unit invoices against 1.500003 received units at cost 1.11111111: amounts **0.56 / 0.55 / 0.56**, totaling **1.67** against inventory value **1.66667000**. Excess billing is rejected. Bills do not change inventory.

## Actual final checks

| Executed check | Result / evidence |
| --- | --- |
| `php artisan test --compact` | **213 passed / 1994 assertions**, 42.03s; isolated SQLite; `final-regression-tests.txt` |
| Native PostgreSQL purchasing suite | **27 passed / 487 assertions**, 13.59s; `final-postgres-tests.txt` |
| Full Phase 3 independent-process contention | **5 passed / 66 assertions**, 9.56s; preserved `postgres-concurrency.txt` |
| Relevant competing-bill contention rerun after latest draft editing | **1 passed / 13 assertions**, 4.21s; `final-postgres-billing-contention.txt`; a repeat of one of the five cases, not a sixth unique case |
| `npx tsc --noEmit` | Passed after final mobile width fix |
| `npx eslint .` | Passed; changed detail.tsx rechecked after final width-only change |
| Targeted Prettier | All affected frontend files checked/formatted |
| Explicit affected-file `vendor/bin/pint --format agent` | Completed; `--dirty` unavailable without Git |
| `npm run build` | Passed after final UI fix, **2.57s**; `final-production-build.txt` |
| `php artisan migrate:status --no-interaction` | Seven earlier migrations Ran; one Phase 3 migration Pending; `final-migration-status.txt` |

Logs and `verification-results.json` live in `storage/app/phase3-verification/`. The JSON includes final source SHA-256 fingerprints, commands, browser coverage and provenance. Earlier checkpoints/results were treated as claims until code/raw logs were inspected.

Native tests used dedicated PostgreSQL 18 databases `phase3_disposable`, `phase3_concurrency` and `phase3_browser` on **127.0.0.1:55439**, separate from application PostgreSQL on 5432. Concurrency workers use independent PHP processes/backend PIDs; tests observed both waiting on a held company row before release. Cases: competing receipts, competing partial bills, competing payments against one bill, one payment across bills, and duplicate submissions. SQLite results are not locking evidence.

Coverage includes company/branch/financial-data isolation, forged references/permissions, draft/confirmed/closed transitions, receipt/serial/costing/reconciliation, reversal dependencies, bill uniqueness/quantity/price/rounding, advances/allocations/reversals/voiding, idempotency, immutability and atomic rollback. Existing auth, access management, platform and inventory regression tests pass.

## Browser results

Firefox **157**, desktop **1440px** and mobile **390px**, using disposable PostgreSQL data only. **46 screenshots** saved under `storage/app/phase3-verification/`.

- Verified supplier creation/profile; PO draft/edit/confirmation; two partial multi-line receipts with distinct costs and serials; partial bill/post; manual advance and multiple allocations; statement and overdue report; blocked bill void/billed-receipt reversal; allocation reversals, bill void, dependency-safe stock reversals restoring PO remaining, closure and payment void.
- Final mobile checks completed order confirmation, receipt posting, billing **one of two received ordinary units**, bill draft edit/post and independent 5.00 advance. Final statement displays 3.33 unpaid bills separately from 5.00 credits.
- Validation preserves input; mobile navigation closes after selection; wide tables scroll internally. Found a long bill-selector overflow (391px vs 390px); constrained its grid/select. Rechecked final document width **378px within 390px viewport**.
- Browser guest access redirects to login; an unassociated test account gets **403**, with no invoice data. Role/branch/cost-redaction matrices were automated/native checks, not claimed as full browser role-matrix coverage. Clearing an Owner's company selection reselects their authorized membership through existing foundation behavior; that was not misreported as a forbidden check.
- Inspected desktop supplier statement and mobile payment captures. Final browser session reported no JS errors. Earlier intermittent Boost development-log forwarding network errors occurred; no rendering exception was observed.
- Browser ledger sums exactly matched balances: ordinary product **2.000000 / 6.66666666** quantity/value; serial product **0.000000 / 0.00000000**. Original receipt reversals restored PO remaining quantities before the next test order.
- Representative captures: `desktop-supplier-statement.png`, `desktop-confirmed-order.png`, `desktop-receipt-posted-6.png`, `desktop-bill-posted.png`, `desktop-payment-allocated.png`, `desktop-receipt-dependency-blocked.png`, `mobile-order-validation.png`, `mobile-order-confirmed.png`, `mobile-partial-bill-posted.png`, `mobile-payment-final.png`, `mobile-navigation-final.png`, `mobile-financial-denied.png`.

Temporary verification server/browser and private PostgreSQL cluster stopped. Existing application/Vite services and original hot-file URL were preserved. No browser fixture records entered the configured application database.

## Changes after earlier reports

The older 208/1916 and 65/1077 results preceded added reference/rollback guards, fractional/cross-portion rounding regressions and optimistic bill-draft editing. Final 213/1994 and native 27/487 cover these. Serial reuse/reversal logic was already in earlier native/concurrency runs and the current feature suite. The relevant billing contention case was rerun after draft edits; unrelated contention evidence was retained. Only mobile allocation CSS changed after final backend tests; relevant frontend checks/build/browser were rerun.

## Activation and exact next steps

**No application migration/seeder, .env edit, existing account/platform grant change, business transaction, external message or deployment was performed by this work.** Application status was inspected read-only.

Exactly one pending application migration:

`2026_11_18_094831_create_purchasing_and_payables_tables`

Operator commands:

```bash
php artisan migrate
php artisan db:seed --class=PermissionSeeder
composer run dev
```

Verified `Database\Seeders\PermissionSeeder`: creates permission names, refreshes protected built-ins for every company, clears cache; custom roles/memberships/platform flags remain intact. New companies seed their own roles during onboarding.

Sign in at `http://localhost:8000/login`, select a company/branch, then open `/purchasing/suppliers`, `/purchasing/orders`, `/purchasing/receipts`, `/purchasing/bills`, `/purchasing/payments`, `/purchasing/payables`. Supplier detail contains the scoped statement. Origin confirmed through Boost. PHASE3_SETUP.md has exact routes, permissions, limits and the manual supplier → order → partial receipts → partial bill → payment → allocation → statement sequence.

## Limitations / next milestone

- No outstanding implementation/verification blocker. **Operator activation is intentionally pending.** This is not a declaration that the entire product is sale-ready.
- Coarse company serialization favors correctness over parallel write throughput. Contention tests are not production load/capacity testing. Exact statement/unpaid aggregation currently reads authorized scoped records in memory; large-report optimization remains future work.
- Receipt/payment drafts are recreated rather than edited/deleted. Bill drafts and order drafts are editable. Reversals are whole-document/latest-dependency-only; closed orders are not silently reopened. Negative rounding currency lines require consolidation after voiding dependent bills.
- Supplier returns after downstream stock movement, historical opening payable migration, tax/FX/landed costs, bank integrations, POS and repair management are outside this milestone. No Figma retry/redesign; external invitation email setup remains a Phase 1 operational prerequisite. No Git diff/commit is available in this checkout.
- Next development milestone: **POS and sales**, including stock-safe checkout, customer invoices, manual split/partial payments and original-sale-linked returns. No work on that milestone started.
