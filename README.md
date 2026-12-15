<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400"></a></p>

<p align="center">
<a href="https://travis-ci.org/laravel/framework"><img src="https://travis-ci.org/laravel/framework.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Quality and Tests

This project includes composer scripts for static analysis, formatting, refactors, and tests:

```bash
composer lint       # Pint (check mode)
composer lint:fix   # Pint (auto-fix)
composer analyse    # PHPStan + Larastan
composer refactor   # Rector
composer test       # Laravel test suite
composer quality    # lint + analyse + test
```

For local tests, `phpunit.xml` uses SQLite in-memory and disables multitenancy switching with `MULTITENANCY_ENABLED=false`.

## API HTTP (v1)

La API usa la base `<origen-del-tenant>/api/v1`. Utiliza HTTPS y el dominio del tenant correspondiente; no mezcles credenciales ni identificadores entre tenants.

### Identificadores y credenciales

- Los identificadores de recursos expuestos por la API son **ULID de texto**, no IDs numéricos internos. Usa el campo `id` devuelto por el catálogo.
- Un ULID **no autoriza ninguna operación**. Tampoco sustituye la credencial de un QR.
- **Token de usuario (Sanctum):** se obtiene con `POST /login` y permite consultar catálogos y verificar entradas con los roles `admin`, `superadmin` o `staff`.
- **Token de inscripción de campaña:** lo genera o renueva un superadmin en el backoffice. Se muestra una sola vez y se almacena su hash. Solo sirve para `POST /registration` y para los productos de esa campaña; renovarlo invalida inmediatamente el anterior.
- Ambos tokens se envían como `Authorization: Bearer <token>`, pero **no son intercambiables**. Mantén el token de campaña en un backend de confianza, no en JavaScript público, repositorios ni logs.

En los ejemplos, configura `API_BASE` con la base del tenant. `USER_TOKEN`, `CAMPAIGN_TOKEN` y `QR_CREDENTIAL` representan secretos y no deben guardarse en el historial del terminal.

```bash
API_BASE='<origen-del-tenant>/api/v1'
```

Envía `Accept: application/json` y, para cuerpos JSON, `Content-Type: application/json`. Los ejemplos usan identificadores ficticios.

### Endpoints

Las rutas de esta tabla son relativas a la base `/api/v1`.

| Método | Ruta | Autenticación | Resultado correcto |
| --- | --- | --- | --- |
| `POST` | `/login` | Email y contraseña; cabeceras de origen obligatorias | `200`, estado y token de usuario |
| `POST` | `/logout` | Token de usuario | `200`, confirmación de cierre |
| `GET` | `/campaigns` | Token de usuario; `admin`, `superadmin` o `staff` | `200`, objeto con `data` |
| `GET` | `/products` | Token de usuario; `admin`, `superadmin` o `staff` | `200`, array de productos |
| `POST` | `/registration` | Token de campaña; cabeceras de origen obligatorias | `200`, **cuerpo vacío** |
| `POST` | `/verify/{uniqueId}` | Token de usuario; `admin`, `superadmin` o `staff` | `200`, cadena JSON `"OK"` |

No hay endpoints públicos de alta independiente de usuarios, consulta de perfiles o listado de inscripciones. `/register`, `/trackit/registration` y la consulta individual `/products/{id}` no están disponibles.

### Iniciar y cerrar sesión

`POST /login` requiere `email` y `password`. Las cuentas `customer` no pueden iniciar sesión. Para usar los catálogos y la verificación, utiliza uno de los roles indicados en la tabla.

Se exige un `User-Agent` no vacío y un `Referer` cuyo origen HTTPS coincida con uno de estos dominios, en el puerto 443:

- `trackit.expomark.es`
- `trackit.metech.es`
- `trackit-2.pages.dev`
- `trackit-unified.metech.workers.dev`

El path del `Referer` puede variar. No se admiten otros subdominios, esquemas ni puertos; `Origin` no sustituye a `Referer`.

```bash
curl --request POST "$API_BASE/login" \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header 'User-Agent: Trackit' \
  --header 'Referer: https://trackit.expomark.es/login' \
  --data '{"email":"operador@example.test","password":"<contraseña>"}'
```

```json
{
  "status": "OK",
  "access_token": "<token-de-usuario>"
}
```

Cada login correcto **revoca todos los tokens anteriores del usuario**. No devuelve su perfil ni sus inscripciones. Las credenciales incorrectas producen `422` con un error en `email`; las cabeceras de origen no permitidas producen `403`.

```bash
curl --request POST "$API_BASE/logout" \
  --header 'Accept: application/json' \
  --header "Authorization: Bearer $USER_TOKEN"
```

El logout revoca solo el token utilizado y responde `{"message":"User logged out successfully"}`.

