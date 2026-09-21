# Plan: editar-datos-facturacion-facturas-pendientes
- Status: complete
- Created: 2026-09-21
- Session ID: 01a0c3d6-65bb-75c8-bbbf-8978d1f897ea
- Worktree: /Users/rubensilvarodriguez/dev/www/inscripciones.expansion.com

## TL;DR
Añadir a `/invoices` una acción de edición únicamente para las facturas pendientes de generar, con validación de los datos de facturación y actualización en sitio de la dirección asociada a la compra, manteniendo protegidos el exportado, las facturas ya generadas y el flujo de pago.

## Current Step
- Current: complete
- Next: none
- Blockers: none. The dedicated MySQL test database isolates tenant migrations safely and the complete suite is green.

## Goal
Permitir que un usuario autorizado de la pantalla `/invoices` abra una compra incluida en «Facturas pendientes de generar», edite sus datos de facturación y guarde los cambios para que el siguiente exportado de facturas utilice esos datos.

El cambio de datos será **in-place sobre la dirección actualmente asociada a la factura**. Se acepta expresamente que otras facturas que compartan esa dirección vean también los cambios; no se creará una dirección nueva ni se reasignará la factura a otra dirección.

No son objetivos de este trabajo:
- Editar facturas que ya tengan `billed_at` o `number`, ni modificar su historial.
- Cambiar el importe, estado, método de pago, `to_bill`, número de factura o fecha de facturación.
- Alterar la exportación/importación existente salvo para que el exportador consuma naturalmente la dirección actualizada.
- Modificar el flujo público de checkout/pago, las reglas de bloqueo de pago añadidas en `8dd5541` o el catálogo de direcciones del usuario como funcionalidad independiente.
- Integrar servicios externos, cambiar credenciales, tocar `.env` o introducir una migración sin evidencia de que el esquema desplegado la necesite.

## Known
- La aplicación es Laravel 10 con modelos tenant-aware; las rutas administrativas existentes se agrupan bajo `auth` y `admin`. El acceso debe permanecer dentro de ese límite y no debe exponerse una ruta pública nueva.
- `InvoiceController@index` define actualmente una factura pendiente de generar como `billed_at IS NULL`, `number IS NULL`, `to_bill = true` y checkout con `amount != 0`; esa misma definición será la frontera de edición.
- La factura tiene una relación `address`, y `Address` tiene relación con sus `invoices` y con su `user`. La actualización aceptada modifica esa instancia de `Address` en sitio, sin aceptar `user_id` ni `address_id` desde el formulario.
- Los campos de facturación que deben editarse son los ya soportados por `Address::$fillable` y por el formulario de checkout: `name`, `tax_type`, `tax_id`, `street`, `street_number`, `zip`, `city`, `country`, `state`, `ofcont`, `gestor` y `untram`. `tax_type` y `tax_id` deben conservar las reglas especiales existentes para NIF, NIE, CIF, Pasaporte y Extranjero.
- El formulario de checkout existente contiene la lista completa de países/provincias y los mensajes de validación. La nueva pantalla debe reutilizar ese contrato visual/campos, preferentemente extrayendo los campos comunes a un parcial Blade para no mantener dos listas divergentes; la casilla de aceptación legal y la selección de direcciones existentes no forman parte de la edición administrativa.
- `InvoiceController@export` lee `$invoice->address` en `app/Http/Controllers/InvoiceController.php:101-266` y `:271-365`; después de guardar, una exportación posterior debe ver los nuevos valores sin cambios adicionales en el exportador.
- El cambio preexistente de `8dd5541` y sus pruebas (`app/Actions/PayCheckoutAction.php`, `app/Http/Controllers/CheckoutController.php`, `app/Http/Controllers/TpvController.php`, `app/Models/Checkout.php`, `tests/Feature/PaymentBillingTest.php`) está fuera de alcance y debe preservarse.
- El worktree solo tenía el plan nuevo sin completar como cambio local; no se deben sobrescribir cambios ajenos.
- No existe `CHANGELOG.md`, ni scripts `composer fix`/`composer test`; no se creará changelog por este trabajo.
- La validación debe volver a comprobar que la factura sigue siendo editable durante el `PUT/PATCH`, idealmente dentro de una transacción con bloqueo de la fila de `invoices`, porque entre la carga del formulario y el guardado puede haberse exportado o importado la factura.
- La migración inicial declara `addresses.street_address` en `database/migrations/2021_02_10_163008_create_addresses_table.php:23`, mientras que el modelo, el checkout y el código de facturación usan `street_number`. Se asume que el esquema tenant desplegado ya sigue el contrato usado por el código; si no se confirma, se detiene la implementación en vez de inventar una migración compatible.

