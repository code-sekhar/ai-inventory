# Phase 1 — CircuitPOS foundation

This project now contains the company/access-management foundation for an Inventory, POS and Service application. Inventory transactions, checkout, repair jobs and subscription billing are deliberately not implemented or exposed in navigation.

## Run this checkout

Dependencies are already installed. The configured database is PostgreSQL. The five original foundation migrations are applied; the new platform-administration migration is pending. Apply that additive migration before using the platform bootstrap below. No application migrations were executed and `.env` was not changed during this work.

```bash
composer run dev
```

Alternatively, use separate terminals:

```bash
php artisan serve
npm run dev
php artisan queue:work --tries=3
```

Sign in with your existing account, or register. On the overview, create a company or select an existing membership from the header. Onboarding creates an Owner membership, Main branch and Main stock location atomically. There is no seeded login or platform-administrator account.

For a production frontend bundle, run `npm run build`; Laravel uses the development server while `public/hot` exists. Keep the development server running when that file points to it. PostgreSQL and the application queue must be available for normal operation.

## Invitations and email setup

The current application mailer is `log`, which is blocked for invitation delivery because it would write bearer invitation links to logs. Configure an SMTP transport (a private local mail catcher is suitable for development) or another private transport before inviting real staff. Do not include `log` in a failover transport. Keep credentials in environment configuration, never in source or screenshots.

Use an appropriate sender address and correct `APP_URL`; run a queue worker. The Invitations screen reports configuration problems, and successful submission means **queued**, not delivered. Inspect failed jobs when delivery fails. No external email service was activated or exercised during verification. The isolated browser server used the `array` transport, so it sent no external email.

Invitation emails contain a link valid for seven days. Recipients sign in or register with the exact invited email address, then accept. Registration returns to the intended invitation. Tokens are hashed in the invitation table and encrypted inside queued notifications. Revocation and resend invalidate old tokens; acceptance rechecks the inviter's current membership, permissions and branch access. Never publish invitation URLs or include their paths in production access-log exports.

## Access and scope

- Users can belong to multiple companies and hold multiple company roles. Switching validates membership and clears branch/permission context.
- Owners have access to all company branches. Other members require explicit branch grants. Inactive branches cannot become the active branch.
- Management tables show records across the active company within the viewer's allowed branches. Header branch selection establishes context for operational modules in later phases; these management lists and dashboard counts remain labelled company-foundation data.
- Default roles: Owner, Manager, Cashier, Inventory Staff, Service Manager, Technician, Accountant. Built-in roles are protected; custom company roles can contain only permissions held by their creator/editor.
- Members join through invitations. Administrators cannot delegate roles or branches beyond their own authority or edit a membership above that authority. The final Owner cannot be removed/demoted.
- Platform access is backed by `users.is_platform_admin`. The read-only platform console uses a fresh database flag check on every request; a company role or similarly named permission cannot unlock it. No company-facing workflow can change the flag.
- Sensitive foundation changes record actor, company, subject and relevant before/after data in audit history. Audit history has no application edit/delete endpoint.
- Account deletion requires removal of all company memberships and prior CLI revocation of any platform access. Historical invitation senders are retained by a database constraint and receive clear validation feedback rather than a server error.

Spatie teams use `company_id`; the context middleware runs before route binding/authorization and clears state after each request. Record policies complement scoped queries and validation. Foundation writes serialize on the company row inside transactions; onboarding/account deletion also lock the relevant user row.

`php artisan db:seed --class=PermissionSeeder` is available if an operator needs to refresh the permission catalog and built-in roles. It is repeatable and creates no demo users. Company onboarding seeds its own roles automatically, so this is not necessary to begin using the existing checkout. No seeder was executed against the application database during this work.

## Verification

Run the suite again after local changes:

```bash
php artisan test --compact
npx tsc --noEmit
npx eslint .
npm run build
```

Tests use the existing isolated SQLite test configuration, not the PostgreSQL application data. They cover unauthenticated/unauthorized access, forged company/branch/role IDs, company switching, stale permissions, delegation, invitations, last-Owner protection, safe mail delivery, settings, audit isolation and existing authentication/account settings. They do not constitute a PostgreSQL concurrency/load test.

PHP formatting: `vendor/bin/pint --dirty --format agent` requires Git. This folder has no `.git`, so the equivalent formatter was run with an explicit list of affected PHP files. Frontend changes were formatted and checked with Prettier. See `PHASE1_PROGRESS.md` for final executed results.

## UI verification and assets

The UI is an original, adaptable orange/navy theme using the starter kit's existing Radix/shadcn components, Tailwind tokens and Lucide icons. The supplied Figma prototype was inaccessible; this is a reference-inspired fallback, not a verified visual match. No proprietary source or commercial assets were copied.

Firefox verification used desktop 1440px, tablet 1024px and mobile 390px widths. Screenshots in `storage/app/phase1-verification/` include:

- `desktop-onboarding.png`, `desktop-dashboard.png`
- `desktop-branches.png`, `desktop-locations.png`, `desktop-members.png`
- `desktop-invitations.png`, `desktop-roles.png`, `desktop-settings.png`, `desktop-audit.png`
- `desktop-last-owner-validation.png`
- `mobile-dashboard.png`, `mobile-navigation.png`, `mobile-branches.png`, `mobile-branch-form.png`, `mobile-settings.png`, `mobile-not-found.png`
- `tablet-dashboard.png`, `desktop-dark-dashboard.png`, `desktop-collapsed-sidebar.png`