### Catálogo de campañas

```bash
curl "$API_BASE/campaigns" \
  --header 'Accept: application/json' \
  --header "Authorization: Bearer $USER_TOKEN"
```

```json
{
  "data": [
    {
      "id": "01arz3ndektsv4rrffq69g5fav",
      "name": "Evento de ejemplo",
      "image": null,
      "url": "https://evento.example"
    }
  ]
}
```

Incluye campañas con al menos un producto cuya `end_date` sea igual o posterior al momento de la consulta, aunque el producto esté inactivo. No expone IDs internos, credenciales ni el contador de códigos de pago.

### Catálogo de productos

`GET /products` admite estos filtros opcionales:

| Parámetro | Valor |
| --- | --- |
| `campaign_id` | ULID de la campaña, obtenido de `campaigns.data[].id` |
| `mode` | `online` o `presencial` |

```bash
curl --get "$API_BASE/products" \
  --header 'Accept: application/json' \
  --header "Authorization: Bearer $USER_TOKEN" \
  --data-urlencode 'campaign_id=01arz3ndektsv4rrffq69g5fav' \
  --data-urlencode 'mode=presencial'
```

```json
[
  {
    "id": "01arz3ndektsv4rrffq69g5faw",
    "campaign_id": "01arz3ndektsv4rrffq69g5fav",
    "product_id": "EVENTO-2027",
    "name": "Evento de ejemplo",
    "description": "Descripción del evento",
    "price": 100,
    "mode": "presencial",
    "place": "Madrid",
    "status": "active",
    "start_date": "2027-06-10 09:00:00",
    "end_date": "2027-06-10 18:00:00",
    "url": "https://evento.example"
  }
]
```

La respuesta es un array sin envoltorio `data` ni paginación, ordenado por `start_date` ascendente. Las fechas se expresan como `Y-m-d H:i:s` en la zona horaria configurada en la aplicación.

Solo se incluyen productos no finalizados, tanto `active` como `inactive`. `inactive` impide nuevas inscripciones por API, pero no oculta el producto ni impide verificar entradas existentes. No se devuelven recuentos de inscripciones.

**Importante:** `products[].id` es el ULID que debes enviar al inscribir o verificar. El campo `products[].product_id` del catálogo es un **código comercial**, no ese identificador.

### Crear inscripciones

`POST /registration` exige el token de la campaña, un `User-Agent` no vacío y un `Referer` cuyo **esquema, host y puerto** coincidan con la `url` de **todos** los productos solicitados. El path puede variar. Son controles adicionales: las cabeceras no sustituyen al token secreto.

| Campo | Obligatorio | Formato |
| --- | --- | --- |
| `name`, `last_name` | Sí | Texto, hasta 255 caracteres cada uno |
| `email` | Sí | Email válido |
| `products` | Sí | Array no vacío de ULID de productos; todos de la campaña autorizada |
| `tax_id`, `phone`, `company`, `position` | No | Texto, hasta 255 caracteres cada uno |
| `advertising` | No | Booleano |
| `data` | No | Array de datos de usuario; se combina con los existentes sin duplicados |
| `promo` | No | Texto |
| `type` | No | Texto, hasta 255 caracteres; por defecto `asistente` |
| `metadata` | No | Array u objeto JSON de metadatos de inscripción |

Los campos opcionales admiten `null`. No se envían `user_id`, contraseña ni importes: el servidor resuelve al usuario por email y calcula la compra a partir de los productos.

```bash
curl --request POST "$API_BASE/registration" \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header "Authorization: Bearer $CAMPAIGN_TOKEN" \
  --header 'User-Agent: Backend de inscripciones' \
  --header 'Referer: https://evento.example/inscripcion' \
  --data '{"name":"Ana","last_name":"García","email":"ana@example.test","products":["01arz3ndektsv4rrffq69g5faw"],"advertising":false}'
```

El ejemplo supone que el producto tiene `url=https://evento.example`. Sustituye tanto el ULID como el origen por los valores reales.

- Se crean clientes sin contraseña y se actualizan los datos de clientes existentes; los perfiles `staff` existentes no se modifican.
- Los productos deben existir, estar activos y no haber finalizado. Se aplica el máximo de inscripciones por usuario configurado en cada producto; repetir un ULID en `products` solicita varias unidades y también consume ese máximo.
- Una petición con productos de otra campaña o con origen no coincidente se rechaza con `403`. Un token de campaña ausente o inválido produce `401`.
- La operación es transaccional: un fallo no deja compras o inscripciones parciales.
- El éxito devuelve **HTTP 200 con cuerpo vacío**, no `204`, ni un objeto JSON, ni datos de usuario, compra o QR. No intentes ejecutar `response.json()` sobre esa respuesta.
- No es una operación idempotente: repetir una petición correcta puede crear otra compra si los límites del producto lo permiten. No reintentes a ciegas tras un timeout.