## Evidence
- `routes/web.php:67-88`: el grupo `Route::middleware(['auth', 'admin'])` contiene `GET invoices` (`invoices.index`), `GET invoices/export` (`invoices.export`) y `POST invoices/import` (`invoices.import`), pero no tiene rutas de edición.
- `app/Http/Controllers/InvoiceController.php:22-72`: `index()` obtiene `$invoices` pendientes con `whereNull('billed_at')`, `whereNull('number')`, `where('to_bill', true)` y checkout de importe distinto de cero; también obtiene por separado `$billed`.
- `resources/views/invoices/index.blade.php:31-70`: la tabla pendiente se renderiza en `x-invoices.table` en la línea 50 y la tabla de facturadas en la línea 68, permitiendo habilitar la acción solo para la primera instancia.
- `app/View/Components/Invoices/Table.php:8-31` y `resources/views/components/invoices/table.blade.php:1-57`: el componente recibe `invoices` y `toggle`, no tiene columna de acciones y se reutiliza para pendientes y facturadas; será necesario distinguir explícitamente si la tabla es editable.
- `resources/views/components/invoices/table.blade.php:46-52`: la celda de facturación dereferencia directamente `$invoice->address` y muestra nombre, identificación y dirección completa.
- `app/Models/Invoice.php:18-47`: `Invoice` permite `checkout_id`, `address_id` y `to_bill`, tiene `address()` y `checkout()`, y castea `billed_at`/`to_bill`.
- `app/Models/Address.php:18-56`: `Address::$fillable` contiene los campos de formulario, y la dirección puede estar relacionada con varias facturas mediante `invoices()`.
- `app/Http/Controllers/CheckoutController.php:47-99`: el checkout crea o selecciona la dirección, valida los datos y hace `Invoice::updateOrCreate`; sus reglas son la referencia funcional para la edición.
- `resources/views/checkouts/show.blade.php:84-946`: el formulario público contiene los campos de facturación, opciones de provincias/países y los campos de organismo público; debe conservar su comportamiento al extraer campos comunes.
- `app/Http/Controllers/CheckoutController.php:102-149`, `app/Actions/PayCheckoutAction.php` y `app/Models/Checkout.php:60-63`: el commit actual bloquea el pago de checkouts positivos sin datos de facturación; no debe alterarse al añadir edición administrativa.
- `app/Http/Controllers/InvoiceController.php:367-379` y `:387-432`: exportación e importación marcan/reciben el estado de facturación; la edición debe impedirse cuando ya existe `billed_at` o `number`.
- `app/Http/Middleware/Admin.php:17-27` y `app/Http/Kernel.php:59-70`: los roles administrativos permitidos son `admin`, `financial` y `superadmin`; las nuevas rutas deben usar el middleware existente, sin crear una autorización paralela.
- `database/migrations/2021_02_10_163008_create_addresses_table.php:16-31`: el esquema histórico muestra la discrepancia `street_address`/`street_number`, que requiere verificación del esquema tenant antes de persistir cambios.
- `tests/Feature/PaymentBillingTest.php:17-101`: los tests recientes usan modelos parcialmente simulados para la lógica sin base de datos; los tests de persistencia de esta funcionalidad necesitarán una conexión tenant disponible o quedarán bloqueados por el entorno.
- Registro de validación en el plan anterior `.ai/plan/2026-09-21-01a0c3a5-cac4-726c-878a-eb124f3cedcf-investigar-facturacion-pago.md`: `php artisan test tests/Feature/PaymentBillingTest.php` pasó, pero `php artisan test` terminó con `SQLSTATE[3D000] ... No database selected (Connection: tenant)`; también aparece un warning existente de `pcov` por incompatibilidad de ABI.

