# Phase 1 checkpoint

Updated: 2026-10-31. **Phase 1 and platform-console implementation complete; platform migration/bootstrap and external mail setup remain operator prerequisites.** Inventory, POS and Service are not implemented.

## Completed and verified

- Inspected repository instructions, migrations, installed packages and existing auth/settings. No `.git` or `.ai/rules` directory exists.
- PHP 8.2.12; Laravel 12.70.2; React 19.0.0; Inertia React 2.0.3 / Laravel 2.0.28; TypeScript 5.7.3; Tailwind 4.0.8; Spatie Permission 6.25.0.
- Current database is PostgreSQL. All five migrations were already applied. No application migration/seeder command, reset, `.env` edit or deployment was performed during this resumed work.
- Companies, memberships, branches, stock locations and explicit branch access; transactional onboarding creates Owner/Main branch/Main stock.
- Validated active company/branch switching, request-local company context, clearing stale roles/permissions and branch selection.
- Company-scoped multiple roles, protected built-ins, controlled custom roles, permission seeding, separate server-controlled platform-admin gate.
- Membership edit/removal, invitations (send/revoke/resend/accept), expiry/reuse checks, hashed tokens, encrypted queued notifications and inviter-authority rechecks.
- Policies, scoped queries, validated grants, delegation limits and last-Owner protection. Account deletion cannot bypass membership protection; historical invitation senders receive validation feedback.
- Company/branch settings and audit history, with sensitive before/after changes. No default/demo credentials are seeded.
- Reusable responsive shell, collapsible/mobile sidebar, company/branch selectors, tables/search/status filters/sorting/pagination, forms, confirmations, success/validation/empty/error/forbidden states and permission-aware actions.
- Dashboard uses actual foundation counts and explicitly states that operational reports are not available.
- Existing session authentication, registration, password reset and personal settings preserved. Registration resumes an intended invitation.
- Setup and Phase 2 backlog documented in `PHASE1_SETUP.md`.

## Executed verification and actual results

| Command / check | Result |
| --- | --- |
| `composer show --direct` / package files | Versions confirmed above |
| `php artisan migrate:status --no-interaction` | Original 5 migrations Ran; new platform migration Pending |
| `php artisan config:show database.default` / Boost schema | PostgreSQL |
| `php artisan test --compact` | **143 passed, 839 assertions**, 10.53s (includes platform milestone) |
| `npx tsc --noEmit` | Passed |
| `npx eslint .` | Passed |
| `npm run build` | Passed after final UI/token changes |
| Targeted `npx prettier --check` | All changed frontend files passed |
| `vendor/bin/pint --dirty --format agent` | Unsupported without Git; explicit affected-file `--format agent` fallback completed successfully |
| PostgreSQL counts before/after verification | 1 user, 0 companies, 0 memberships; unchanged |

Regression tests cover unauthenticated/unauthorized access, forged company/branch/role identifiers, cross-company writes, stale context, role/branch delegation, invitation misuse/reuse/rotation/revocation, safe mail transports, last Owner, restricted settings, repeatable seeding and audit isolation. Existing auth/settings tests are included in the full passing suite.

Tests used isolated SQLite, not application PostgreSQL. The browser harness prepared a separate disposable SQLite file through the test runner; no real shop records or external messages were created.

## Browser verification

Firefox 157: desktop **1440px**, tablet **1024px**, mobile **390px**.

- Exercised registration/onboarding, company/branch switching, branch/location creation, custom-role creation, membership rendering, settings updates, invitation send/revoke/resend, audit details and last-Owner inline validation.
- Checked personal profile/password/appearance pages, dark theme, sidebar collapse, mobile navigation/forms and 404 state.
- Fixed mobile navigation remaining open and wide tables expanding the page. Final mobile check: viewport/document width both **390px**, menu closes; wide tables scroll inside their container.
- 19 screenshots: `storage/app/phase1-verification/desktop-*.png`, `mobile-*.png`, `tablet-dashboard.png`. Only disposable test data appears. Temporary verification server/browser were stopped; the existing project Vite server and its original hot-file URL were preserved.
- Intermittent Boost development-log forwarding network errors occurred; no application-rendering exception was observed in the exercised flows.

## Known limitations / remaining setup

