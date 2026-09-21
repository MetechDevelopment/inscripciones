# Plan: investigar-facturacion-pago
- Status: pending
- Created: 2026-09-21
- Session ID: 01a0c3a5-cac4-726c-878a-eb124f3cedcf
- Worktree: /Users/rubensilvarodriguez/dev/www/inscripciones.expansion.com

## TL;DR
Investigar y bloquear el pago de checkouts con importe positivo sin datos de facturación, cubriendo el checkout público, el callback TPV y las transiciones internas.

## Current Step
- Current: T4 — implementar el bloqueo acordado y sus regresiones
- Next: resolver la conexión tenant de pruebas, repetir la suite completa y cerrar el hallazgo
- Blockers: suite completa bloqueada por `No database selected (Connection: tenant)`

## Goal
Determinar con evidencia de código si existe una vía para marcar un pedido como pagado sin una dirección/datos de facturación válidos, distinguiendo validaciones de interfaz, backend y callbacks del proveedor.

## Spec / Contract
- Un checkout con importe mayor que 0 no puede quedar completado bajo ninguna circunstancia si faltan los datos de facturación obligatorios.
- Invitaciones, inscripciones gratuitas y descuentos del 100% quedan fuera de este bloqueo.
- La garantía debe existir en el servidor y cubrir checkout normal, reintentos, callbacks/webhooks y cualquier endpoint alternativo.
- Preservar cambios preexistentes; no tocar secretos ni servicios externos.

## Tasks
- [x] T1: inventariar rutas, controladores, modelos, estados, vistas y JS relacionados con checkout, invoice/facturación y Redsys.
- [x] T2: trazar entradas de datos de facturación hasta la decisión final de pago y detectar bypasses.
- [x] T3: validar la hipótesis con tests/fixtures locales o documentar el bloqueo.
- [x] T4: presentar hallazgo y, si procede, implementar una corrección mínima con regresión.

## Implementation
- `Checkout::hasBillingData()` identifica una factura con dirección asociada.
- `CheckoutController@payment` y `@purchase` redirigen al formulario de facturación e impiden iniciar el pago de checkouts con importe positivo sin facturación.
- `TpvController@notify` no aplica `pay` si Redsys responde correctamente pero falta facturación, y deja trazabilidad en log.
- `PayCheckoutAction::before` impone la misma regla para callbacks y caminos internos que llamen a `apply('pay')`.
- `tests/Feature/PaymentBillingTest.php` cubre facturación presente/ausente, gratuidad, pantalla, inicio de pago, callback TPV y transición de estado.

## Evidence gathered
- `routes/web.php:44-59` expone sin middleware de autenticación las rutas de checkout, inicio de compra y callbacks TPV.
- `app/Http/Controllers/CheckoutController.php:47-99` es el único flujo que crea/actualiza `Invoice`; la dirección nueva se valida y se asocia en el POST de checkout.
- `app/Http/Controllers/CheckoutController.php:102-130` permite abrir la pantalla de pago y lanzar `gateway()` sin comprobar `$checkout->invoice`.
- `app/Http/Controllers/TpvController.php:11-27` aplica `pay` tras una respuesta Redsys exitosa sin comprobar que exista invoice/dirección.
- `app/Actions/PayCheckoutAction.php:13-19` trata la invoice como opcional: solo activa `to_bill` si existe (`&& $checkout->invoice`), pero siempre marca `paid_at` y actualiza registros.
- `config/state-machine.php:45-50` permite `pay` desde `new`, `processing`, `pending`, `denied` y `paid`, sin una condición de facturación.
- `resources/views/checkouts/payment.blade.php:84-113` contiene enlaces directos a compra por tarjeta/transferencia; la exigencia de datos está solo en la pantalla/formulario anterior.
- Además, los caminos internos de descuento al 100% y acciones administrativas pueden aplicar `pay` fuera del formulario de facturación (`app/Models/Discount.php:121-140`, `app/Http/Controllers/RegistrationController.php:150-160`, `app/Http/Livewire/Registration/Table.php:128-136`). Su tratamiento debe distinguir pago real, invitación/gratuidad y facturación obligatoria.

## Risks / Stop Rules
- No probar contra Redsys, producción ni cuentas reales.
- No exponer valores de `.env` ni credenciales.
- Si la evidencia depende de configuración externa no presente en el repositorio, dejarlo como pendiente de validación explícita.

## Validation Policy
Durante investigación: usar búsquedas estructurales, lectura de código y tests locales existentes. Si se implementa, ejecutar el fixer y test suite completos documentados por el proyecto.

## Validation
- `php artisan test tests/Feature/PaymentBillingTest.php` — exit 0; 6 tests y 15 assertions pasan, incluyendo la redirección al formulario de facturación.
- `php -l` sobre los 5 archivos modificados — exit 0; sin errores de sintaxis.
- `git diff --check` — exit 0.
- `php artisan test` — exit 2; 9 pasan y 16 fallan por el entorno de base de datos: `SQLSTATE[3D000] ... No database selected (Connection: tenant)`. El fallo es previo/externo a estas pruebas; `PaymentBillingTest` sí pasa dentro de la suite (19 assertions totales).
- No existe script `composer fix`/`composer test` ni `CHANGELOG.md` en el proyecto; no se ejecutó fixer ni se creó changelog.
- Los comandos PHP muestran además el warning existente de `pcov` por incompatibilidad de ABI.


## Unresolved
- La validación completa sigue bloqueada por la conexión tenant sin base de datos seleccionada; no está listo para ship hasta resolver ese entorno y repetir `php artisan test`.
- La regla acordada aplica solo a checkouts con importe mayor que 0; invitaciones, gratuitos y descuentos del 100% quedan fuera.
- La validación del propietario de una dirección existente seleccionada por `address_id` queda como asunto separado; no se amplió el alcance.