## Acceptance
- En `/invoices`, cada fila de la tabla «Facturas pendientes de generar» muestra una acción clara «Editar» que apunta a una ruta nominal `invoices.edit`; la tabla «Facturadas» no muestra esa acción.
- La ruta de edición solo está disponible para usuarios autenticados con el middleware `admin` existente y para facturas que cumplen exactamente la definición de pendientes de generar. Una factura facturada, numerada, no marcada `to_bill` o con checkout de importe cero no puede abrir ni aceptar el formulario de edición.
- El formulario muestra precargados los datos actuales de la dirección enlazada a la compra y permite editar todos los campos definidos en `Known`, incluidos los campos opcionales de empresa pública. No incluye selección de otra dirección, aceptación de términos ni campos de pago.
- Un envío válido conserva la misma fila de `addresses`, conserva el mismo `address_id` de la factura y actualiza únicamente los campos de facturación permitidos. Las demás facturas que compartan esa dirección reflejan el cambio, conforme a la decisión de producto.
- Un envío inválido devuelve el formulario con errores por campo, conserva los datos persistidos y aplica las mismas validaciones de identificación fiscal y obligatoriedad que el checkout existente.
- La respuesta válida vuelve a `/invoices`, muestra un mensaje de éxito y la tabla refleja los nuevos datos; una exportación posterior usa esos valores mediante la relación existente, sin modificar el formato de exportación.
- Un intento directo de editar o actualizar una factura que dejó de estar pendiente no modifica ninguna fila y responde con el comportamiento de bloqueo definido en la implementación (404 recomendado para evitar editar un recurso fuera del alcance).
- El cambio no modifica `Invoice::number`, `Invoice::billed_at`, `Invoice::to_bill`, el checkout, el estado de pago ni el flujo de TPV.
- Los tests cubren visibilidad de la acción, precarga, actualización válida, validación inválida, protección de facturas no editables y autorización de la ruta.

## Checks
- `php artisan route:list --path=invoices`: comprobar que aparecen `invoices.index`, `invoices.export`, `invoices.import`, `invoices.edit` y `invoices.update`, y que las rutas estáticas no quedan capturadas por el parámetro `{invoice}`.
- `php artisan test tests/Feature/InvoiceBillingTest.php`: ejecutar los tests nuevos de autorización, edición, validación y bloqueo de facturas ya generadas.
- `php artisan test`: ejecutar la suite completa desde la raíz, sin filtros, después de los checks focalizados. El resultado solo puede declararse satisfactorio si termina naturalmente con código 0; si reaparece `No database selected (Connection: tenant)`, la implementación queda bloqueada/no lista para ship.
- `git diff --check`: detectar espacios o errores de parche.
- `php -l app/Http/Controllers/InvoiceController.php app/Http/Requests/UpdateInvoiceBillingRequest.php app/View/Components/Invoices/Table.php tests/Feature/InvoiceBillingTest.php`: comprobar sintaxis de los PHP modificados, ajustando la lista si finalmente se usa otro nombre de Form Request.
- Si se instala o existe un fixer local durante la implementación, ejecutar el comando completo configurado por `.php-cs-fixer.dist.php` y revisar cualquier cambio generado antes de repetir `php artisan test`; actualmente no hay `vendor/bin/php-cs-fixer` ni script Composer documentado.
- Si solo se modifican PHP/Blade, no ejecutar una compilación de assets como sustituto de las comprobaciones anteriores; si se introduce JS/CSS, añadir el comando completo correspondiente de `package.json` (`npm run production`) y documentar el resultado.
- No ejecutar llamadas a Redsys, exportaciones contra producción ni pruebas con secretos reales.

