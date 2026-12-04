# Cobros QR: lo que ya está implementado

> Estado al **2026-11-30**. Implementado el **conector con Red Enlace + pagos QR + webhook + conciliación + panel admin de prueba** (fases 2 y 4 del [plan](plan.md)). **Probado contra el sandbox real de ATC**: login, generar, verificar y anular funcionan.
> Todavía faltan: clientes, suscripciones y facturas (fase 1), la API para los sistemas cliente (fase 3) y los avisos a los sistemas cliente (fase 5).

## 1. API de Red Enlace (lo que dice su documentación)

Fuentes oficiales:
- Especificación técnica: <https://openhub.redenlace.com.bo/es/products/apis-de-cobro-mediante-qr/cobro-por-qr-simple>
- Swagger: <https://openhub.redenlace.com.bo/es/products/apis-de-cobro-mediante-qr/cobro-por-qr-simple/swagger>. Es un Swagger 2.0 llamado `ATC.API.QR.SIMPLE.V2`, con `basePath: /qr/simple/v2` y 3 operaciones: `POST /generate`, `GET /verify/{numeroReferencia}` y `POST /cancel/{numeroReferencia}` (`numeroReferencia` es un string obligatorio en la ruta).
  - **Coincide** con las rutas que usa `EnlaceQrClient`.
  - **No define** esquemas de request ni de response, ni `securityDefinitions`: los campos salen de la especificación técnica.
  - El "Server" que muestra (`https://openhub.redenlace.com.bo/qr/simple/v2`) es la consola de prueba del portal, no la URL base de la integración.

| Tema | Dato |
|---|---|
| Ambientes | Sandbox `https://atcgwapitest.redenlace.com.bo/sandbox/`, Producción `https://api.redenlace.com.bo/` |
| Producción | ATC entrega las llaves **solo después** de aprobar las pruebas en sandbox y completar su checklist |
| Autenticación (3.1) | OAuth 2.0 client credentials: `POST oauth-client-credentials/access-token?grant_type=client_credentials`, con `Authorization: Basic base64(client_id:client_secret)`, `Content-Type: application/x-www-form-urlencoded` y **body vacío**. Responde **HTTP 201** con `access_token`, `token_type: "access_token"` y `expires_in: 3600` |
| Headers de las llamadas QR | `access_token: <token>`, `client_id: <client_id>`, `Content-Type: application/json` |
| Generar (3.2) | `POST qr/simple/v2/generate` con `glosa`, `moneda` (solo `BOB`), `monto` (2 decimales), `numeroReferencia` (**nuestro**), `vigencia` (segundos), `idEstablecimiento` (entero, lo da ATC), `nombreEstablecimiento`, `webhook{url,key,value}` |
| Respuesta de generar | `data.numeroReferencia` (**de ATC**, se usa para verificar y anular), `numeroReferenciaOriginante` (el nuestro, devuelto), `estado` (`PENDIENTE`), `fechaExpiracion` (sin zona horaria), `monto`, `moneda`, `qr` (PNG base64) |
| Verificar (4) | `GET qr/simple/v2/verify/{numeroReferencia ATC}` → `estado`, `importe`, `moneda`, `clienteOrigen{nombreCliente, numeroCuenta, ciNitCliente}`, `bancoOrigen{nombreBanco, fechaTransaccion, numeroOrdenAch, codigoBanco}` |
| Webhook / callback (4.2) | Enlace hace `POST` a la `url` que mandamos **en cada QR**, con el header `key: value` que elegimos. Cuerpo: `codigoRespuesta` (`SUCCESS`), `detalleRespuesta`, `numeroReferencia`, `monto`, `moneda`, `fechaHoraTransaccion`, `clienteOrigen{ciCliente, nombreCliente, numeroCuenta}`, `bancoOrigen{codigoBanco, nombreBanco, numeroOrdenAch}`. Hay que responder **HTTP 200**. La doc pide validar que la referencia y el importe coincidan |
| Anular (5) | `POST qr/simple/v2/cancel/{numeroReferencia ATC}`. Solo si está `PENDIENTE`; si no, error `ESTADO_INVALIDO` |
| Estados | `PENDIENTE`, `PAGADO`, `CANCELADO`, `EXPIRADO`, `ERROR` |
| Errores | `{ success: false, message, errors: [{ field, message, code }] }`. Códigos vistos: `TRANSACCION_NO_ENCONTRADA`, `ESTADO_INVALIDO`, `REFERENCIA_YA_EXISTE` (HTTP 409) |

