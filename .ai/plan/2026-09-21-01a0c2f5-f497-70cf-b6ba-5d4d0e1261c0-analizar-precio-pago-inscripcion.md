# Plan: analizar-precio-pago-inscripcion
- Status: complete
- Created: 2026-09-21
- Session ID: 01a0c2f5-f497-70cf-b6ba-5d4d0e1261c0
- Worktree: /Users/rubensilvarodriguez/dev/www/inscripciones.expansion.com

## TL;DR
Analizar el importe efectivo de un checkout cuando el producto requiere aceptación (`first_action = null`) y su precio cambia antes del pago.

## Current Step
- Current: done
- Next: none
- Blockers: none

## Goal
Determinar, sin modificar código, si el caso 500 € al inscribirse → aceptación → producto actualizado a 700 € cobra 500 € o 700 €.

## Spec / Contract
- El importe cobrable debe seguir el estado persistido del checkout.
- La aceptación cambia estado/notifica, pero no debe confundirse con una recotización del producto.

## Tasks
- [x] T1: Trazar creación del checkout, aceptación, navegación de pago y llamada a la pasarela.
- [x] T2: Trazar si la facturación obtiene importe/precio desde `Product` o desde `Checkout`.

## Findings
- `app/Http/Controllers/Api/RegistrationController.php`: crea el checkout, suma `Product::$price` y persiste ese total en `checkouts.amount`; con `first_action = null` deja el checkout en `new` y envía la notificación de solicitud creada.
- `app/Http/Livewire/Registration/Table.php` y `app/Actions/AcceptCheckoutAction.php`: la aceptación aplica la transición y actualiza estados/notifica, pero no recalcula `amount`.
- `app/Http/Controllers/CheckoutController.php`, `app/Models/Checkout.php` y las vistas de pago: muestran y envían a Redsys `checkout->amount`, no `product->price`.
- `app/Models/Checkout.php::initialAmount()` es dinámico, pero solo participa en descuentos; la aceptación no lo invoca.
- Por tanto, en la hipótesis el importe persistido y cobrado es 500 €. El cambio a 700 € solo afecta nuevas inscripciones, salvo que una operación posterior de descuentos recalcule expresamente el checkout.
- La factura se crea vinculada al checkout en `app/Http/Controllers/CheckoutController.php`, pero `Invoice` no almacena un importe propio.
- La elegibilidad para facturar y el importe mostrado en la pantalla de facturación usan `checkout.amount`; `PayCheckoutAction` marca `invoice.to_bill = true` cuando el checkout se paga.
- Al exportar, `app/Http/Controllers/InvoiceController.php` toma `checkout->products()` y calcula cada línea con el `product->price` actual (`abs($product->price) / 1.21`), multiplicado por la cantidad del checkout. El precio no sale de `checkout.amount`.
- En la hipótesis, si el producto pasa de 500 € a 700 € antes de exportar la factura, el checkout seguirá mostrando/pagando 500 €, pero el fichero de facturación generará una línea de 700 € brutos (578,51 € de base al 21 % de IVA), produciendo una discrepancia de 200 €.

## Risks / Stop Rules
- No se inspeccionaron datos de producción ni secretos.
- Si el checkout se modifica manualmente o se aplica un descuento después del cambio de precio, el importe puede cambiar por esa operación explícita.

## Validation Policy
Revisión de código de solo lectura; no requiere ejecutar la suite.

## Validation
- `git status --short --branch`: solo muestra el plan nuevo de la sesión.
- No se ejecutaron tests ni comandos de lint/fix porque no hubo implementación.

## Unresolved
- Ninguno para el caso planteado.