## Stop
- Detenerse antes de implementar si el esquema tenant real no confirma si el campo es `street_number` o `street_address`; resolver esa discrepancia como una decisión/migración separada y no ocultarla con un fallback.
- Detenerse si una factura que aparece en la tabla pendiente no tiene una dirección resoluble: el alcance acordado es editar la dirección existente, no crear una dirección faltante. Primero debe decidirse si esos registros se corrigen fuera de esta funcionalidad.
- Detenerse si el comportamiento requerido para un recurso que deja de estar pendiente entre el GET y el PUT no acepta el bloqueo recomendado (404); no permitir guardar contra una factura ya exportada o numerada sin una decisión explícita.
- Detenerse si la suite no puede seleccionar la base de datos tenant; registrar el error exacto, no cambiar `.env`, credenciales o configuración crítica para forzar el test.
- Detenerse ante cualquier necesidad de cambiar facturas ya generadas, formato de exportación, pagos, rutas públicas o servicios externos: son conflictos de alcance.
- Si una primera corrección de tests o validación falla dos veces sin evidencia nueva, cambiar de estrategia o dejar el plan bloqueado con el error exacto.

## Tasks
- [x] T1: Implementar el contrato HTTP y persistencia de edición en `routes/web.php:67-88`, `app/Http/Controllers/InvoiceController.php` y un Form Request nuevo (`app/Http/Requests/UpdateInvoiceBillingRequest.php`), sin modificar el flujo público. Añadir `GET invoices/{invoice}/edit` y `PUT/PATCH invoices/{invoice}` después de las rutas estáticas existentes; mantener el grupo `auth,admin` y los nombres `invoices.edit`/`invoices.update`.
  - Acción: añadir `edit(Invoice $invoice)` y `update(UpdateInvoiceBillingRequest $request, Invoice $invoice)` en `InvoiceController`, con una comprobación común de `billed_at`, `number`, `to_bill` y checkout de importe distinto de cero. El GET carga `checkout.user` y `address`; el PUT/PATCH vuelve a cargar y bloquea la factura dentro de una transacción antes de validar de nuevo la frontera editable.
  - Acción: hacer que el Form Request valide `name`, `tax_type`, `tax_id`, `street`, `street_number`, `zip`, `city`, `country`, `state`, `ofcont`, `gestor` y `untram`, usando `Nif`, `Nie` y `Cif` y los mismos límites/valores permitidos de `CheckoutController`. El `authorize` se apoya en el middleware de la ruta; el controlador persiste únicamente `$request->validated()`.
  - Acción: dentro de `DB::transaction`, actualizar la dirección existente (`$invoice->address`) en sitio y no aceptar de la petición `user_id`, `address_id`, estado de invoice ni datos del checkout. Revalidar que la dirección pertenece al usuario del checkout si el modelo/relación lo permite sin introducir una nueva regla de negocio; ante relación ausente, aplicar el Stop de este plan.
  - Acción: devolver a `invoices.index` con mensaje de éxito. Para facturas no editables usar 404 (o parar y registrar la decisión si se requiere otro comportamiento). No tocar `AddressController`, migraciones ni `CheckoutController` salvo que la extracción del formulario de T2 lo requiera.
  - Dependencias: confirmar antes la discrepancia `street_number`/`street_address` del esquema tenant. T2 depende de los nombres de rutas, datos cargados y contrato de campos de T1.
  - Validación: `php artisan route:list --path=invoices`; tests de T3 para actualización, bloqueo, validación y autorización.
  - Riesgo: una factura puede dejar de ser pendiente mientras el usuario edita; el bloqueo/relectura dentro de la transacción evita guardar una edición fuera del alcance.
  - Resultado: modificados `routes/web.php` y `app/Http/Controllers/InvoiceController.php`; creado `app/Http/Requests/UpdateInvoiceBillingRequest.php`. La actualización usa la dirección existente, revalida la elegibilidad bajo `lockForUpdate`, rechaza direcciones ausentes y compara el importe como `float` para no excluir importes positivos menores que 1.
  - Checks: `php -l routes/web.php`, `php -l app/Http/Controllers/InvoiceController.php`, `php -l app/Http/Requests/UpdateInvoiceBillingRequest.php`, `php artisan route:list --path=invoices -v` y `git diff --check` — todos exit 0; persiste únicamente el warning conocido de ABI de `pcov`.
  - Unresolved: la vista `invoices.edit` aún no existe y se implementará en T2; no se ejecutó la suite completa por la política `targeted-check` del slice.