- **Email:** application `MAIL_MAILER=log` is blocked for invitations, including log-based failovers, to prevent token leakage. Configure private SMTP/mail delivery and a queue worker. Browser tests used `array`; external delivery has not been tested or activated.
- **Figma:** reference was inaccessible. Theme is an original reference-inspired fallback, not a verified visual match. No repeated Figma retries or proprietary assets.
- **Database verification:** PostgreSQL schema/status inspected; automated behavior/browser checks used SQLite. PostgreSQL concurrency/load testing remains unperformed.
- No Git history/diff/commit could be supplied. A read-only platform console is implemented; subscription systems, production deployment and later commercial-delivery tooling remain outside scope.

## Exact next steps

1. Run `composer run dev` for the company workspace. To activate platform administration, apply the pending additive migration and explicitly grant your chosen existing account with the CLI below. Original Phase 1 migrations do not need rerunning.
2. Configure a private mail transport and queue worker before inviting real staff; verify one real delivery in your chosen environment.
3. Rerun `php artisan test --compact` after local changes. Compare the screenshots in the artifact folder; provide accessible Figma/screenshots only if closer visual matching is desired.
4. **Next development milestone: Phase 2 — product catalog and auditable inventory foundation.** Categories/brands/units, stock/serial/service product types, SKU/barcode and price/cost permissions; then documented costing/precision, stock ledger/balances, opening stock, adjustments/reversals and serial lifecycle with PostgreSQL concurrency tests. POS, purchases/payables, service jobs and SaaS billing remain later milestones.


## Platform-administration milestone — implemented and verified

- Separate reusable platform layout and protected GET routes: `/platform`, `/platform/companies`, `/platform/companies/{id}`, `/platform/users`, `/platform/audit`.
- Real installation counts; searchable/paginated company/account/audit lists; company branch and membership counts with paginated branch details. Readiness status is derived from active branches/memberships, not invented subscription or suspension data.
- Access uses the fresh persisted `is_platform_admin` flag. Company ownership or a similarly named Spatie permission cannot bypass the console guard or its reserved platform gate. Platform access neither joins customer companies nor overrides company policies.
- CLI: `php artisan platform:admin [email] [--revoke]`. Exact-email lookup and account preview precede required declared operator identity/reason and default-no confirmation. No password arguments, new accounts, default credentials or unattended grants. Quiet/silent/non-interactive mutation is refused.
- Grants/revocations and separate audit entries commit atomically. A singleton DB write lock serializes changes; the final admin cannot be revoked. Account deletion requires prior CLI revocation; stale confirmation state is rejected.
- Platform-only tests: **40 passed** across command and authorization coverage. Complete suite: **143 passed / 839 assertions**. TypeScript, ESLint, targeted Prettier, affected-file Pint and production build passed.
- Firefox verified desktop 1440px, tablet 1024px and mobile 390px, including real CLI preview/confirmation in the disposable fixture database, Owner denial, dashboard, companies/search/empty state/detail, accounts, audit, responsive navigation and dark mode. Mobile document width is 390px; wide tables scroll within their container.
- Temporary platform verification server/browser stopped; the existing application and Vite server were preserved.
- 11 screenshots under `storage/app/platform-verification/` (`desktop-*.png`, `mobile-*.png`, `tablet-companies.png`, `owner-denied.png`). Intermittent Boost log-forwarding errors only; no application-rendering exception observed.
- **Application PostgreSQL remains unchanged: 1 user, 0 platform administrators.** No application account received a grant. Browser/test administrators existed only in disposable SQLite fixtures.
- **Pending activation:** `2026_10_31_180837_create_platform_administration_tables` was created and tested but not applied to PostgreSQL, preserving the earlier no-migration execution constraint. It creates audit storage and a lock row only; it grants no account access.

### Operator commands and URLs

```bash
php artisan migrate
php artisan platform:admin "chosen-account@example.com"
# To revoke later (requires another administrator to remain):
php artisan platform:admin "chosen-account@example.com" --revoke
```

Replace the email with your exact existing-account email, or omit it to be prompted. Sign in at `http://localhost:8000/login`; open `http://localhost:8000/platform` after a confirmed grant. Server origin varies by installation. These activation/grant commands were not run against the application database.

Hosted SaaS: operator registers their own account, then explicitly grants platform access through trusted server CLI. Self-hosted: buyer registers and creates their own company Owner via onboarding; platform access is optional and explicit. No vendor account or universal password exists. Full instructions are in `PHASE1_SETUP.md`.

**Next development milestone remains Phase 2: catalog and auditable inventory, after recording costing and precision choices.** No Inventory, POS, Service, impersonation or suspension workflow was added.
