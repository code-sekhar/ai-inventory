# MVP usability checkpoint

2026-12-02 — implementation in progress. No application migrations/seeding, data, accounts, `.env` or platform grants will be changed.

## Bounded required workflows
- [ ] Authentication: consistent responsive pages, linked errors, password visibility, working remember-me, intended invitations/redirects preserved.
- [ ] First use: company creation/selection/platform entry; server-derived resumable checklist, optional cash/stock paths; getting-started retail/repair guides.
- [ ] Permission/branch/timezone-scoped operational dashboard and role-appropriate actions.
- [ ] Grouped navigation without duplicate/dead links; prerequisite help and actionable empty states.
- [ ] Existing catalog/opening/purchase/receipt/bill/payment/POS/service forms and next-step timelines; retain stock/approval/financial controls.
- [ ] Automated regression and disposable desktop/mobile owner, Cashier and Technician journeys; screenshots inspected; final checks/build.

## Demonstrated defects
- Login remember-me checkbox does not update form data.
- Dashboard still says service is a future module; operational screens exist but dashboard shows only foundation counts.
- Flat navigation puts service before selling and mixes reports/settings with daily work.
- Auth errors are visible but not associated with input fields; password visibility is absent; forgot-password disables autocomplete.

## Functional blockers / decisions
- Phase 5 migration is applied (batch 6); no application migration pending. Do not rerun activation.
- No two-factor backend/routes exist: do not invent a challenge or security claim.
- Posted service invoice/installed-part correction remains an explicit pilot limitation, not a generic POS return shortcut.

## Deferred
Subscriptions, new major modules, gateways/tax/FX, full accounting, offline sync, external notifications, physical-printer certification, packaging and production readiness.

## Next action
Implement auth/shared accessible inputs, operational overview/checklist/guide, then operational next actions and targeted verification. Existing checkout/inventory/purchasing/service transaction rules stay unchanged.