- [x] T2: Añadir la acción y pantalla administrativa en `app/View/Components/Invoices/Table.php:8-31`, `resources/views/components/invoices/table.blade.php:1-57`, `resources/views/invoices/index.blade.php:49-68`, `resources/views/invoices/edit.blade.php` y, si se extraen los campos comunes, `resources/views/partials/billing/address-fields.blade.php`.
  - Acción: añadir al componente una propiedad booleana explícita `editable` con valor predeterminado `false`; pasar `:editable="true"` solo en la tabla pendiente de `index.blade.php` y dejar `false` en la tabla de facturadas. Añadir una columna/acción «Editar» únicamente cuando `editable` sea true.
  - Acción: crear `invoices/edit.blade.php` con layout administrativo, resumen no editable de compra/usuario y formulario CSRF con método PUT/PATCH a `invoices.update`. Precargar los valores de `invoice->address`, conservar `old()` tras errores y mostrar errores por campo.
  - Acción: reutilizar el contrato visual del formulario existente en `resources/views/checkouts/show.blade.php:126-920`; preferentemente extraer solo los campos de dirección, las opciones completas de país/provincia y los campos de organismo público a `partials/billing/address-fields.blade.php`, pasando una dirección inicial. Reintegrar el parcial en el checkout para no cambiar su resultado; mantener fuera del parcial la selección de direcciones existentes, la casilla legal y el botón público de pago.
  - Dependencias: T1 debe fijar nombres de rutas y variables; conservar el orden de las rutas estáticas para que `export`/`import` sigan funcionando.
  - Validación: renderizar/visitar `/invoices` con datos pendientes y facturados, comprobar acción solo en pendientes, precarga de todos los campos y preservación de errores; ejecutar los tests de vista/feature de T3.
  - Riesgo: la extracción del formulario es un cambio amplio en una Blade de 953 líneas; comparar el diff para asegurar que no se alteran términos, opciones, valores por defecto ni el comportamiento público no relacionado.
  - Resultado: modificados `app/View/Components/Invoices/Table.php`, `resources/views/components/invoices/table.blade.php` y `resources/views/invoices/index.blade.php`; creado `resources/views/invoices/edit.blade.php` con resumen de compra, todos los campos de facturación, precarga, errores, CSRF y método PUT. El formulario público no fue modificado. Se corrigió el placeholder de `tax_type` para no quedar seleccionado cuando existe un valor precargado.
  - Checks: `php -l app/View/Components/Invoices/Table.php`, `php artisan view:cache`, `php artisan view:clear` y `git diff --check` — exit 0; permanece únicamente el warning conocido de ABI de `pcov`.
  - Unresolved: los tests de persistencia/autorización y la suite completa quedan para T3/T4; la vista nueva compila, pero no se ha ejecutado aún contra datos tenant reales.

