# Plan: paid-code-payment-confirmation
- Status: complete (single shared activation link implemented; Artisan tests passed; Composer gate unavailable)
- Created: 2026-09-29
- Session ID: 01a0ec5c-34f3-71a0-97c9-bc1c75392210
- Worktree: /Users/rubensilvarodriguez/dev/www/inscripciones.expansion.com

## TL;DR

The Luxury paid email explains one €119 annual subscription per registration, lists each activation code, and shows one shared activation link after the list. This is synchronized across MJML, HTML, and plain text. The mailable data flow and paid-code allocation are unchanged. Targeted tests pass (7 tests/42 assertions) and the full Artisan suite passes (39 tests/177 assertions); Composer validation scripts remain unavailable.

## Goal

Correct the Luxury paid email's null registration view bug and adapt only its subscription activation copy for one or more paid registration codes, listing each code and showing the common activation link once; preserve code-allocation behavior.

## Evidence

- `app/Mail/CheckoutPaid.php:38-41,60-115`: `build()` calls `allocatePaidCodes()` before the template is rendered. It initializes `$this->registrations` as a collection, then—only for a paid, positive-amount checkout with an enabled campaign counter—persists missing codes under a campaign lock. Thus codes may already be persisted before Blade throws; production database state was not inspected.
- `app/Mail/CheckoutPaid.php:19-21,60-115`: `public $registration` is the unused singular property (null); `public $registrations` is initialized by `allocatePaidCodes()`. Its query uses the checkout's `registrations()` relation, filters by product campaign, and calls `get()` without a column projection, so each hydrated model contains all Registration columns, including `paid_code`.
- `app/Notifications/CheckoutPaid.php:40-43` constructs the mailable with the checkout. Laravel 10 `Illuminate/Mail/Mailable::buildViewData()` (`vendor/laravel/framework/src/Illuminate/Mail/Mailable.php:341-357`) exposes initialized public mailable properties automatically to both configured views; no explicit `with('registration', ...)` is needed. In the fixed Blade view, `$registration` is the local variable introduced by `@foreach ($registrations as $registration)`, not a singular property supplied by the mailable. The view only reads its `paid_code`; other message data comes from the public `$checkout` property.
- Before the fix, `resources/views/emails/luxury/checkouts/paid.blade.php:37` read `$registration->paid_code` without a loop; it now guards and loops over `$registrations`, matching the plain/MJML views at `paid_plain.blade.php:5-10` and `paid.mjml:19-23`.
- Exact meaning: `Attempt to read property "paid_code" on null` is a null `$registration` dereference, not evidence that an existing registration has a null `paid_code`. If a Registration exists and its `paid_code` column is null, rendering that property would print an empty value rather than this exception.
- Admin transfer confirmation: `resources/views/livewire/registration/table.blade.php:353-367` submits `action=pay` to `registrations.update-status`; `routes/web.php:73` routes it to `RegistrationController::status`; `app/Http/Controllers/RegistrationController.php:143-166` applies `pay` and saves the checkout. `config/state-machine.php:45-48,134-137` wires `pay` to `PayCheckoutAction::after`, which queues `CheckoutPaid` (`app/Actions/PayCheckoutAction.php:29-33`). Online TPV payment also calls `apply('pay')` (`app/Http/Controllers/TpvController.php:27`).
- Lifecycle caveat: the state-machine library runs the `after_pay` callback immediately after changing the in-memory state, before the calling controller saves the checkout. Moving allocation naively into `PayCheckoutAction::after` would therefore run before the persisted save and would also assign codes when notification delivery is suppressed. If the rule is that every confirmed payment must have codes regardless of email delivery, implement allocation at a persisted/transactionally safe payment-confirmation boundary and cover all `pay` callers; do not merely relocate it into this callback.
- `php artisan test --filter=CheckoutPaidCodesTest`: exit 2; 6 passed, 1 failed (24 assertions). `test_paid_html_and_text_render_each_code_with_the_same_fixed_link` fails with `Undefined variable $registration` in the Luxury paid Blade view, independently confirming the view mismatch. PHPUnit emitted a deprecated XML schema warning.
- Worktree inspection after the test showed no application changes; only this new plan file is untracked. No production data or `.env` was read.

## Recommendation

1. Implemented: the HTML view now iterates over the `$registrations` collection with the same non-empty guard as the plain/MJML versions, fixing the reported null dereference.
2. Treat “assign codes when payment is confirmed” as a separate lifecycle requirement. The current implementation is mail-build-dependent. If codes must exist even when email is skipped/not delivered, move allocation to a safe persisted payment boundary, preserving idempotency, campaign locking, and both admin-transfer and TPV paths.

## Tasks

- [x] T1: Trace stack exception, paid-code generation, and admin transfer-confirmation path; reproduce against the targeted feature test.
- [x] T2: Fix the Luxury paid HTML template to use the populated registration collection, update the required changelog, and run validation.
- [x] T3: Verify how Laravel and `CheckoutPaid` supply the checkout and registration models to the views, including availability of `paid_code`.
- [x] T4: Update only the Luxury paid email copy in MJML, HTML, and plain text to explain one €119 annual subscription per registration and repeat an activation-code/link block for every registration; strengthen the one/multi-code render test, update CHANGELOG.md, and run the full validation gate.
- [x] T5: Move the fixed activation link outside the registration loop in all Luxury paid formats, update copy/tests/changelog to show one shared link, and rerun validation.

## Validation

- `composer fix` — exit 1 (`Command "fix" is not defined`); fixer did not run and produced no changes.
- `composer test` — exit 1 (`Command "test" is not defined`). The documented Composer gate remains unavailable, so status is **not ready to ship** under that gate despite the passing Artisan suite.
- `php artisan test --filter=CheckoutPaidCodesTest` — exit 0 (7 tests, 42 assertions), verifying one code has one shared link and multiple codes share one link.
- `php artisan test` — exit 0 (39 tests, 177 assertions).
- `git diff --check` — exit 0.
- `/Users/rubensilvarodriguez/.pi/agent/skills/impeccable/scripts/impeccable detect --json resources/views/emails/luxury/checkouts/paid.mjml resources/views/emails/luxury/checkouts/paid.blade.php resources/views/emails/luxury/checkouts/paid_plain.blade.php` — exit 2, warning for the existing dynamic campaign-header image `src`; this is a detector false positive and was not changed as part of the copy request.
- MJML compilation was not run because no MJML compiler is available (previously checked); source and compiled HTML were updated together. PHPUnit emitted its deprecated XML schema warning.

## Unresolved

- The allocation lifecycle was not changed. It happens when the queued paid mailable is built; since it runs before Blade renders, a view failure can occur after the code is persisted. No production database was inspected.
