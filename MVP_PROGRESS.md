# CircuitPOS MVP usability checkpoint

Updated **2026-12-04**. **Bounded milestone complete; ready for guided owner pilot testing with test/disposable transactions.** No real-customer acceptance or production-readiness claim. Read `MVP_SETUP.md` for run instructions, owner walkthroughs and live-pilot decisions.

## Completed bounded checklist

- [x] Preserve existing auth, company/branch isolation, platform separation, role delegation, exact calculations and immutable business history.
- [x] Shared branded authentication pages: login/register/recovery/reset/verification/password confirmation; linked errors, visibility toggle, natural tab order, loading guards and working Remember Me. Intended invitation/redirect behavior retained. No two-factor backend exists, so no challenge was invented.
- [x] First use: company creation/selection, single-company resume and platform entry. Server-derived setup checklist distinguishes drafts from stock history, supports service-only operations and never creates transactions. Cash setup skip/resume is a browser-local preference, not completed business state.
- [x] Permission/company/selected-branch/timezone-scoped operational dashboard: sales, collections, gross dues, low-stock product/locations, pending receiving and assigned/scoped repair queues. Role-appropriate quick actions; no fabricated trends/profit metrics.
- [x] Grouped navigation, prerequisite help, purchase/service timelines and next actions. Inline category/brand/unit creation preserves product input. Required classification references retained. Large native selects offer local filtering; existing POS/customer server searches retained.
- [x] Retail/repair in-app guide at `/getting-started`, with tax/manual-payment/correction/printing limits. Existing stock, approval and financial confirmations remain mandatory.
- [x] Targeted/full regression evidence, native PostgreSQL checks, disposable browser journeys, saved reconciliation, screenshot inspection, formatting/static checks and final production build. Manual active-window focus, assistive-technology and physical-printer acceptance remain owner checks, explicitly not certified.

## Demonstrated defects fixed

- Remember Me was not bound to submitted login data.
- Dashboard still described service as future work and showed foundation-only information; flat navigation mixed operational/report/admin tasks.
- Auth errors lacked field associations/password visibility; recovery disabled email autocomplete. Cold-load external fonts temporarily hid text. System fonts now render without that dependency.
- Light primary-button text contrast improved from 3.72:1 to 5.18:1; hover darkens rather than reducing contrast. This is a sampled contrast improvement, not a full accessibility certification.
- Labour-only estimate approval misleadingly set Awaiting Parts; such approved scopes now enter In Progress. Parts estimates retain their existing path. A full labour-only no-stock/no-register lifecycle test covers this.
- Final screenshot review found paid/delivered repairs still offered “Record remaining collection.” It now requires nonzero outstanding and collection create/view permissions; paid fixture browser check confirms both collection prompts absent.
- Platform-only users' “Company workspace” link looped back to the console. It now explicitly opens `/dashboard?workspace=start`; default login still enters platform. Viewing onboarding creates no company/membership and grants no tenant access; forged tenant IDs remain forbidden. Company creation requires the normal explicit submission.

## Actual verification and provenance

Evidence root: `storage/app/mvp-verification/`. Saved full/native results were inspected against current code; expensive successful suites were not repeated unnecessarily.

| Check | Actual result / evidence |
| --- | --- |
| Full regression, 2026-12-02 | **273 passed / 3,051 assertions**, 105.85s — `full-regression.txt` |
| Native PostgreSQL MVP + service, 2026-12-02 | **30 passed / 656 assertions**, 22.57s — `postgres-final.txt`, isolated `mvp_native:55439` |
| Final affected MVP/dashboard, 2026-12-04 | **11 passed / 239 assertions**, 5.44s — `targeted-resume-final.txt` |
| Final platform authorization, 2026-12-04 | **26 passed / 226 assertions**, 4.83s — `platform-resume-final.txt` |
| Final native PostgreSQL MVP, 2026-12-04 | **9 passed / 236 assertions**, 7.59s — `postgres-resume-final.txt` |
| Guarded persisted-browser reconciliation | **1 passed / 27 assertions**, 0.14s — `browser-reconciliation-resume.txt`, read-only `mvp_browser:55439` transaction |
| Final TypeScript / ESLint | Passed — `typescript-resume-final.txt`, `eslint-resume-final.txt` |
| Frontend formatting | Full changed-file selection passed in `prettier-final.txt`; resume changes covered by `prettier-resume-final.txt` and final formatting evidence |
| PHP formatting | `vendor/bin/pint --dirty --format agent` completed successfully — `pint-resume-final.txt` |
| Production build | Passed after final UI changes — `build-resume-final.txt` |
| Working-tree whitespace | `git diff --check` passed — `diff-check-resume.txt` |
| Read-only application migration status | All ten Ran, including service migration batch 6 — `application-migrations-resume.txt` |

The full regression/native service run preceded two final small fixes: paid-action visibility (frontend only) and explicit platform-onboarding routing. Final MVP/dashboard/platform tests cover the routing change and tenant denial; final native MVP tests cover all nine MVP cases. Final frontend checks/build and browser checks cover the UI changes. No costing/posting/locking algorithm changed during this resume. Existing Phase 5 contention evidence is retained, not presented as a newly rerun MVP test. Source/evidence SHA-256 manifests bind the final checkout and saved artifacts.

`tests/Feature/MvpUsabilityTest.php` covers fact-derived completion, no automatic transactions, draft versus initialized stock, first real sale, service-only lifecycle, exact decimal/local-day totals, company/branch isolation, cashier/technician financial redaction, assigned-only workload and destination/onboarding behavior. `MvpBrowserReconciliationTest` is explicitly guarded and read-only; browser fixture preparation must never target application data.

## Disposable browser evidence

