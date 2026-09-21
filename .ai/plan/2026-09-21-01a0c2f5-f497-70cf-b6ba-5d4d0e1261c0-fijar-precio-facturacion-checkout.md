# Plan: fijar-precio-facturacion-checkout
- Status: partial
- Created: 2026-09-21
- Session ID: 01a0c2f5-f497-70cf-b6ba-5d4d0e1261c0
- Worktree: /Users/rubensilvarodriguez/dev/www/inscripciones.expansion.com

## TL;DR
Corregir la exportación de facturas para que una variación posterior del precio de `Product` no cambie el importe facturado respecto al importe cobrado en `Checkout`.

## Current Step
- Current: blocked - validación completa sin base de datos tenant
- Next: configurar una base de datos tenant de testing y repetir `php artisan test`
- Blockers: `SQLSTATE[3D000]: Invalid catalog name: 1046 No database selected`

## Goal
En campañas actuales de un solo producto, el importe facturado debe salir del importe histórico del checkout. Para el caso 500 € → cambio de producto a 700 €, el pago y la factura deben ser de 500 €.

## Spec / Contract
- `Checkout.amount` es la fuente de verdad del total cobrado.
- La exportación puede seguir usando `Product` para concepto, código y cantidad, pero no para el importe unitario.
- No se modifica el importe de checkouts existentes ni se añade una migración de snapshots: no hay campañas multiproducto activas y el total del checkout resuelve el caso actual.
- Los descuentos existentes deben seguir representándose mediante sus líneas de descuento; el importe de producto exportado debe reconstruir el bruto del checkout sumando los importes de `deals` cuando proceda.

## Tasks
- [x] T1: Cambiar la línea de producto de `InvoiceController::export()` para calcularla desde `Checkout.amount` y descuentos, dividida por cantidad.
- [x] T2: Añadir prueba/regresión o verificación focalizada para el cambio 500 → 700.
- [ ] T3: Ejecutar la validación completa del proyecto y revisar el diff.

## Risks / Stop Rules
- No existe histórico por línea para reconstruir exactamente checkouts multiproducto antiguos; el alcance actual los excluye por decisión del usuario.
- Si aparecen campañas multiproducto activas, detener y rediseñar con snapshots por línea antes de ampliar esta solución.

## Validation Policy
Ejecutar desde la raíz todos los comandos completos de test/fix/lint documentados por el proyecto. No existe `CHANGELOG.md` en la raíz.

## Validation
- `php artisan test --testsuite=Unit`: exit 0; 3 tests passed.
- `php -l app/Models/Checkout.php`: exit 0; warning externo de `pcov` por incompatibilidad de API, sin error de sintaxis.
- `php -l app/Http/Controllers/InvoiceController.php`: exit 0; mismo warning externo de `pcov`.
- `php -l tests/Unit/CheckoutTest.php`: exit 0; mismo warning externo de `pcov`.
- `git diff --check`: exit 0.
- `php artisan test`: exit 2; 3 tests passed y 16 tests fallaron porque la conexión `tenant` no tiene base de datos seleccionada (`SQLSTATE[3D000]`).
- No existe `composer fix`, `composer test` ni `CHANGELOG.md` en la raíz.

## Unresolved
La implementación queda no lista para cerrar hasta repetir la suite completa con una base de datos tenant de testing. No se modificaron archivos por un fixer.
