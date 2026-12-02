# Phase 5 setup — service and repair management

Implementation and verification are separate from application activation. Rules are in `PHASE5_DESIGN.md`; executed checks and evidence are in `PHASE5_PROGRESS.md`.

## Activate this installation

Read-only inspection on **2026-12-02** found the nine previous migrations applied, including Phase 4. The only pending application migration is:

`database/migrations/2026_12_01_182345_create_service_repair_management_tables.php`

It adds service/device/history/estimate/photo/reservation/consumption/deposit records and extends stock, serial, invoice and collection references. It creates no accounts, sample transactions or platform grants. The migration deliberately refuses a destructive rollback of financial/stock history; installation rollback requires a coordinated database/files backup restore or a reviewed forward correction.

Run these commands yourself from the project directory for your intended installation:

```bash
php artisan migrate:status --no-interaction
php artisan migrate --path=database/migrations/2026_12_01_182345_create_service_repair_management_tables.php --no-interaction
php artisan db:seed --class=PermissionSeeder --no-interaction
php artisan permission:cache-reset --no-interaction
npm run build
composer run dev
```

`PermissionSeeder` seeds missing permission names, then synchronizes the seven built-in company roles for every company. It does not replace custom roles, memberships or branch grants, and does not grant platform access. Review any intentional modifications to built-in roles before refreshing; custom-role permissions remain explicit. The service migration and seeder have **not** been executed against the configured application database during implementation.

Use the existing login at `http://localhost:8000/login`, then select your company and authorized branch. Open `http://localhost:8000/service/jobs`. Origin was resolved through Laravel Boost; use your installation origin when different.

## Screens

| Route | Purpose |
| --- | --- |
| `/service/jobs` | Search, branch/status/technician filters and paginated jobs |
| `/service/jobs/create` | Named-customer intake and customer-owned device selection/creation |
| `/service/jobs/{id}` | Assignment, diagnosis/notes, versioned estimates/approval, parts, deposits, QC, invoice, delivery, warranty/rework and history |
| `/service/jobs/{id}/card` | Immutable intake snapshot / A4 browser printing |
| `/service/reports` | Scoped pending/overdue, workload, approval/collection queues and distinct financial summaries |
| `/service/photos/{id}` | Authorized private image download; no public storage URL |
| `/sales/invoices/{id}` | Existing invoice and service correction restriction |
| `/sales/invoices/{id}/print` | Original A4 invoice snapshot |
| `/sales/invoices/{id}/print?format=thermal` | Original 80 mm receipt snapshot |
| `/sales/collections`, `/sales/refunds`, `/sales/sessions` | Existing manual collections/refunds and register workflows |
| `/pos`, `/inventory/overview` | Existing POS and inventory screens now respect/show service reservations |

Private uploads use the existing `local` private disk. No public storage link is required for intake photos. Include this disk in installation backups. Accepted images: JPEG/PNG/WebP, at most 5 MB and 6000×6000 pixels; eight files per request, twelve per job. MIME/image validation and per-job access checks apply on the server. Do not collect device passwords or PINs in notes or photos.

## Roles and prerequisites

- Owner: all company permissions. Manager: service operations including explicit unpaid-credit delivery, retaining existing company-role/supplier-finance restrictions.
- Service Manager: service administration, assignment, estimates/approval, parts, invoice, delivery, cancellation/rework and reports; unpaid-credit delivery requires an additional explicit grant. No automatic inventory cost/valuation permissions or cash-register/refund rights.
- Technician: only assigned jobs and permitted technical actions (diagnosis/notes, workflow, consumption/install, QC, photos). Estimate quantities remain visible; prices, deposits, invoices and actual costs are omitted. Reservation, approval, return, delivery and financial actions require separate grants.
- Cashier: authorized job/finance visibility, deposit recording/earmarking and job-card printing, plus existing checkout/collection and own-register rights. No automatic service invoice, refund, approval or cost rights.
- Accountant: authorized service finance/invoicing/deposit/report access; cash operations still need register authority. Custom roles require relevant read and action grants and explicit branch access.
- Platform status alone grants no customer-company access. All actions revalidate membership, branch, action and record authority.
- Use an active named customer, active location/branch and catalog products. Devices belong to customers, not shop stock. Actual shop parts need received/open stock. Cash deposits and refunds require an authorized open register session.