### Las dos referencias

Cada QR tiene **dos** números. El campo se llama `numeroReferencia` en los dos lados, pero no es el mismo:

| | Quién lo pone | Columna | Ejemplo |
|---|---|---|---|
| `numeroReferencia` que **mandamos** a generate | Nosotros: `ENLACE_REFERENCE_PREFIX` + id del pago | `origin_reference` | `22` |
| `numeroReferencia` que **devuelve** generate | ATC (contador propio, compartido entre todos sus integradores) | `enlace_reference` | `11207462` |

En las respuestas, `numeroReferenciaOriginante` siempre es el nuestro y `numeroReferencia` siempre es el de ATC. Verify y cancel usan el de ATC.

### Indicaciones de ATC (2026-11-30)

El equipo de integraciones de ATC pidió:

1. **Exponer el webhook con una URL válida** (https pública). `localhost` no les sirve.
2. **No verificar mientras se espera el pago.** El flujo tiene que ser: **generar el QR → pagarlo → esperar la notificación del callback (webhook)**. Recién **si la notificación no llega**, consultar `verify`.

El sistema está adaptado a eso (ver § 2). Antes, el modal del panel consultaba `verify` cada pocos segundos y el webhook encolaba otra consulta: eso ya no existe.

### Lo que aprendimos probando el sandbox

| # | Tema | Resultado |
|---|---|---|
| 1 | Header del token: ¿`access_token` o `Authorization: Bearer`? | ✅ **`access_token`**. El login responde `token_type: "access_token"` y generate funcionó así. Sigue configurable con `ENLACE_TOKEN_HEADER` |
| 2 | `grant_type` en el login | Va **solo en la URL**, con body vacío. Si también va en el body, ATC responde `400 Invalid grant_type format` |
| 3 | Content-Type del login | Obligatorio aunque el body esté vacío: sin él, `415 Unsupported Media Type` |
| 4 | `REFERENCIA_YA_EXISTE` | El sandbox es **compartido**: referencias cortas (`1`, `23`, `100000`) ya las usó otro integrador. El sistema reintenta solo (hasta 2 veces) con `id + fecha/hora` en dígitos. Es seguro: con ese error ATC no crea ningún QR |
| 5 | Cuota del sandbox | **100 llamadas** por API. Pasado el límite: `429 Current billing (101.0) exceeds the maximum quota (100.0)`. Hay que pedirle a ATC que la reinicie. El login (OAuth) tiene cuota aparte |
| 6 | `idEstablecimiento` | Obligatorio en generate. **Lo entrega ATC**; la doc solo muestra `xxxxxx` |
| 7 | Webhook: `monto` (aviso) vs `importe` (verify) | Se aceptan los dos al comparar el monto pagado |
| 8 | ¿El webhook trae nuestra referencia o la de ATC? | Por la doc, la de ATC. Igual se buscan las dos |
| 9 | Zona horaria de las fechas | Se asume `America/La_Paz` (`ENLACE_TIMEZONE`) y se guardan en UTC |
| 11 | Nombre del header del callback (`webhook.key`) | **ATC solo acepta `x-api-key`, `api_key` o `basic`** (indicación de ATC, 2026-11-30). Usamos `x-api-key`. Con otro nombre (antes mandábamos `X-Webhook-Token`) **no llega el aviso** |
| 10 | ¿El webhook se reintenta si falla? | No está documentado. Por eso existe la conciliación |

## 2. Cómo funciona

Flujo pedido por ATC: **el webhook confirma el pago**. `verify` es solo el plan B.

