---
name: recreo-marketplace-review
description: Review RECREO for marketplace correctness, student verification, campus meetup safety, transaction integrity, privacy, moderation, accessibility, and release readiness.
---

# RECREO Marketplace Review

Use this skill for implementation reviews, bug investigations, security audits, UI audits, and release checks for the RECREO campus marketplace.

## Scope

RECREO is a small, university-only, fixed-price marketplace:

- Users must belong to the supported WMSU student community.
- Buyers and sellers communicate privately and arrange meetings on campus.
- Payment is peer-to-peer and occurs during or after a successful meetup.
- The system does not need shipping, escrow, or courier integration.
- COR documents and report evidence are private.
- Completed, cancelled, disputed, and active transactions must remain internally consistent.

## Review Workflow

1. Inspect the changed React pages and shared components.
2. Inspect matching Laravel routes, middleware, controllers, models, and SQL constraints.
3. Check student/account verification and authorization for every protected operation.
4. Check transaction state transitions and listing reservation/release behavior.
5. Check messaging, meetup, cancellation, dispute, review, notification, and report flows.
6. Check private-file access and prevent document URLs or evidence from leaking.
7. Check accessibility, mobile behavior, loading/error/empty states, and URL-reflected state.
8. Run the smallest relevant lint, build, PHPUnit, or Playwright check.

## Security Priorities

- Verify server-side authorization; do not rely on hidden UI controls.
- Reject access for inactive, unverified, or improperly verified accounts.
- Prevent users from reading or changing other users' conversations, transactions, reports, or private documents.
- Protect admin endpoints with role and MFA middleware.
- Check rate limits on login, registration, password reset, verification, messaging, purchases, disputes, reports, and admin actions.
- Review transaction transitions for race conditions and double actions.
- Verify listing reservation and release are atomic.
- Ensure seller unlock and expiry behavior cannot bypass cancellation rules.
- Verify report evidence and COR files remain private.
- Never log COR contents, evidence, passwords, MFA secrets, or recovery codes.
- Check public APIs for over-fetching sensitive student fields.
- Check upload limits, decoded image bounds, metadata removal, file types, and storage isolation.

## Marketplace Priorities

- Preserve fixed-price behavior and quantity integrity.
- Require verification and current academic-year approval for publishing.
- Keep listings unavailable to unauthorized or inactive sellers.
- Make meetup locations campus-safe and use predefined or clearly approved locations where possible.
- Require mutually confirmed meetup and transaction completion rules.
- Keep completion, cancellation, dispute, and unlock actions visibly consistent.
- Add clear copy explaining that payment is handled peer-to-peer and RECREO does not process or guarantee it.
- Prevent unofficial payment links or sensitive payment details from creating false trust.
- Surface ratings and successful/cancelled transaction history carefully without exposing private personal data.

## UI and Accessibility Priorities

- Use semantic buttons and links.
- Give icon-only buttons accessible names.
- Give form controls labels and meaningful names.
- Provide visible `:focus-visible` states.
- Add a skip link to main content.
- Provide inline validation and polite live regions.
- Keep confirmation dialogs keyboard accessible.
- Confirm destructive actions or provide undo.
- Support reduced motion.
- Preserve URL state for filters, pagination, and tabs.
- Handle empty, loading, stale, validation, and network error states.
- Test the primary flows at mobile viewport sizes.

## Validation

Prefer existing repository commands:

```powershell
cd backend
php artisan test --compact

cd ..\frontend
npm run lint
npm run build
npm run test:e2e
```

Use `php artisan test --compact` for focused backend changes when the test database is available. Use Playwright for buyer/seller, messaging, meetup, dispute, review, and admin flows.

## Findings Format

Report only actionable issues.

Use concise file and line references:

- `backend/app/Http/Controllers/Api/TransactionController.php:42 - race or authorization issue`
- `frontend/src/pages/TransactionsPage.jsx:118 - destructive action lacks confirmation`

Order findings by severity:

1. Security or data privacy
2. Transaction integrity or fund/payment confusion
3. Student verification or authorization
4. Marketplace logic
5. Accessibility
6. Reliability and test coverage

Do not assume shipping, escrow, or online payments belong in RECREO's intended scope.