## Practical manual test

1. Create/select a named customer. Intake a device with complaint, physical condition, accessories, expected delivery and staff-recorded acknowledgement. Upload a private image from job detail; print the intake card. Do not enter passwords/PINs.
2. Assign an eligible branch technician. Move to Diagnosing and record internal diagnosis; separately record any customer-visible update. Check another technician cannot open this job.
3. Create an estimate containing proposed stock/serial parts and catalog labour/services. Save and review the server total; record approval with customer name and evidence channel. This is a staff record, not electronic customer signing. Increasing/changing scope requires a new version and approval.
4. Reserve approved parts, selecting exact serials. Compare POS and stock on-hand/reserved/available. Attempt a sale or negative adjustment that would consume reserved stock; it must fail. Release unused reservations explicitly.
5. Move In Progress. Consume reserved parts once. Mark installed only when actually used. For an unused/uninstalled part, perform a reasoned return at original issue value with the original serial; installed parts cannot be returned through this path.
6. Record a manual service deposit (cash: open a register first), or select an existing unallocated customer advance. Confirm earmarked money is unavailable for another job, invoice or refund; selecting an existing advance must not record cash a second time.
7. Complete all four QC checks. Post the final approved invoice. Compare stock before/after: consumed parts must not move again. Confirm the deposit allocates once and the invoice shows the remaining amount. Print A4 and thermal snapshots; later profile edits/collections must not rewrite the original document.
8. Record the remaining collection through existing collections and allocate it to the invoice. Move Ready for Collection, then deliver with accessories checklist, customer acknowledgement and warranty terms/duration. Unpaid delivery requires explicit permission and a reason.
9. Create linked rework from a terminal job. The delivered original remains unchanged and no automatic free charge/part is granted. On a pre-invoice job, release/return stock and cancel; unused earmarks release to credit. Record any authorized refund separately using the existing bounded refund workflow.
10. Review reports, ledger/balances, customer statement and expected register cash. Generic POS returns for a service-linked invoice must fail; they cannot safely correct service-consumed stock.

## Verification and limits

See checkpoint for exact executed counts and artifact paths. Automated tests use SQLite/native disposable PostgreSQL; browser fixtures use `phase5_browser` on private port 55439. Guarded browser fixture preparation is intentionally not a general setup command and must not be run against application data. Native concurrency evidence uses independent processes with observed blocked PostgreSQL backend PIDs. No SQLite result is presented as locking evidence.

No physical printer was tested. Browser/PDF checks cover representative job cards, A4 invoices and 80 mm receipts, not every paper/driver or arbitrarily long document. Service invoice/installed-part correction after posting, terminal-job financial edits, electronic customer signatures, customer portal, external notifications, tax/FX engines, gateways and full accounting are outside this implementation. Cancellation is pre-invoice and requires net consumption settled; final invoices remain immutable. Warranty labels do not grant free work or stock. Company-wide serialization favors integrity; sustained production load has not been benchmarked.

## Bounded release backlog — not started

1. Pilot readiness: realistic multi-user/load and permission review, long-document and physical-printer testing, operational acceptance, and design of service-aware posted invoice/installed-part corrections.
2. Backup/restore: scheduled PostgreSQL plus private-file backups, encryption/retention, operator runbook and a measured restore drill.
3. Self-hosted delivery: supported environment matrix, versioned installation/update packages, safe forward migrations, upgrade/rollback runbooks and release notes. Preserve buyer-owned accounts; no vendor backdoor.
4. Hosted commercial delivery: company onboarding/exports, platform subscription billing and usage limits, operational monitoring and recovery. Platform subscription invoices remain separate from shop billing.

These are future milestones. Phase 5 implementation does not establish that the whole product is sale-ready.