Screenshots contain disposable demonstration records from a separate SQLite browser database. Browser verification did not create records in PostgreSQL. Intermittent development-only Boost log-forwarding network errors were observed; no application-rendering exception was observed in the exercised flows.

## Platform bootstrap: hosted SaaS

The console is separate from company administration. It shows actual installation counts, searchable/paginated companies and accounts, company foundation details and platform access-change history. It exposes no customer financial records, files or repair data and provides no impersonation or suspension workflow.

1. The operator creates their own normal account at `http://localhost:8000/register`. Creating a company is optional for a platform-only operator.
2. From a trusted server terminal, apply the new forward migration once. It creates platform audit storage and a shared administration lock; **it grants no access and resets no data**:

   ```bash
   php artisan migrate
   ```

3. Grant access to the chosen existing account interactively:

   ```bash
   php artisan platform:admin "chosen-account@example.com"
   ```

   Replace the example email with the exact stored account email. Alternatively run `php artisan platform:admin` and enter the email when asked. The command shows the matched ID, name, email and current access before asking for an operator identity, reason and default-no confirmation. It does not create accounts or accept password arguments. Non-interactive and quiet/silent modes cannot authorize changes.

4. Sign in through the normal login at **`http://localhost:8000/login`**, then open **`http://localhost:8000/platform`**. The company sidebar shows a Platform console link only to an authorized account. Production installations use their configured application origin with `/login` and `/platform`.

To revoke an existing administrator:

```bash
php artisan platform:admin "chosen-account@example.com" --revoke
```

Revocation requires the same account review, operator identity, reason and confirmation. The final platform administrator cannot be revoked: grant another existing account first. An active platform administrator cannot delete their account through personal settings before CLI revocation. Revoked sessions are denied on their next platform request.

Confirmed changes and their audits commit together. A singleton database write lock serializes concurrent grants/revocations. The audit records target identity, old/new access, reason, time and the **declared CLI operator identity**; that identity is not a separately authenticated web actor. Trusted server/OS access is the authority for this command. Repeated no-op changes and cancelled confirmations do not create false change events.

The new migration is `2026_10_31_180837_create_platform_administration_tables`. It remains unapplied on this checkout's PostgreSQL database. **No application account has been granted platform access by this implementation.**

## Self-hosted buyer bootstrap

The buyer installs the same application on their own infrastructure, applies its migrations, creates their own normal account, then creates their own company through onboarding. That gives the buyer Company Owner access only for their company. Platform administration is optional and can be granted explicitly through the same CLI command by their trusted installation operator.

There is no vendor account, default platform administrator, universal password or remote access mechanism. Company Owner and Platform Administrator are independent capabilities; a person holding both uses company permissions for company work and the platform console for installation metadata. Platform access does not join a company or override its policies.

Platform status is intentionally called **Foundation ready** or **Setup incomplete**. Foundation ready means at least one active branch and one membership; it is not an assertion of subscription, billing or tenant-suspension status.

## Platform milestone verification

Final full suite: **143 tests passed, 839 assertions**. TypeScript, ESLint, frontend formatting, affected-file Pint and production build passed. Automated coverage includes guest/Owner denial, platform-only access without company membership, current-flag revocation, exact-email CLI lookup, matched-account preview, confirmations/cancellation, auditing/rollback, final-admin and account-deletion protection, flag escalation attempts and minimal-data responses.

Firefox desktop (1440px), tablet (1024px) and mobile (390px) verification used a disposable SQLite database and a test account, with an explicitly confirmed CLI grant in that isolated database. Application PostgreSQL accounts were not altered. Screenshots are in `storage/app/platform-verification/`: `desktop-dashboard.png`, `desktop-companies.png`, `desktop-company.png`, `desktop-accounts.png`, `desktop-audit.png`, `mobile-dashboard.png`, `mobile-navigation.png`, `mobile-companies.png` `tablet-companies.png`, `desktop-dark-dashboard.png` and `owner-denied.png`.

The application migration and your chosen-account grant are operator setup steps. No live PostgreSQL concurrency/load test or external deployment was performed. See the checkpoint for final command results.

## Exact next milestone

Phase 2: product catalog and auditable inventory foundation.

1. Categories, brands, units, stock/serial/non-stock product types, SKU/barcodes, prices, cost visibility, tax configuration and low-stock thresholds.
2. Choose and record the costing method and money/quantity precision before implementing valuation or profit.
3. Stock ledger and location balances; opening stock, adjustments with reasons, reversals and serial-number lifecycle.
4. Transactional/concurrent stock safeguards with PostgreSQL tests, company/branch policies, audit entries and functional UI.
5. CSV import/export and authorized private product attachments only when covered by the agreed Phase 2 scope.

POS, purchase receiving/payables, service workflows and SaaS subscriptions follow separately. Hosted SaaS and self-hosted installations use the same monolith; subscription plans, installer/updater tooling, backup guides and release packaging remain later commercial-delivery milestones.