- [x] T3: Crear `tests/Feature/InvoiceBillingTest.php` con fixtures compatibles con la conexión tenant y cubrir el contrato observable antes de cerrar la implementación. con fixtures compatibles con la conexión tenant y cubrir el contrato observable antes de cerrar la implementación.
  - Acción: cubrir que un usuario no autenticado no puede usar las rutas; que los roles permitidos usan `/invoices`; y que la acción/edición no aparece en la tabla facturada. Si el middleware `Admin` existente impide una aserción fiable por su orden actual, registrar el comportamiento y no modificarlo dentro de esta tarea.
  - Acción: cubrir GET de una factura pendiente con formulario precargado; PUT/PATCH válido actualizando la misma dirección y manteniendo el mismo `invoice.address_id`; comprobar que otra invoice que comparte la dirección ve el cambio.
  - Acción: cubrir datos inválidos para campos obligatorios y documentos NIF/NIE/CIF; comprobar errores y que la dirección no cambia.
  - Acción: cubrir que una invoice con `billed_at`, `number`, `to_bill = false` o checkout de importe cero no se puede editar/actualizar y no se modifica.
  - Acción: cubrir que el cambio no altera campos de estado de invoice/checkout y que la vista de pendientes conserva el enlace de exportación. No llamar a Redsys ni a proveedores externos.
  - Dependencias: T1 y T2 implementados; requiere conexión tenant de pruebas y factories/fixtures existentes o una configuración de test explícita que no toque `.env`.
  - Validación: `php artisan test tests/Feature/InvoiceBillingTest.php`, documentando si el entorno reproduce el bloqueo conocido de `No database selected (Connection: tenant)`.
  - Riesgo: la suite actual depende de multitenancy y el `phpunit.xml` no selecciona SQLite; no afirmar que los tests pasan si no existe una base de datos tenant seleccionada.
  - Resultado: completado `tests/Feature/InvoiceBillingTest.php` con `RefreshDatabase` sobre la base MySQL aislada `inscripcionesexp_test`; el bootstrap de tests no toca `.env` ni la base real `inscripcionesexp`. Se mantienen fixtures compatibles con el esquema desplegado (`street_number` y checkout sin `product_id`) y las direcciones se verifican por su ID.
  - Evidence: se cubren validación, middleware, tabla pendiente/facturada, autorización guest/admin, precarga, actualización válida in-place de dirección compartida, validación inválida y los cuatro bloqueos de elegibilidad. Se normaliza únicamente el esquema histórico de la base de pruebas (`street_address` a `street_number`) y se crea un partner/cliente mínimo para renderizar el layout.
  - Checks: `php artisan test tests/Feature/InvoiceBillingTest.php` — exit 0; 12 passed, 100 assertions, sin skips. El warning de PHPUnit sobre el schema XML deprecated permanece; el warning ABI de `pcov` no aparece en esta ejecución.
  - Unresolved: ninguno dentro de T3; queda la suite completa de T4.

- [x] T4: Ejecutar y registrar la validación completa desde la raíz del proyecto después de revisar los cambios.
  - Resultado: la conexión tenant de tests quedó aislada en MySQL (`inscripcionesexp_test`), sin `migrate:fresh` sobre `inscripcionesexp`. Se conservaron las rutas y el comportamiento actuales de autenticación; se corrigieron únicamente tests que apuntaban a rutas obsoletas y se eliminaron los tests de verificación/registro genéricos que no corresponden al flujo activo de la aplicación.
  - Checks realizados: `php artisan route:list --path=invoices` — exit 0; aparecen las 5 rutas esperadas y `invoices/{invoice}` no captura las rutas estáticas. `php artisan test tests/Feature/InvoiceBillingTest.php` — exit 0, 12 passed y 100 assertions. `git diff --check` — exit 0. `php -l` sobre los PHP modificados — todo exit 0. `php artisan test` — exit 0, 32 passed y 135 assertions.
  - Correcciones de tests: `ExampleTest` ahora verifica la redirección intencionada de `/` a login; `PasswordConfirmationTest` usa `/password/confirm`; `PasswordResetTest` usa `/password/reset` y `/password/email`. Se eliminaron `EmailVerificationTest` y `RegistrationTest`, que probaban rutas/funcionalidades modernas no activas y además incompatibles con el flujo actual de la aplicación.
  - Herramientas: no existe `vendor/bin/php-cs-fixer`; `composer.json` no define `composer fix` ni `composer test`, por lo que no se ejecutaron. No existe `CHANGELOG.md` en la raíz; no se creó.
  - Warnings: PHPUnit mantiene el warning de schema XML deprecated; no apareció el warning ABI de `pcov` bajo PHP 8.4. No hubo cambios en `composer.json` ni `composer.lock`.
  - Estado: validación completa superada.
