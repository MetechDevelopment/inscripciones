# Plan: probar-compatibilidad-php-84
- Status: in-progress
- Created: 2026-09-21
- Session ID: 01a0c3d6-65bb-75c8-bbbf-8978d1f897ea
- Worktree: /Users/rubensilvarodriguez/dev/www/inscripciones.expansion.com

## TL;DR
Verificar el proyecto con PHP 8.4 manteniendo compatibilidad declarada desde PHP 8.2. No cambiar dependencias ni elevar el mínimo de PHP salvo que Composer o las pruebas demuestren una incompatibilidad real.

## Current Step
- Current: T3
- Next: none
- Blockers: la suite completa falla porque la conexión `tenant` no tiene base de datos seleccionada (`database => null`; no hay tenant actual).

## Goal
Confirmar si el `composer.json` y el `composer.lock` actuales permiten instalar y ejecutar el proyecto con PHP 8.4, y aplicar únicamente cambios necesarios de Composer.

## Spec / Contract
- Mantener `php: ^8.2`; PHP 8.4 debe ser una versión compatible, no el mínimo obligatorio.
- No usar `--ignore-platform-reqs`, no tocar `.env`, no cambiar la conexión tenant ni modificar código de aplicación por fallos ajenos a Composer.
- Preservar cambios preexistentes del trabajo de facturación.
- Si no se requieren cambios, dejar `composer.json` y `composer.lock` intactos y documentarlo.

## Tasks
- [x] T1: Ejecutar validaciones de Composer y del runtime usando PHP 8.4.25 instalado mediante mise.
  - Resultado: PHP 8.4.25 carga las extensiones requeridas, Composer valida el manifiesto y el lock, no hay paquetes que bloqueen PHP 8.4.0 y la instalación dry-run no requiere cambios.
  - Comprobar versión, `composer validate --strict`, `composer prohibits php 8.4.0 --locked --tree`, `composer check-platform-reqs` y una instalación en modo `--dry-run`.
- [x] T2: Si aparece una incompatibilidad real, modificar únicamente `composer.json`/`composer.lock` con la solución mínima y repetir las validaciones.
  - Resultado: no apareció incompatibilidad; `composer.json` y `composer.lock` se mantienen intactos porque `php: ^8.2` ya incluye PHP 8.4.
- [ ] T3: blocked — Ejecutar la suite del proyecto con PHP 8.4, registrar bloqueos conocidos (incluida la conexión tenant sin base seleccionada) y cerrar el plan solo si todas las comprobaciones requeridas finalizan correctamente.
  - Resultado: PHP 8.4.25 ejecuta los tests sin errores específicos de PHP 8.4; los fallos son el bloqueo conocido de base de datos tenant.

## Risks / Stop Rules
- Parar si una actualización de Composer exige cambios amplios de framework o dependencias sin autorización adicional.
- No interpretar `composer prohibits` como prueba de ejecución: la suite debe probar el runtime.
- El warning de `pcov` solo se considera resuelto si la extensión cargada coincide con PHP 8.4; no cambiar extensiones del sistema desde este plan.
- Si falla la suite por la base de datos tenant, dejar el plan bloqueado y no declarar compatibilidad completa.

## Validation Policy
Ejecutar desde la raíz, sin filtros en la suite: `composer validate --strict`, `composer prohibits php 8.4.0 --locked --tree`, `composer check-platform-reqs`, `composer install --dry-run --no-interaction` y `php artisan test`. Registrar código de salida, warnings, cambios de Composer y comandos omitidos.

## Validation
- `mise exec php@8.4.25 -- php -v` — exit 0; PHP 8.4.25.
- `mise exec php@8.4.25 -- composer validate --strict --no-interaction` — exit 0.
- `mise exec php@8.4.25 -- composer prohibits php 8.4.0 --locked --tree --no-interaction` — exit 0; no hay paquetes bloqueando PHP 8.4.0.
- `mise exec php@8.4.25 -- composer check-platform-reqs --no-interaction` — exit 0; requisitos y extensiones disponibles, incluido `pcov`.
- `mise exec php@8.4.25 -- composer install --dry-run --no-interaction --no-progress` — exit 0; no hay cambios de instalación.
- `mise exec php@8.4.25 -- php artisan test tests/Feature/InvoiceBillingTest.php` — exit 0; 6 passed, 31 assertions y 6 skipped por la conexión tenant sin base seleccionada.
- `mise exec php@8.4.25 -- php artisan test` — exit 2; 15 passed, 6 skipped y 16 failed por `SQLSTATE[3D000] ... No database selected (Connection: tenant)`; no hay evidencia de fallo específico de PHP 8.4.
- `git diff --check` — exit 0.
- `composer.json` y `composer.lock` no fueron modificados.
- No existen scripts `composer fix` ni `composer test`; no se ejecutaron. No se ejecutó un fixer porque no hubo cambios de Composer.

## Unresolved
La compatibilidad de Composer y el runtime PHP 8.4 queda verificada, pero el proyecto no está listo para declararse completamente validado: la suite completa requiere configurar una base de datos tenant/tenant actual. El warning de PHPUnit sobre el schema XML deprecated permanece; el warning ABI de `pcov` no aparece bajo PHP 8.4. T3 permanece bloqueada.