Firefox 157, desktop **1440px** and mobile **390px**. Browser fixtures use `mvp_browser` on private PostgreSQL port 55439 and private storage override; no app records/messages were created.

- Fresh registration → company → inline category/brand/unit → product → opening draft/review/stock confirmation → 20.00 electronic sale. Product input survived inline setup; cash skip persisted without marking complete.
- Labour-only intake → assigned technician diagnosis → estimate/staff-recorded approval → QC → 50.00 final invoice → collection/allocation → delivery, without shop stock or a cash register.
- Cashier completed 50.00 electronic checkout without issue/unit costs; product creation denied. Technician saw assigned workload/technical fields, not private finance; service fields had no duplicate IDs. Platform-only default entry verified.
- Invitation resumed after registration and explicitly accepted: Cashier role, one company, no owner setup or platform privilege. Multi-company selection returned to the chosen workspace.
- Purchase draft → confirmation → partial receipt → explicit stock confirmation → authorized bill-list next action. Receiving did not create a bill or payment.
- **38** distinct authorized navigation/help GET links returned 200 (`navigation-links.json`). `mobile-links.json` records width/table checks; its preliminary zero-link pass is not the successful link audit.
- Mobile navigation closed after selection; forms/guidance stayed within viewport; wide tables scroll internally. Login errors were associated with fields, input retained, password visibility worked, Remember Me produced a recaller cookie (`auth-accessibility.json`).
- **Accessibility limit:** headless Tab traversal reached password after email, but Firefox reported `document.hasFocus() = false`; active-window focus-ring visibility was not certified (`keyboard-focus.json`). Focus-visible CSS remains present. Owner keyboard/assistive-technology checks are still required.
- Final resume browser verified paid repair prompts absent (`paid-repair-guidance-resume.json`) and platform onboarding has null company/zero memberships/zero tenant permissions (`platform-onboarding-resume.json`). No rendering errors in `browser-console-resume.json`.

Representative screenshots inspected:
- Auth: `desktop-login-final.png`, `mobile-login-final.png`, `mobile-login-validation.png`, `desktop-register-final.png`, `desktop-forgot-password-final.png`, `desktop-reset-password-final.png`.
- Setup/dashboard: `desktop-fresh-registration-onboarding.png`, `desktop-onboarding-final.png`, `mobile-final-dashboard.png`.
- POS: `desktop-pos-review.png`, `desktop-cashier-pos.png`, `mobile-pos.png`.
- Service/purchasing: refreshed `desktop-service-workflow-final.png`, `mobile-final-service-jobs-1.png`, `desktop-partial-purchase-timeline.png`, `mobile-receipt-confirmation-summary.png`, `mobile-receipt-next-billing.png`.
- Operator recovery: `desktop-platform-company-onboarding-resume.png`, `mobile-platform-company-onboarding-resume.png`.

Representative A4 service invoice under system fonts: `service-invoice-system-font.pdf`, extracted text and `pdf-service-invoice.png` (one page, snapshot/total retained). This is browser/PDF evidence, not physical-printer testing. Earlier initial/diagnostic screenshots are retained; final filenames supersede them. These are agent-run journeys, not acceptance by real customers.

## Persisted reconciliation

`browser-reconciliation.json` verifies stock movement sums against balances and invoice/collection equations:
- Retail stock **5.000000**, value **16.00000000** after opening 5 @ 3, sale of 1 and partial purchase receipt of 1 @ 4.
- Three invoices **20.00 / 50.00 / 50.00**, each fully allocated/collected with **0.00 outstanding**.
- One delivered labour-only job, one linked invoice, **zero** service-company stock movements/reservations/register sessions.
- Purchase ordered **2.000000**, received **1.000000**; **zero** supplier bills/payments automatically created.
- Accepted invitation has one membership and no platform grant.

## Run / activation / next owner action

No new schema, permission or dependency. On 2026-12-04 all application migrations were already applied. **Do not run migrations, seeders or permission refresh for this milestone.** Application data, `.env`, accounts/platform access and business history were preserved; no deployment/external messages occurred.

```bash
npm run build
composer run dev
```

Open `http://localhost:8000/login`, then `/dashboard` and `/getting-started` (origin resolved through Boost). Platform-only operators can use the console's **Company workspace** link to explicitly open onboarding. Full owner retail/repair walkthroughs are in `MVP_SETUP.md`.

## Pilot blockers / decisions versus later features

No unresolved blocking defect remains in the exercised supported flows. Start owner testing with disposable/test transactions.
- **Live-service release decision:** posted service invoice/installed-part correction is unsupported. Agree the permitted pilot cases/correction procedure before real repair charges; generic POS returns or direct data edits are not a workaround.
- **Operational prerequisites when used:** verify private mail for real invitations/recovery, actual keyboard/focus and printer/paper; validate backup/restore before relying on real records. External delivery, physical printers, assistive technology and sustained load were not tested here.
- **Current boundaries:** tax-exclusive billing; no GST/tax compliance claim; manual payments/refunds, no provider verification/transfers; immutable posted history. Local select filtering is not a large-catalog performance benchmark.
- **Optional later work, not started:** subscriptions, gateways, tax/FX/full accounting, offline sync, external notifications, release packaging and new modules.

Next action: owner follows one retail and one labour-only repair walkthrough, notes confusing steps and resolves the service-correction boundary before live use. No further MVP implementation task is pending; controlled pilot testing is the next activity.

Final cleanup: temporary browser 9229, HTTP verification server 8017 and private PostgreSQL 55439 stopped; disposable files/databases retained for inspection. No application process or data was stopped/reset. Final frontend build/checks, targeted PHP/native tests and 1/27 read-only reconciliation apply to the final source. `source-manifest-final.json` and `evidence-manifest-final.json` are saved in the evidence folder.
