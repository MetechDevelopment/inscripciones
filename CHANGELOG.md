# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Changed
- Restrict API login to HTTPS Referers from trackit.expomark.es, trackit.metech.es, trackit-2.pages.dev and trackit-unified.metech.workers.dev, requiring a non-empty User-Agent and returning HTTP 403 with only "KO" for blocked requests.
- Remove public API product details and registration counts. Require a non-empty User-Agent and a Referer matching the exact scheme, host and port of every requested product URL before registration, rejecting other origins with HTTP 403.
- Remove Trackit API registration. Return only "OK" from successful verification and an "OK" status with the access token from successful login, without user profiles or registrations; expose Laravel-standard HTTP 422 errors for invalid credentials, invalid inputs, missing registrations and duplicate verification, without internal exception details.
- Register products together with user data through `/api/v1/registration`: require email, update existing profiles or create customers, and remove standalone `/api/v1/register` and `user_id` input.
- Return HTTP 200 with an empty body after successful `/api/v1/registration`, without registration, checkout or personal data; return Laravel-standard HTTP 422 validation responses with `message` and field-specific `errors`.
- Remove API endpoints for reading product/campaign registrations and looking up campaign registrations by user email.
- Create customers without passwords, reject customer login and historical authenticated access, and take existing buyers directly to billing.
- Remove public web registration, preusers and email password recovery, including obsolete customer password instructions.
- Let web-enabled internal users change their own password with the current password; reserve other users' password and token management for superadmin.
- Restrict staff to API access, with staff account management exclusively available to superadmin.
- Run automated tests against fresh in-memory SQLite databases instead of shared MySQL, without loading local environment files.
- Reduce the general API rate limit from 60 to 30 requests per minute per user or IP.
- Prefix paid checkout acceptance email subjects with "Pago ".
- Explain one annual subscription per registration in the Luxury paid email and share one activation link across all codes.

### Fixed
- Prevent HTTP 500 during API registration on tenant databases without the legacy checkout product column; link products through registrations.
- Reject normal and Trackit API registrations for events whose product end date has passed, before creating checkouts or registrations.
- Restrict financial user management to customer data, without role or password changes, and hide password fields for customers.
- Preserve staff profiles during public registration and reject session-based staff API access.
- Persist customer profile edits together with merged metadata, including accounts with no previous metadata.
- Make customer promotions atomic with credential replacement and token revocation, and hide unauthorized promotion options.
- Restore API token creation with the nullable expiry column required by Sanctum.
- Preserve existing account credentials during ticket assignment and allow internal accounts to buy and receive tickets without changing their profiles.
- Include verified purchases in campaign purchase counts, revenue and the dashboard's latest purchases.
- Display verified purchases as paid instead of cancelled in financial and dashboard invoice tables.
- Prevent public registration from changing existing account passwords or assigning privileged roles to new accounts.
- Return only the user ID from the public API registration endpoint instead of personal account details.
- Automatically mark zero-amount checkouts as paid when accepting registrations, even if the event now has a price.
- Render paid registration codes from the registrations collection in the Luxury paid email.
