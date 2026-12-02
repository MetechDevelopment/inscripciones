# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Changed
- Reduce the general API rate limit from 60 to 30 requests per minute per user or IP.
- Prefix paid checkout acceptance email subjects with "Pago ".
- Explain one annual subscription per registration in the Luxury paid email and share one activation link across all codes.

### Fixed
- Include verified purchases in campaign purchase counts, revenue and the dashboard's latest purchases.
- Display verified purchases as paid instead of cancelled in financial and dashboard invoice tables.
- Prevent public registration from changing existing account passwords or assigning privileged roles to new accounts.
- Return only the user ID from the public API registration endpoint instead of personal account details.
- Automatically mark zero-amount checkouts as paid when accepting registrations, even if the event now has a price.
- Render paid registration codes from the registrations collection in the Luxury paid email.