```mermaid
sequenceDiagram
    autonumber
    participant A as Admin (panel)
    participant C as QrPaymentController
    participant S as QrPaymentService
    participant E as Red Enlace
    participant W as Webhook /webhooks/enlace
    participant R as Conciliación (cada 5 min)

    A->>C: POST /admin/cobros-qr (monto, glosa)
    C->>S: create()
    S->>S: guarda pago pending + secreto (hash)
    S->>E: token (Basic, en caché 59 min) y generate (webhook url + x-api-key)
    E-->>S: numeroReferencia ATC + QR
    C-->>A: modal con QR (el navegador lee /status cada 4 s: solo base de datos)
    Note over A,E: El cliente paga con la app de su banco
    E->>W: POST aviso (codigoRespuesta SUCCESS, monto, moneda…) + x-api-key
    W->>S: handleWebhook(): secreto OK, referencia OK, monto y moneda iguales
    S-->>S: paid (con bloqueo, una sola vez) + evento QrPaymentPaid
    W-->>E: HTTP 200
    Note over R,E: Plan B: solo si el aviso no llegó
    R->>E: verify(numeroReferencia ATC), una vez, cuando el QR ya venció
    E-->>R: PAGADO → paid · PENDIENTE/EXPIRADO → vencido
```

- **El webhook confirma.** Cuando llega un aviso con `codigoRespuesta: SUCCESS` (o `estado: PAGADO`), el pago se marca pagado **sin llamar a verify**, después de validar:
  - **el secreto** del header (distinto por cada QR);
  - **la referencia** (la de ATC o la nuestra);
  - **el monto y la moneda**: si no coinciden, el pago queda en `review` y no dispara `QrPaymentPaid`.
- **Un secreto por pago:** cada QR viaja con un secreto aleatorio de 48 caracteres en `webhook.value`; en la base se guarda solo su hash SHA-256. Un aviso con un secreto que no corresponde responde 401 y queda registrado como `webhook_rejected`.
- **Idempotente:** la confirmación usa `lockForUpdate`. Si el aviso llega dos veces, solo se procesa una y `QrPaymentPaid` se dispara una sola vez.
- **El panel no llama a Enlace mientras espera.** El modal pregunta cada 4 s a **nuestro** servidor (`/status`), que solo lee la base. Cuando llega el webhook, el modal pasa a "Pagado" solo.
- **Plan B — conciliación:** `qr-payments:reconcile`, cada 5 minutos, llama a `verify` **solo para los QR pendientes que ya vencieron sin aviso** (vencimiento + 2 min de margen, de las últimas 48 h). Cada QR se verifica una vez: queda pagado (el aviso se perdió) o vencido.
- **Botón ⟳ del panel:** consulta `verify` a mano. Usarlo solo si hace falta (cada llamada gasta cuota).
- **Registro de llamadas** (`/admin/cobros-qr/registro`, permiso `payments.logs`): cada llamada a Enlace (token, generate, verify, cancel) y cada aviso del webhook queda en `qr_payment_events` con **lo que se envió y lo que se respondió**, el código HTTP, el tiempo y quién la disparó. Los tokens, el `client_id` y el secreto del webhook se guardan enmascarados; la imagen del QR, resumida. Se filtra por pago (`?pago={uuid}`, botón 📜 de cada fila) o solo errores (`?errores=1`).
- **Sin reintento al generar**, salvo `REFERENCIA_YA_EXISTE` (ATC no creó el QR). `verify` reintenta 2 veces solo ante errores de red. Si ATC responde 401, se pide otro token y se reintenta una vez.

## 3. Archivos

Cada tipo de archivo va en su carpeta estándar de Laravel, dentro de una subcarpeta `CobrosQr`:

| Archivo | Qué hace |
|---|---|
| `app/Http/Controllers/CobrosQr/QrPaymentController.php` | Panel: listar, generar, `status` (JSON del modal, sin llamar a Enlace), consultar a mano y anular |
| `app/Http/Controllers/CobrosQr/EnlaceWebhookController.php` | Recibe el aviso de Enlace, lo procesa (`handleWebhook`) y lo registra (aviso recibido + nuestra respuesta) |
| `app/Http/Controllers/CobrosQr/QrPaymentLogController.php` | Pantalla de registro de llamadas (`/admin/cobros-qr/registro`) |
| `app/Models/CobrosQr/QrPayment.php` | Un QR generado. Se busca por `uuid`. `amount` en centavos |
| `app/Models/CobrosQr/QrPaymentEvent.php` | Registro: llamadas `token`, `generate`, `verify`, `cancel` y avisos `webhook`, `webhook_rejected` (con `request` y `response`); notas `reference_taken` y `error` |
| `app/Enums/CobrosQr/QrPaymentStatus.php` | `pending`, `paid`, `cancelled`, `expired`, `failed`, `review`, con su traducción desde Enlace |
| `app/Services/CobrosQr/QrPaymentService.php` | Toda la lógica: crear (con reintento por referencia tomada), procesar el webhook, verificar, confirmar, anular, URL del webhook |
| `app/Services/CobrosQr/Enlace/EnlaceQrClient.php` | Cliente HTTP de Enlace: token en caché, generate, verify, cancel. Registra cada intercambio enmascarado (`pullExchanges`) |
| `app/Services/CobrosQr/Enlace/EnlaceException.php` | Error de Enlace con sus `errors[]` |
| `app/Events/CobrosQr/QrPaymentPaid.php` | Se dispara al confirmar un pago. Ahí se van a enganchar las facturas y los avisos a los sistemas cliente |
| `app/Console/Commands/CobrosQr/ReconcileQrPayments.php` | `php artisan qr-payments:reconcile` (plan B: verifica los QR vencidos sin aviso) |
| `database/migrations/2026_11_30_000001_create_qr_payments_table.php` | Tablas `qr_payments` y `qr_payment_events` |
| `database/migrations/2026_11_30_000002_add_exchange_columns_to_qr_payment_events_table.php` | Columnas del registro: `endpoint`, `http_status`, `duration_ms`, `request`, `response`, `user_id` |
| `routes/cobros-qr.php` | Rutas `/admin/cobros-qr/*` (se incluye desde `web.php`) |
| `routes/webhooks.php` | `POST /webhooks/enlace`, fuera del grupo `web`: sin sesión ni CSRF (se carga en `bootstrap/app.php`) |
| `config/services.php` → `enlace` | Configuración, leída desde `ENLACE_*` ([ENTORNO.md](../../ENTORNO.md#8-red-enlace--cobro-por-qr)) |
| `resources/js/pages/admin/cobros-qr/Index.vue` | Vista del panel. Avisa si falta configurar o si el webhook no es una URL https pública |
| `resources/js/components/cobros-qr/QrPaymentDialog.vue` | Modal con el QR y la cuenta regresiva; lee `/status` cada 4 s |
| `resources/js/pages/admin/cobros-qr/Registro.vue` | Registro de llamadas: hora, resultado, pedido, pago, código, tiempo, quién; al expandir, lo enviado y lo recibido con botón Copiar |
| `resources/js/components/cobros-qr/status.ts` | Colores de cada estado |
| `resources/js/types/index.ts` | Tipos `QrPayment`, `QrPaymentStatus`, `QrPaymentLogEntry`, `EnlaceInfo`, `Paginated` |
| `tests/Feature/CobrosQr/CobrosQrTest.php` | 21 tests con `Http::fake` |
| `docs/integraciones/cobros-qr/postman/` | Colección de Postman para probar la API de Enlace a mano |

Cableado fuera de esas carpetas:
- binding de `EnlaceQrClient` en `AppServiceProvider`;
- tarea programada en `routes/console.php`;
- permisos en `RolesAndPermissionsSeeder`;
- item "Cobros QR" en `AppSidebar.vue`.

## 4. Rutas y permisos

| Método | Ruta | Permiso | Para qué |
|---|---|---|---|
| GET | `/admin/cobros-qr` | `payments.view` | Panel |
| POST | `/admin/cobros-qr` | `payments.create` (10/min) | Generar un QR |
| GET | `/admin/cobros-qr/registro` | `payments.logs` | Registro de llamadas (`?pago={uuid}`, `?errores=1`) |
| GET | `/admin/cobros-qr/{uuid}/status` | `payments.view` (60/min) | JSON del modal. Solo lee la base: **no llama a Enlace** |
| POST | `/admin/cobros-qr/{uuid}/refresh` | `payments.view` | Botón ⟳: consultar `verify` a mano |
| POST | `/admin/cobros-qr/{uuid}/cancel` | `payments.cancel` | Anular |
| POST | `/webhooks/enlace` | secreto por pago (120/min) | Aviso de pago de Enlace (confirma el pago) |

`super-admin` tiene los cuatro permisos (`payments.view`, `payments.create`, `payments.cancel`, `payments.logs`) y `admin` solo `payments.view`. El registro muestra datos del pagador (nombre, CI, cuenta), por eso tiene permiso propio. Después de actualizar el código, correr `php artisan db:seed --class=RolesAndPermissionsSeeder`.

## 5. Probar en sandbox (paso a paso)

1. **Credenciales en el `.env`** (nunca en el código ni en el chat). Detalle de cada variable en [ENTORNO.md](../../ENTORNO.md#8-red-enlace--cobro-por-qr):
   ```dotenv
   ENLACE_BASE_URL=https://atcgwapitest.redenlace.com.bo/sandbox
   ENLACE_CLIENT_ID=
   ENLACE_CLIENT_SECRET=
   ENLACE_ESTABLISHMENT_ID=     # idEstablecimiento que da ATC
   ENLACE_ESTABLISHMENT_NAME="<nombre registrado en ATC>"
   ENLACE_REFERENCE_PREFIX=sd-dev-  # evita REFERENCIA_YA_EXISTE en el sandbox compartido
   ```
2. Preparar la base y la configuración:
   ```bash
   php artisan migrate
   php artisan db:seed --class=RolesAndPermissionsSeeder
   php artisan config:clear
   ```
3. **Webhook con URL válida (lo exige ATC).** En local hace falta un túnel:
   ```bash
   cloudflared tunnel --url http://127.0.0.1:8000
   ```
   Poner la URL que imprime en `ENLACE_WEBHOOK_URL=https://xxxx.trycloudflare.com/webhooks/enlace` y correr `php artisan config:clear`. La URL viaja dentro de cada QR: los QR generados antes siguen con la URL vieja. Cerrar el túnel (`Ctrl+C`) al terminar. En producción se deja vacía (usa `APP_URL`, que debe ser https).
4. `composer run dev`: levanta servidor, cola, scheduler (conciliación) y Vite.
5. Entrar a **/admin/cobros-qr** → generar un QR de Bs 1 → pagarlo con la app del banco → el modal pasa a "Pagado" cuando llega el aviso.
6. Abrir **Registro QR** (o el botón 📜 del pago): tiene que haber un `webhook` y **ningún** `verify` para ese pago. Ahí se ve lo enviado y lo recibido en cada llamada. Si las llamadas QR dan 401, probar `ENLACE_TOKEN_HEADER=bearer`.
7. Cuidar la cuota: cada generate, verify o cancel gasta una llamada.
8. Cuando todo pase, pedir a ATC la revisión de pruebas y el checklist, y después las llaves de producción (`ENLACE_BASE_URL=https://api.redenlace.com.bo`).

## 6. Siguiente

| Fase | Qué falta |
|---|---|
| — | Probar el aviso real de ATC (pago en sandbox con el webhook expuesto) |
| 1 | Tablas `clients`, `subscriptions` e `invoices`, y la factura de cada mes. `QrPayment.payable` ya está preparado para apuntar a una factura |
| 3 | API `/api/v1/billing/*` con un token Sanctum por sistema cliente |
| 5 | Escuchar `QrPaymentPaid`: marcar la factura pagada, extender la suscripción y avisar al sistema cliente con un aviso firmado |

## 7. Probar la API de Red Enlace en Postman

Colección lista: [postman/RedEnlace-QR-Simple.postman_collection.json](postman/RedEnlace-QR-Simple.postman_collection.json). Importar en Postman, completar `client_id`, `client_secret` y `establishment_id` en las variables de la colección (solo *Current value*, nunca en el archivo), y correr en orden: Login (3.1) → Generar (3.2) → Verificar (4) → Cancelar (5). El login guarda el token y generar guarda la referencia de ATC solos.

- El login lleva `grant_type` **solo en la URL**, body vacío y `Content-Type: application/x-www-form-urlencoded`. Respuesta OK: HTTP 201.
- En generate, usar `"numeroReferencia": "{{$timestamp}}"` para que cada Send tenga una referencia nueva.
- La extensión de Postman para VS Code a veces muestra el body del Send anterior (el Status y el Size sí son del Send actual). Ver la respuesta real en **Postman Console** o usar Postman de escritorio.
- Cada Send gasta cuota del sandbox (100 llamadas).
