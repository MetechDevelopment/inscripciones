# Plan: email-app-url-campaign-domain
- Status: completed
- Created: 2026-06-04
- Session ID: 019e91fb

## Goal
Fix email campaign domain bug causing app URLs in emails to use wrong domain.

## Root Cause
Mail classes call `URL::forceRootUrl()` with the partner domain, but Blade templates use `Config::get('app.url')`, which is **not** changed by `forceRootUrl()`. This mismatch caused emails to render with the wrong base URL.

## Fix Applied
In all `app/Mail/*.php` classes that force the root URL, the following changes were made:
- Assign `$rootUrl` to store the calculated root URL.
- Call `URL::forceRootUrl($rootUrl)`.
- Also set `config(['app.url' => $rootUrl . '/'])` so that `Config::get('app.url')` within Blade templates uses the correct domain.

### Files modified
- `app/Mail/Contacto.php`
- `app/Mail/InscripcionCompleta.php`
- `app/Mail/NuevaInscripcionOrganizador.php`
- `app/Mail/NuevoAcompanante.php`
- `app/Mail/UsuarioNuevo.php`
- `app/Mail/UsuarioOlvidoPassword.php`
- `app/Mail/UsuarioUpdatePassword.php`

Verification: `php -l app/Mail/*.php` passed for all files.

## Current Step
Completed.

## Spec / Contract
N/A

## Tasks
- [x] Investigate email domain bug
- [x] Identify root cause (forceRootUrl vs Config::get('app.url') mismatch)
- [x] Implement fix across all Mail classes
- [x] Verify syntax

## Stop Rules
N/A

## Validation Policy
N/A

## Validation
- `php -l app/Mail/*.php` — all files pass syntax check.