### Verificar entradas o compras

`uniqueId` es la **credencial secreta del QR**: el `unique_id` de una inscripción o el `token` de una compra. No es el ULID del recurso ni el token Bearer de autenticación.

En el cuerpo se exige al menos uno de estos ámbitos:

| Campo | Significado |
| --- | --- |
| `product_id` | ULID de un producto; verifica una inscripción coincidente |
| `campaign_id` | ULID de una campaña; verifica las inscripciones completadas de esa campaña vinculadas a la compra |
| `allow-duplicates` | Booleano opcional, por defecto `false`; permite repetir una verificación |

Envía un único ámbito. Si se envían ambos, se validan ambos y **prevalece `campaign_id`**.

```bash
curl --request POST "$API_BASE/verify/$QR_CREDENTIAL" \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --header "Authorization: Bearer $USER_TOKEN" \
  --data '{"campaign_id":"01arz3ndektsv4rrffq69g5fav","allow-duplicates":false}'
```

```json
"OK"
```

- Por campaña se consideran las inscripciones `paid` o `verified` de la compra, **solo de la campaña solicitada**. Las de otras campañas no se modifican. Si no queda ninguna pendiente de verificar, se rechaza el acceso duplicado salvo que se permita expresamente.
- Por producto se verifica una inscripción coincidente; un QR de compra no implica verificar todas sus unidades. Una inscripción ya `verified` se rechaza salvo que `allow-duplicates` sea `true`.
- El estado de la compra pasa a `verified` cuando todas sus inscripciones están verificadas.
- Credenciales desconocidas, recursos inexistentes y verificaciones duplicadas producen `422`. Los errores de credencial o duplicidad se indican en `errors.unique_id`.
- El éxito devuelve únicamente la cadena JSON `"OK"`, sin información personal ni detalles de la inscripción.

### Errores y límites de uso

Los errores de validación devuelven `422` con `message` y un mapa `errors`. Las claves pueden incluir índices, por ejemplo `products.0`:

```json
{
  "message": "El identificador de producto debe ser un ULID válido.",
  "errors": {
    "products.0": ["El identificador de producto debe ser un ULID válido."]
  }
}
```

| Estado | Significado / cuerpo |
| --- | --- |
| `401` | Falta autenticación válida o el rol no permite la operación; objeto con `message` |
| `403` | Origen no permitido o productos ajenos a la campaña autorizada; objeto con `message` |
| `404` | Ruta o recurso no encontrado; objeto con `message` |
| `422` | Validación o regla de negocio incumplida; `message` y `errors` |
| `429` | Límite excedido; cadena JSON `"KO"` y cabecera `Retry-After` en segundos |
| `503` | Servicio temporalmente no disponible; cadena JSON `"KO"` |
| Otros `5xx` | Error interno; mensaje genérico, sin excepciones ni trazas |

Límites actuales:

- **API general:** 30 peticiones/minuto por usuario autenticado o, sin usuario, por IP; la cuota se comparte entre endpoints generales.
- **Verificación autenticada:** cuota independiente de 600 peticiones/minuto por token y host, sin consumir la cuota general ni agrupar dispositivos por IP.
- **Inscripción:** además del límite general, 15 peticiones/minuto por IP. Superarlo provoca un bloqueo de esa IP durante 15 minutos. Respeta `Retry-After`; también cuentan intentos fallidos que alcancen este control.
- **Correo originado desde la API:** presupuesto compartido entre tenants de 20 intentos/minuto y 100/hora. Un correo bloqueado no deshace una inscripción correcta ni se reenvía automáticamente; recibir `200` no garantiza su entrega.

### Compatibilidad de identificadores

Este contrato requiere la migración `2026_12_15_115936_add_public_ids_and_rotate_public_access_credentials.php`. Añade y rellena los ULID sin cambiar las claves internas, y rota las credenciales de compras e inscripciones: **los enlaces y QR antiguos dejan de funcionar**. No hay compatibilidad con IDs numéricos en la API. Los tokens Sanctum y los tokens de inscripción de campaña no se convierten en ULID ni se rotan con esa migración.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains over 1500 video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the Laravel [Patreon page](https://patreon.com/taylorotwell).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Cubet Techno Labs](https://cubettech.com)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[Many](https://www.many.co.uk)**
- **[Webdock, Fast VPS Hosting](https://www.webdock.io/en)**
- **[DevSquad](https://devsquad.com)**
- **[Curotec](https://www.curotec.com/)**
- **[OP.GG](https://op.gg)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
