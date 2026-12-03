# CircuitPOS MVP — owner pilot setup

Updated 2026-12-04. The usability milestone is ready for **guided owner pilot testing**, starting with disposable/test transactions. This is not real-customer acceptance, production certification or completion of the commercial release. Actual evidence and remaining decisions are in `MVP_PROGRESS.md`.

## Run this checkout

Read-only inspection on 2026-12-04 confirmed **all ten application migrations are applied**, including Phase 5 in batch 6. This milestone adds no migration, permission or dependency. **No migration, seeder or permission-refresh command is required.** Historical phase documents describe activation at their original dates; this inspection supersedes those pending-activation notes for this checkout.

```bash
# Optional read-only confirmation:
php artisan migrate:status --no-interaction

# From the project directory:
npm run build
composer run dev
```

Open `http://localhost:8000/login`, then `http://localhost:8000/dashboard`. The in-app guide is `http://localhost:8000/getting-started`. URLs were resolved through Laravel Boost; use your installation origin if different. Existing authentication and account settings remain intact. No default account, universal password or platform grant is created.

No-company users see company creation; a single membership resumes its workspace; multiple companies offer selection. Platform-only operators enter the separate console; its “Company workspace” link explicitly opens company onboarding when they want to create their own shop. This creates no company or access until the normal form is submitted. An intended invitation resumes after sign-in/registration, before ordinary onboarding. Use the invited email address.

## What changed

- Consistent branded login, registration, password recovery/reset, email verification and password confirmation; linked errors, password visibility, working Remember Me and submission states. No two-factor backend was installed, so no challenge was invented.
- Operational dashboard with separate sales, collections and gross dues, low stock, receiving and repair queues. Company, selected branch, role and company-local date determine the data. Technicians receive assigned workload instead of owner finances.
- Server-derived setup checklist; drafts do not count as initialized stock. Cash setup can be skipped/resumed as a browser-local preference, without marking it complete. Labour-only shops need neither stock nor registers unless their work uses them.
- Grouped navigation, retail/repair walkthroughs, prerequisite help, purchase/service timelines and next actions. Inline category/brand/unit creation preserves product input. Large select lists offer local filtering; existing POS/customer server searches remain.
- Approved labour-only estimates proceed to In Progress instead of misleadingly waiting for parts. Fully paid repairs no longer offer a remaining-collection action. Platform-only operators can open company onboarding without looping back to the console. Exact stock/financial rules and posted history are preserved.
- System fonts remove the external font-loading dependency. The light-theme primary-button text contrast improved to 5.18:1; this is not a claim of complete accessibility certification.

## First retail walkthrough

1. Sign in or register, create/select your company and review currency/timezone and active location on Overview.
2. Add a product. Create the required category, brand and base unit inline if missing. SKU is your unique item code; a barcode is optional. Use unit precision zero for serialized/whole-unit stock.
3. For stock already held at initial setup, enter opening stock with actual costs and explicit serials where needed. Otherwise create a supplier/order, confirm it and receive goods actually delivered. **Opening stock and purchasing are alternatives, not two required setup steps.** Review the saved draft before confirming stock changes.
4. Open POS, select the location, search/add products, review server totals and record payment. Open an authorized register session first only when using cash. Credit/partial-payment sales need a named customer and permission.
5. For an unpaid invoice, record a later collection and allocate it. Unallocated credit is separate from invoice dues. Returns start from the original sale; a return credit and a manual refund are separate actions. Count and close a cash session when the counter closes.

## First repair walkthrough

1. Add/select a named customer. Intake their device, condition and accessories; record acknowledgement. Attach private photos from the job if useful. Never record passwords/PINs.
2. Assign an eligible technician, diagnose, create an estimate and record the customer's decision. This is staff-recorded evidence, not electronic signing. A changed scope requires a new approved estimate.
3. For shop parts, reserve the exact quantity/serial, then consume when used. Reservations reduce available stock, not physical on-hand. Release unused reservations; return only unused/uninstalled consumed parts through the original-cost workflow. Labour-only jobs skip stock work.
4. Record/earmark a deposit only if received. Cash needs an authorized session; electronic manual records do not. Complete QC, review final charges carefully and create the final invoice. Already-consumed parts must not issue again; earmarked deposits allocate once.
5. Collect/allocate the balance, mark Ready for Collection, then deliver with accessories acknowledgement and warranty terms. Unpaid delivery needs explicit authority and a reason. Rework links a new job and grants no automatic free work/parts.

## Pilot decisions and prerequisites

- **Service corrections:** posted service invoices and installed parts have no supported generic correction workflow. Agree the pilot's permitted cases and correction procedure before taking real repair charges. Do not substitute generic POS returns or database edits. Start with test cases if this decision is unresolved.
- **Mail:** verify private mail delivery before relying on real invitations or password recovery. No external delivery was activated/tested during this milestone; invitation links must not go to application logs.
- **Operator checks:** try your actual keyboard/focus behavior, printer/paper and backup/restore procedure before real shop use. Headless Tab order was exercised, but the browser reported `document.hasFocus() = false`, so an active-window focus ring was not visually certified. Physical printers, assistive technology and sustained production load remain untested.
- No unresolved functional defect remains in the exercised supported workflows. These implementation/browser results are not acceptance by real owners or customers.

## Current boundaries and later work

Billing is tax-exclusive; no GST/tax compliance claim. Payments/refunds are manual records, not gateway verification or initiated transfers. Posted history is immutable; use supported linked corrections only. Full accounting, tax/FX, offline sync, subscriptions, gateways, external notifications, release packaging and new modules remain deferred. Local select filtering does not establish performance for arbitrarily large catalogs.

Verification artifacts: `storage/app/mvp-verification/`; exact counts, screenshot names and provenance are in `MVP_PROGRESS.md`. Ask the owner to follow one retail and one labour-only repair walkthrough first, record any confusing step, and decide the service-correction pilot boundary before live use.
