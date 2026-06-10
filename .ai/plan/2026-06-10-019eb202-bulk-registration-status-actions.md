# Plan: Bulk registration status actions

## Canonical brief

Fix and extend the Laravel/Livewire registration table bulk-actions flow. In `resources/views/livewire/registration/table.blade.php`, the dropdown shown when multiple registrations are selected currently exposes actions to accept or deny selected registrations. Those actions are handled by `app/Http/Livewire/Registration/Table.php`, but currently appear to do nothing. The implementation should diagnose and fix the non-working bulk accept/deny actions, then add a third bulk action that changes selected registrations to `verified` status.

## Goal

- Repair existing bulk accept/deny behavior for selected registrations.
- Add a bulk verify action that changes selected registrations/checkouts to `verified` where valid.
- Preserve existing state-machine conventions and provide visible feedback for applied/skipped actions.

## Current expected flow

1. The user selects row checkboxes in the Livewire table.
2. `selectedRegistrations` stores selected `Registration` IDs.
3. The blade dropdown renders bulk action buttons when at least one registration is selected.
4. Existing buttons call `acceptRegistrations` and `denyRegistrations` on `app/Http/Livewire/Registration/Table.php`.
5. The component loads selected registrations and applies checkout state-machine transitions.
6. Checkout transition callbacks propagate status changes to child registrations.

## Likely root causes to verify

1. The component may process per registration instead of per checkout. If several selected registrations share one checkout, the first transition changes the checkout and subsequent rows for the same checkout can fail `canApply(...)`, making the result look inconsistent or like a no-op.
2. Existing methods may silently skip when `canApply(...)` returns false, with no UI feedback.
3. Inline `onclick="return confirm(...)"` combined with Livewire `wire:click` may prevent the Livewire call in some versions/browsers. Confirm whether the PHP method is entered.
4. The `verify` checkout transition may already exist but lack callbacks, or the `Registration` model may lack a `verify()` method. Verify before implementing.

## Implementation tasks

### 1. Confirm Livewire/action entry point

- Temporarily inspect/log during implementation whether `acceptRegistrations()` and `denyRegistrations()` are called when dropdown buttons are clicked.
- If the methods are not entered, replace the inline confirmation approach with the project-compatible Livewire confirmation pattern.
- Check installed Livewire version before choosing `wire:confirm`; if Livewire v2 is used, use a compatible alternative.

### 2. Fix bulk accept/deny processing

File: `app/Http/Livewire/Registration/Table.php`

- Load selected registrations with their checkout relationship.
- Process unique checkouts, not every registration row.
- For each checkout, call the appropriate state-machine transition only if `canApply(...)` allows it.
- Track applied and skipped counts.
- Reset both `selectedRegistrations` and any select-all flag after the action.
- Surface a flash/message event so the admin knows whether the action applied or skipped records.

### 3. Add registration verification support

File: `app/Models/Registration.php`

- Add a `verify()` method following the existing `accept()` / `deny()` model pattern.
- It should update registration status to `verified` using the existing status-change helper.

### 4. Add checkout verify action callback

New file: `app/Actions/VerifyCheckoutAction.php`

- Follow the structure of `AcceptCheckoutAction` / `DenyCheckoutAction`.
- `before()` should propagate the transition to registrations, likely via `Checkout::registrationsStatus($event->getTransition())`.
- `after()` should be empty unless product requirements specify a notification or other side effect.

### 5. Register verify callbacks in the state-machine config

File: `config/state-machine.php`

- Add `before_verify` and `after_verify` callbacks for the `verify` transition.
- Point them at `App\Actions\VerifyCheckoutAction::before` and `::after`.
- Change `verify.from` from `['paid']` to `['paid', 'pending']` so the transition accepts both source statuses per the canonical rule.
- Ensure validation (state-machine graph definition or application-layer guard) expects both `paid` and `pending` as valid source states; `$checkout->canApply('verify')` will reflect the config change automatically.
- Clear cached config during deployment/testing.

### 6. Add `verifyRegistrations()` to the Livewire component

File: `app/Http/Livewire/Registration/Table.php`

- Mirror the fixed accept/deny flow.
- Load selected registrations with checkout.
- Process unique checkouts.
- Apply `verify` only when `$checkout->canApply('verify')` is true.
- Track applied/skipped counts.
- Reset selection state and report the result.

### 7. Add the third dropdown option

File: `resources/views/livewire/registration/table.blade.php`

- Add a new dropdown button for `verifyRegistrations`.
- Label must be exactly `Verificar N solicitudes` following existing Spanish UI style.
- Use the same confirmation style as the fixed accept/deny buttons.
- Optionally render the bulk result flash/message near the table toolbar.

## Files involved

- `app/Http/Livewire/Registration/Table.php` — fix existing bulk methods and add `verifyRegistrations()`.
- `resources/views/livewire/registration/table.blade.php` — add verify dropdown item and possibly fix confirm handling / show feedback.
- `app/Models/Registration.php` — add `verify()` status helper if missing.
- `config/state-machine.php` — wire verify callbacks if missing.
- `app/Actions/VerifyCheckoutAction.php` — new state-machine callback action if missing.

## Validation plan

1. Verify clicking existing accept/deny buttons sends a Livewire request and enters the PHP methods.
2. Select multiple registrations from the same checkout and confirm only one checkout transition is attempted.
3. Confirm all registrations belonging to transitioned checkouts receive the expected status.
4. Confirm skipped transitions are reported to the user instead of silently ignored.
5. Verify the new bulk verify action transitions valid `paid` checkouts/registrations to `verified`.
6. Test mixed valid/invalid selections and confirm applied/skipped counts are correct.
7. Confirm selection state and select-all state reset after each bulk action.
8. If state-machine config is cached, run `php artisan config:clear` or equivalent before testing callbacks.

## Risks and edge cases

- Livewire version determines the safest confirmation pattern; `wire:confirm` may not be available in Livewire v2.
- `verify` should only apply from valid source statuses (`paid` or `pending`); do not auto-chain transitions unless explicitly required.
- Multiple selected registrations can share one checkout; dedupe is important to avoid repeated transition attempts.
- Config cache can hide state-machine config changes.
- Verification sends no notification; it is status-only (no email or invoice side effects).

## Open questions before implementation

All open questions have been resolved by product decisions:
- No notification is sent; verification is status-only.
- UI is always shown even when not all selected items are eligible; invalid items are skipped and reported.
- Exact label: `Verificar N solicitudes`.
