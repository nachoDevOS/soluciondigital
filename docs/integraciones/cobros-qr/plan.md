# Plan: central de cobros QR (Red Enlace)

> Estado: **en curso**. Ya están el conector de Red Enlace, los pagos QR, el webhook y la conciliación (fases 2 y 4), probados contra el sandbox real de ATC: ver [implementacion.md](implementacion.md). Versión 2026-11-30.
> **Documentación oficial de Red Enlace:** <https://openhub.redenlace.com.bo/es/products/apis-de-cobro-mediante-qr/cobro-por-qr-simple>. Los campos y endpoints de Enlace de este plan salen de ahí; el detalle está en [implementacion.md § 1](implementacion.md#1-api-de-red-enlace-lo-que-dice-su-documentación).
> Los JSON del sistema cliente (pasos 1, 2, 6, 7, 13 y 14) son **nuestra propuesta** de API, con datos de ejemplo.
> Versión visual con diagramas interactivos: [index.html](index.html) en esta misma carpeta (abrir en el navegador).
> Documentación del sistema actual: [SISTEMA.md](../../SISTEMA.md).

## Resumen

> **Sistema cliente:** cada sistema que Solución Digital alquila por mensualidad (por ejemplo, Capresi). En este documento todos se tratan igual.

Solución Digital pasa a ser la **central de cobros** de todos los sistemas que alquila por mensualidad (los sistemas cliente):

- La central es **el único sistema conectado a Red Enlace**. Las credenciales viven solo en su `.env`.
- Los sistemas cliente **piden el QR de su mensualidad por API** a la central, lo muestran y reciben un aviso cuando se pagó.
- **El monto lo fija la central** según la factura del cliente. El sistema cliente nunca lo manda.
- **El pago se confirma con el aviso de Enlace (webhook)**, validando el secreto de ese pago, la referencia, el monto y la moneda. Por pedido de ATC, **no se consulta `verify` mientras se espera el pago**: solo si el aviso no llega (cuando el QR vence).

## Estado de implementación

| Paso | Qué | Estado |
|---|---|---|
| 1, 2, 6 | El sistema cliente pide el QR por API | ⏳ Pendiente (fase 3) |
| 3 | Fijar el monto y crear el pago | 🟡 Parcial: se crea el pago `pending` desde el panel; la factura llega en la fase 1 |
| 4, 5 | Crear el QR en Red Enlace | ✅ Hecho (`EnlaceQrClient::generate`) |
| 7 | Mostrar el QR y consultar el estado | 🟡 Parcial: modal del panel `/admin/cobros-qr` listo; falta en el sistema cliente (fase 6) |
| 8, 9 | La persona paga desde su banco | Externo |
| 10, 11 | Webhook: recibir y validar el aviso | ✅ Hecho (`/webhooks/enlace` → `QrPaymentService::handleWebhook`). Falta probar con un aviso real de ATC (webhook expuesto con URL https pública) |
| 12 | Marcar pagado | 🟡 Parcial: el pago pasa a `paid` y se dispara `QrPaymentPaid`; la factura y la suscripción llegan en las fases 1 y 5 |
| 13, 14 | Avisar al sistema cliente | ⏳ Pendiente (fases 5 y 6) |
| — | Plan B: `verify` solo para QR vencidos sin aviso, cada 5 minutos | ✅ Hecho (`qr-payments:reconcile`) |

## Índice

1. [Mapa de sistemas](#1-mapa-de-sistemas)
2. [Flujo interno de la central](#2-flujo-interno-de-la-central)
3. [Secuencia de un pago (14 pasos)](#3-secuencia-de-un-pago-14-pasos)
4. [Paso a paso detallado](#4-paso-a-paso-detallado)
5. [Casos especiales](#5-casos-especiales)
6. [Endpoints](#6-endpoints)
7. [Tablas nuevas](#7-tablas-nuevas)
8. [Reglas que no se negocian](#8-reglas-que-no-se-negocian)
9. [Fases de construcción](#9-fases-de-construcción)
10. [Preguntas abiertas](#10-preguntas-abiertas)

> Los diagramas están en Mermaid. GitHub los dibuja solo; en VS Code hace falta la extensión *Markdown Preview Mermaid Support*.

---

## 1. Mapa de sistemas

```mermaid
flowchart LR
    subgraph Clientes["Sistemas cliente (pagan mensualidad)"]
        CAP[Sistema cliente A<br/>ej. veterinaria]
        SB[Sistema cliente B]
        SC[Sistema cliente C …]
    end

    subgraph SD["Central de cobros (Solución Digital)"]
        API["API /api/v1/billing<br/>token por sistema (Sanctum)"]
        FAC["Suscripciones y facturas<br/>genera la factura de cada mes"]
        SQR["Servicio de pagos QR<br/>habla con Enlace, guarda cada intento"]
        WH["Webhook /webhooks/enlace<br/>recibe el aviso y lo verifica"]
        AV["Avisos a clientes<br/>payment.confirmed firmado"]
        ADM["Panel admin<br/>clientes, planes, pagos, morosos"]
        CRON["Tarea programada<br/>concilia pendientes y vence QR"]
    end

    ENL[Red Enlace<br/>API de cobro QR]
    BAN[App del banco<br/>de quien paga]

    CAP -- "1 pide QR" --> API
    API -. "3 recibe QR" .-> CAP
    SQR -- "2 crea QR" --> ENL
    BAN == "4 paga" ==> ENL
    ENL == "5 avisa" ==> WH
    AV == "6 confirma pago" ==> CAP
    CRON -. consulta pendientes .-> SQR
```

Enlace nunca habla directo con el sistema cliente. Las líneas dobles son el camino del dinero y sus avisos.

---

## 2. Flujo interno de la central

Qué módulo de la central hace qué, y en qué orden. Hay dos recorridos: pedir el QR y confirmar el pago. Entre ambos, la persona escanea y paga desde su banco (pasos 7 a 9).

### 2.1 Pedir el QR (pasos 2 a 6)

```mermaid
flowchart TD
    A([El sistema cliente pide el QR]) --> B{"API<br/>¿Token válido y<br/>la factura es suya?"}
    B -- no --> B1[401 / 404, fin]
    B -- sí --> C["Facturas<br/>Lee la factura y fija el monto"]
    C --> D{"Servicio QR<br/>¿Ya hay un QR vigente?"}
    D -- sí --> H
    D -- no --> E["Servicio QR<br/>Crea el pago pending y pide el QR a Enlace"]
    E --> F{"Servicio QR<br/>¿Enlace respondió bien?"}
    F -- no --> F1[failed, 502: reintentar]
    F -- sí --> G["Servicio QR<br/>Guarda QR, id de Enlace y vencimiento"]
    G --> H([API: devuelve el QR al sistema cliente])

    classDef bad stroke:#b42318,stroke-dasharray:5 4;
    classDef ok stroke:#0b8a4a,stroke-width:3px;
    class B1,F1 bad;
    class H ok;
```

### 2.2 Confirmar el pago (pasos 10 a 14)

```mermaid
flowchart TD
    A([Enlace avisa al webhook]) --> B{"Webhook<br/>¿X-Webhook-Token es el secreto de ese pago?"}
    B -- no --> B1[401, se registra, fin]
    B -- sí --> C{"Servicio QR<br/>¿codigoRespuesta SUCCESS?"}
    C -- no --> C1[200, sigue pendiente]
    C -- sí --> E{"Servicio QR<br/>¿Monto y moneda coinciden?"}
    T([Plan B cada 5 min:<br/>QR vencido sin aviso → verify]) --> E
    E -- no --> E1[review + alerta en panel admin]
    E -- sí --> F{"Servicio QR<br/>¿Ya estaba pagado?"}
    F -- sí --> F1[no hace nada, fin]
    F -- no --> G["Facturas<br/>Factura pagada, suscripción +1 mes"]
    G --> H["Avisos<br/>Envía payment.confirmed firmado al sistema cliente"]
    H --> I([Sistema cliente: 'Pago confirmado'])

    classDef bad stroke:#b42318,stroke-dasharray:5 4;
    classDef ok stroke:#0b8a4a,stroke-width:3px;
    class B1,C1,E1 bad;
    class I ok;
```

---

## 3. Secuencia de un pago (14 pasos)

```mermaid
sequenceDiagram
    autonumber
    actor U as Usuario del sistema cliente
    participant C as Sistema cliente
    participant SD as Central SD
    participant E as Red Enlace
    participant B as App banco

    rect rgba(127,127,127,0.08)
    Note over U,SD: A. Pedir el QR (1 a 3 segundos)
    U->>C: Pagar mensualidad
    C->>SD: POST /invoices/{id}/qr (token)
    SD->>SD: busca factura y fija el monto
    SD->>E: generate (glosa, monto, vigencia, webhook)
    E-->>SD: qr (PNG base64) + numeroReferencia ATC
    SD-->>C: qr_image, expires_at, payment_id
    C-->>U: muestra el QR
    end

    Note over U,B: B. Pagar (lo hace la persona desde su banco)
    U->>B: escanea y paga
    B->>E: transferencia

    rect rgba(11,138,74,0.10)
    Note over SD,E: C. Confirmar (todo dentro de la central)
    E->>SD: webhook (header X-Webhook-Token)
    SD->>SD: valida secreto, referencia, monto y moneda
    SD->>SD: marca pagado, extiende suscripción
    SD-->>E: HTTP 200
    end

    Note over U,SD: D. Avisar
    SD->>C: aviso payment.confirmed (firmado)
    C->>U: "Pago confirmado"
```

Mientras el QR está en pantalla, el sistema cliente también consulta `GET /api/v1/billing/payments/{id}` cada 4 segundos. Así el usuario ve "pagado" aunque el aviso del paso 13 tarde. Esa consulta **solo lee la base de la central**: no llama a Enlace (ATC pide no verificar mientras se espera el pago).

Si el aviso de Enlace (paso 10) nunca llega, la conciliación consulta `verify` una vez, cuando el QR ya venció.

---

## 4. Paso a paso detallado

### A. Pedir el QR

#### Paso 1 · Usuario del sistema cliente → Sistema cliente: pagar mensualidad

**Qué pasa:**
- En el sistema cliente aparece el aviso "Tu mensualidad de diciembre está pendiente: Bs 300". Ese dato vino antes de `GET /subscription`.
- El usuario toca "Pagar con QR". El sistema cliente no calcula montos: solo sabe el id de la factura pendiente.

```json
{ "invoice": "inv_8F2K", "period": "2026-12", "amount": "300.00", "due": "2026-12-05" }
```

**Se valida:**
- El botón solo aparece si hay una factura pendiente.
- El botón se desactiva mientras espera, para evitar el doble clic.

**Si falla:** si el sistema cliente no tiene el dato en caché, lo pide a `GET /subscription` antes de mostrar el botón.

#### Paso 2 · Sistema cliente → Central: pedir el QR

**Qué pasa:** el **servidor** del sistema cliente (no el navegador) llama a la central con su token. El token vive en el `.env` del sistema cliente, nunca en el JavaScript.

```http
POST /api/v1/billing/invoices/inv_8F2K/qr
Authorization: Bearer <token del sistema cliente>
Accept: application/json

(sin cuerpo: el monto no se manda)
```

**Se valida:**
- El token es válido, no está revocado y tiene el permiso `billing:pay` (Sanctum).
- La factura es de este cliente. Si no, responde 404, para no revelar que existe.
- Límite de 10 pedidos por minuto por token.

**Si falla:**
- `401`: token malo o revocado.
- `404`: factura de otro cliente o inexistente.
- `409`: la factura ya está pagada.
- `429`: demasiados pedidos.

#### Paso 3 · Central (interno): buscar la factura y fijar el monto

**Qué pasa:**
- La central lee la factura: Bs 300 se guardan como `30000` centavos, para no tener errores de redondeo.
- Si ya hay un QR `pending` vigente para esa factura, **lo devuelve tal cual** y salta al paso 6.
- Si no, crea `qr_payments` en estado `pending` **antes** de llamar a Enlace, para que quede rastro aunque Enlace falle. También genera un secreto aleatorio para el webhook de este pago y guarda solo su hash.

```json
{ "uuid": "9b1e…c2", "payable": "invoice #41", "amount": 30000, "currency": "BOB",
  "origin_reference": "41", "status": "pending", "webhook_secret_hash": "sha256(…)" }
```

**Se valida:**
- Hay un solo QR vigente por factura.
- El monto sale de la factura, nunca del pedido.

**Si falla:** factura anulada o vencida hace mucho: responde `409` con un mensaje para el usuario.

#### Paso 4 · Central → Red Enlace: crear el QR

**Qué pasa:**
- La central pide un token OAuth 2.0 a Enlace con el token Basic del `.env`. El token dura 3600 s y se guarda en caché hasta un minuto antes de vencer.
- Llama a `generate` con la glosa, el monto, nuestro `numeroReferencia` (el id del pago), la vigencia y **la URL del webhook con su secreto**. Enlace devuelve ese secreto en el header cuando avisa.

```http
POST oauth-client-credentials/access-token?grant_type=client_credentials
Authorization: Basic <token que entrega ATC>
→ { "access_token": "…", "token_type": "Bearer", "expires_in": 3600, "scope": "api.qr" }

POST qr/simple/v2/generate
access_token: <token>
client_id: <client_id de ATC>

{ "glosa": "Mensualidad 2026-12", "moneda": "BOB", "monto": 300.00,
  "numeroReferencia": "41", "vigencia": 900,
  "idEstablecimiento": <id de ATC>, "nombreEstablecimiento": "Solucion Digital",
  "webhook": { "url": "https://<central>/webhooks/enlace",
               "key": "X-Webhook-Token", "value": "<secreto de este pago>" } }
```

**Se valida:**
- Timeout de 15 segundos.
- **Sin reintento automático**: reintentar podría crear dos QR.
- Se registra en `qr_payment_events`, sin credenciales ni la imagen.

**Si falla:** si Enlace está caído, el pago queda `failed` y el sistema cliente recibe `502` "Intentá de nuevo en un momento".

#### Paso 5 · Red Enlace → Central: devuelve el QR

**Qué pasa:**
- Enlace responde con el QR como **imagen PNG en base64** y con **su propio `numeroReferencia`**, distinto del nuestro. Ese número es el que se usa para consultar y anular.
- La central guarda la referencia de ATC (**única** en la base), la imagen y la hora de vencimiento. `fechaExpiracion` viene sin zona horaria: se toma como `America/La_Paz`.

```json
{ "success": true, "message": "QR generado exitosamente",
  "data": { "numeroReferencia": "153980", "estado": "PENDIENTE",
            "fechaExpiracion": "2026-12-02T15:30:00.304302",
            "moneda": "BOB", "monto": 300.00, "numeroReferenciaOriginante": "41",
            "qr": "iVBORw0KGgoAAAANSUhEUgAA…" } }
```

**Se valida:** `success` tiene que ser `true`. Si no, se leen los `errors[]` (`field`, `message`, `code`).

**Si falla:** si la respuesta viene incompleta o rara, el pago queda `failed` y aparece una alerta en el panel admin.

#### Paso 6 · Central → Sistema cliente: responde

**Qué pasa:** El sistema cliente recibe lo necesario para mostrar el pago. No recibe datos internos de Enlace.

```json
{ "payment_id": "9b1e…c2", "status": "pending", "amount": "300.00", "currency": "BOB",
  "qr_image": "data:image/png;base64,iVBOR…", "expires_at": "2026-12-02T15:30:00-04:00" }
```

**Se valida:** el formato de respuesta es fijo y versionado (`/v1`), para que un cambio futuro no rompa al sistema cliente.

#### Paso 7 · Sistema cliente → Usuario: muestra el QR

**Qué pasa:**
- El sistema cliente abre un modal con el QR grande, el monto, la cuenta regresiva y un botón para descargar la imagen.
- Desde ese momento consulta el estado cada 4 segundos:

```http
GET /api/v1/billing/payments/9b1e…c2
→ { "status": "pending" }                               (sigue esperando)
→ { "status": "paid", "paid_until": "2027-01-31" }
```

**Se valida:** la consulta se detiene al cerrar el modal o cuando el estado deja de ser `pending`. La central responde con lo que tiene en su base; nunca le pregunta a Enlace en ese momento.

**Si falla:** si el QR vence, se muestra "El QR venció" con un botón "Generar nuevo QR", que vuelve al paso 2.

### B. Pagar

#### Paso 8 · Usuario → App banco: escanear y pagar

**Qué pasa:**
- La persona abre la app de su banco (cualquier banco: el QR es interoperable), escanea y ve el monto y el destinatario "Solución Digital".
- Confirma el pago en su app.

**Se valida:** el monto ya viene fijado en el QR; la persona no puede cambiarlo.

**Si falla:** si no tiene saldo o cancela, el QR sigue pendiente hasta vencer.

#### Paso 9 · App banco → Red Enlace: transferencia

**Qué pasa:** el banco de quien paga mueve el dinero por la red, y Enlace registra el pago contra esa transacción.

**Si falla:** si el banco tarda, el pago puede llegar unos minutos después; la tarea de conciliación lo recoge igual.

### C. Confirmar

#### Paso 10 · Red Enlace → Central: aviso de pago

**Qué pasa:** Enlace llama a la URL que le pasamos en el paso 4, con el header que elegimos. La central guarda el aviso en `qr_payment_events`, lo procesa (paso 11) y **responde 200** (Enlace lo exige).

La URL tiene que ser **https pública**: ATC no acepta `localhost`. En local se usa un túnel (`cloudflared`).

```http
POST /webhooks/enlace
X-Webhook-Token: <secreto de este pago>

{ "detalleRespuesta": "Transacción procesada correctamente", "codigoRespuesta": "SUCCESS",
  "numeroReferencia": "153980", "monto": 300.00, "fechaHoraTransaccion": "2026-12-02T15:12:44",
  "moneda": "BOB",
  "clienteOrigen": { "ciCliente": "…", "nombreCliente": "Juan Perez", "numeroCuenta": "…" },
  "bancoOrigen": { "codigoBanco": "…", "nombreBanco": "Banco Unión", "numeroOrdenAch": "…" } }
```

**Se valida:**
- `X-Webhook-Token` tiene que coincidir con el secreto **de ese pago** (se compara el hash con `hash_equals`). Enlace no documenta firma ni IPs fijas: este secreto por pago es la protección.
- Se busca el pago por `numeroReferencia`: según la doc es la de ATC, pero se aceptan las dos.
- La ruta está en `routes/webhooks.php`, fuera del grupo `web` (sin sesión ni CSRF), con `throttle:120,1`.

**Si falla:** si el secreto no coincide o el pago no existe, responde `401` y queda registrado como `webhook_rejected`.

#### Paso 11 · Central (interno): validar el aviso

**Qué pasa:**
- Si el aviso trae `codigoRespuesta: SUCCESS` (o `estado: PAGADO`), se compara el `monto` y la `moneda` del aviso contra lo esperado. La doc de ATC pide validar que **la referencia y el importe coincidan**.
- **No se llama a `verify`.** Es el flujo que pidió ATC: generar → pagar → esperar el aviso.
- Si el aviso no es de éxito, el pago sigue pendiente (o se cierra si trae `CANCELADO`, `EXPIRADO` o `ERROR`).

**Se valida:** el monto y la moneda tienen que coincidir exacto.

**Si falla:** si algo no coincide, el pago queda en `review`, se alerta al admin y **no** se extiende la suscripción.

**Plan B (el aviso nunca llegó):** cada 5 minutos, la conciliación consulta `verify` **solo para los QR pendientes que ya vencieron** (con 2 minutos de margen), una vez por QR:

```http
GET qr/simple/v2/verify/153980
access_token: <token>
client_id: <client_id>
→ { "success": true, "message": "Estado de QR consultado exitosamente",
    "data": { "estado": "PAGADO", "importe": 300.00, "moneda": "BOB",
              "numeroReferencia": "153980", "numeroReferenciaOriginante": "41",
              "clienteOrigen": { "nombreCliente": "Juan Perez", "numeroCuenta": "…", "ciNitCliente": "…" },
              "bancoOrigen": { "nombreBanco": "Banco Unión", "fechaTransaccion": "2026-12-02T15:12:44",
                               "numeroOrdenAch": "…", "codigoBanco": "…" } } }
```

Estados posibles: `PENDIENTE`, `PAGADO`, `CANCELADO`, `EXPIRADO` y `ERROR`. Se traducen a `pending`, `paid`, `cancelled`, `expired` y `failed`. Si sigue `PENDIENTE` con el QR vencido, se marca `expired`. En la consulta el monto se llama `importe`; en el aviso, `monto`: se aceptan los dos.

#### Paso 12 · Central (interno): marcar pagado y extender

**Qué pasa:**
- Todo ocurre dentro de una transacción de base de datos, con el registro bloqueado:
  - `qr_payments` pasa a `paid`, con quién pagó y su banco (**hecho**);
  - la factura pasa a pagada y la suscripción suma un mes (**pendiente**, fases 1 y 5: se va a enganchar al evento).
- Se dispara el evento `QrPaymentPaid`, una sola vez.

```php
// app/Services/CobrosQr/QrPaymentService.php (resumen)
DB::transaction(function () use ($payment, $data) {
    $locked = QrPayment::lockForUpdate()->findOrFail($payment->id);
    if (! $locked->isPending()) {
        return null;                       // ya procesado: idempotente
    }
    $matches = $paidAmount === $locked->amount && $currency === $locked->currency;
    $locked->update(['status' => $matches ? 'paid' : 'review', /* pagador, banco… */]);
});
QrPaymentPaid::dispatch($payment);        // aquí se van a enganchar la factura y el aviso
```

**Se valida:** es idempotente: si el aviso llega dos veces, la segunda vez no hace nada.

**Si falla:** si algo falla adentro, se revierte todo y el webhook responde error. Si Enlace no reintenta el aviso, la conciliación lo recoge cuando el QR vence.

### D. Avisar

#### Paso 13 · Central → Sistema cliente: aviso firmado

**Qué pasa:**
- Un job manda el aviso a la URL que registró el sistema cliente, firmado con el secreto de ese cliente.
- Si el sistema cliente no responde, reintenta a los 1 min, 5 min, 30 min y 2 h.

```http
POST https://sistema-cliente…/webhooks/solucion-digital
X-Signature: sha256=<HMAC del cuerpo con el secreto del cliente>
X-Timestamp: 1796052764

{ "event": "payment.confirmed", "payment_id": "9b1e…c2",
  "invoice": "inv_8F2K", "paid_until": "2027-01-31" }
```

**Se valida:** cada envío y su respuesta quedan registrados para soporte.

**Si falla:** si el sistema cliente está caído, los reintentos lo cubren; además el sistema cliente se pone al día solo con `GET /subscription`.

#### Paso 14 · Sistema cliente → Usuario: "Pago confirmado"

**Qué pasa:**
- El sistema cliente verifica la firma (`hash_equals`) y que el timestamp tenga menos de 5 minutos.
- Actualiza su caché y quita el aviso o desbloquea.
- El modal, gracias a la consulta del paso 7, muestra "Pago confirmado. Pagado hasta el 31/01/2027".

**Se valida:** si la firma no es válida, el sistema cliente ignora el aviso.

---

## 5. Casos especiales

| Caso | Qué hace el sistema |
|---|---|
| **El QR venció y nadie pagó** | La conciliación consulta `verify` una vez y, si sigue `PENDIENTE`, lo marca `expired`. El sistema cliente muestra "El QR venció" y se genera uno nuevo (vuelve al paso 2). La factura sigue pendiente. |
| **El aviso de Enlace nunca llegó** | Cuando el QR vence sin aviso, la conciliación (cada 5 minutos) consulta `verify` una vez. Si está pagado, sigue desde el paso 12. Mientras el QR sigue vigente no se consulta: ATC pide esperar el aviso. |
| **El aviso llegó dos veces** | El paso 12 bloquea el registro, ve que ya está `paid` y no hace nada. Nunca se extienden dos meses por un solo pago. |
| **Pagaron un QR que ya había vencido** | Si Enlace cobró, el dinero entró: se acepta, se marca la factura pagada y queda una nota para revisión en el panel admin. |
| **El sistema cliente estaba caído cuando avisamos** | El aviso se reintenta hasta 2 horas. Además el sistema cliente pide `GET /subscription` al iniciar y cada hora. |
| **Empieza un mes nuevo** | El día 1 una tarea crea la factura del mes para cada suscripción activa. El sistema cliente la ve en `GET /subscription`. |
| **El cliente no paga** | Pasados los días de gracia (a definir), la suscripción pasa a `suspendida`. El sistema cliente lee ese estado y aplica el bloqueo que se decida. |
| **Se filtró el token del sistema cliente** | Se revoca desde el panel admin y se genera otro. Con ese token solo se pueden pedir QR de sus propias facturas: no se pueden cambiar montos ni ver a otros clientes. |

---

## 6. Endpoints

| Método | Ruta | Quién llama | Para qué | Paso |
|---|---|---|---|---|
| GET | `/api/v1/billing/subscription` | Sistema cliente | Estado del plan: pagado hasta, facturas pendientes, días de gracia | 1 |
| POST | `/api/v1/billing/invoices/{invoice}/qr` | Sistema cliente | Devuelve el QR de esa factura (o el vigente si ya existe) | 2 a 6 |
| GET | `/api/v1/billing/payments/{uuid}` | Sistema cliente | Estado del pago: `pending`, `paid` o `expired` | 7 |
| POST | `/webhooks/enlace` | Red Enlace | Aviso de pago. ✅ Hecho | 10 |
| POST | `{callback_url del cliente}` | Central | Aviso `payment.confirmed` firmado | 13 |

Los tres `/api/v1/billing/*` y el aviso al cliente están pendientes (fases 3 y 5). Hoy existe el panel `/admin/cobros-qr` para probar ([implementacion.md § 4](implementacion.md#4-rutas-y-permisos)).

### Llamadas a Red Enlace (documentación oficial)

Fuente: <https://openhub.redenlace.com.bo/es/products/apis-de-cobro-mediante-qr/cobro-por-qr-simple>

| Método | Ruta (sobre la URL base) | Autenticación | Devuelve |
|---|---|---|---|
| POST | `oauth-client-credentials/access-token?grant_type=client_credentials` | `Authorization: Basic <token de ATC>` | `access_token` (3600 s) |
| POST | `qr/simple/v2/generate` | `access_token` + `client_id` | `numeroReferencia` (ATC), `estado`, `fechaExpiracion`, `qr` |
| GET | `qr/simple/v2/verify/{numeroReferencia ATC}` | `access_token` + `client_id` | `estado`, `importe`, `moneda`, `clienteOrigen`, `bancoOrigen` |
| POST | `qr/simple/v2/cancel/{numeroReferencia ATC}` | `access_token` + `client_id` | `estado: CANCELADO`, o el error `ESTADO_INVALIDO` |

**URL base:** sandbox `https://atcgwapitest.redenlace.com.bo/sandbox/`, producción `https://api.redenlace.com.bo/`. ATC entrega las llaves de producción solo después de aprobar las pruebas en sandbox y completar su checklist.

---

## 7. Tablas nuevas

```mermaid
erDiagram
    clients ||--o{ subscriptions : tiene
    subscriptions ||--o{ invoices : genera
    invoices ||--o{ qr_payments : "se paga con"
    qr_payments ||--o{ qr_payment_events : registra

    clients {
        bigint id
        string name "un registro por sistema cliente"
        string contact_email
        string callback_url
        string webhook_secret "cifrado"
    }
    subscriptions {
        bigint id
        bigint client_id
        string plan
        int monthly_amount "centavos BOB"
        tinyint billing_day
        date paid_until
        string status "activa | en_gracia | suspendida"
    }
    invoices {
        bigint id
        bigint subscription_id
        string period "2026-12"
        int amount "centavos"
        date due_date
        string status "pendiente | pagada | anulada"
    }
    qr_payments {
        uuid uuid "HECHO"
        morph payable "invoice (fase 1)"
        int amount "centavos"
        string origin_reference "nuestro numeroReferencia, único"
        string enlace_reference "numeroReferencia ATC, único"
        string status "pending | paid | cancelled | expired | failed | review"
        longtext qr_image "PNG base64"
        datetime expires_at
        datetime paid_at
        string webhook_secret_hash "sha256 del secreto por pago"
        string payer_name
        string payer_bank
    }
    qr_payment_events {
        bigint id "HECHO"
        bigint qr_payment_id
        string type "token | generate | verify | cancel | webhook | webhook_rejected | reference_taken | error"
        json payload "sin credenciales"
        datetime created_at
    }
```

- Los tokens de API de cada cliente usan la tabla `personal_access_tokens` de Sanctum (`php artisan install:api`).
- `webhook_secret` se guarda con el cast `encrypted`.

---

## 8. Reglas que no se negocian

1. **El monto sale de la factura en la central.** El sistema cliente solo dice qué factura quiere pagar.
2. **Cada sistema cliente tiene su propio token** y solo ve sus facturas. Si un token se filtra, se revoca sin afectar a los demás.
3. **Un pago se marca como pagado una sola vez:** transacción con bloqueo, y las referencias de Enlace únicas en la base.
3b. **Cada QR lleva su propio secreto de webhook** (`X-Webhook-Token`), y en la base se guarda solo su hash.
4. **El aviso de Enlace no alcanza:** siempre se consulta el estado antes de extender la suscripción.
5. **El aviso al sistema cliente va firmado (HMAC)** y se reintenta con la cola.
6. **Una tarea programada** concilia los pendientes y vence los QR viejos.
7. **Credenciales de Enlace solo en `.env`**: nunca en código, en logs ni en respuestas.

---

## 9. Fases de construcción

Cada fase termina con tests y se puede probar sola. Los sistemas cliente recién se tocan en la fase 6.

| Fase | Qué se construye | Cómo se prueba | Estado |
|---|---|---|---|
| **1. Clientes y facturas** | Tablas `clients`, `subscriptions` e `invoices`. Alta del sistema cliente y su plan en el panel admin. Tarea del día 1 que crea las facturas. | Crear el sistema cliente y ver su factura de diciembre. | ⏳ |
| **2. Conexión con Red Enlace** | `config/services.php` → `enlace` + variables `ENLACE_*`. `EnlaceQrClient` (token, generate, verify, cancel). Tests con `Http::fake`. Panel `/admin/cobros-qr`. | Generar un QR real en sandbox y pagarlo. | ✅ Probado en sandbox: login, generar, verificar y anular |
| **3. API para los sistemas** | Sanctum con un token por cliente. Los 3 endpoints con permisos y límites. Test de que un cliente no ve facturas de otro. | Pedir el QR con Postman usando el token del sistema cliente. | ⏳ |
| **4. Confirmación del pago** | Webhook `/webhooks/enlace` que confirma el pago (pasos 10 a 12). Plan B: `qr-payments:reconcile` verifica los QR vencidos sin aviso. Tests de aviso doble, aviso que no es de éxito, aviso perdido y monto distinto. | Pagar en sandbox con el webhook expuesto y ver el pago confirmado. | 🟡 Hecho; falta el aviso real de ATC |
| **5. Avisos a los sistemas** | Aviso firmado `payment.confirmed`. Reintentos con la cola. Registro de cada envío. | Un receptor de prueba recibe el aviso y valida la firma. | ⏳ |
| **6. Integrar un sistema cliente** | Cliente de la API en el sistema cliente. Aviso de pago pendiente + modal con el QR. Receptor del aviso con verificación de firma. Piloto real con un pago chico. | Un sistema cliente paga su mes de punta a punta. | ⏳ |

Para la fase 4 en local, el webhook necesita una URL **https pública** (ATC la exige): usar un túnel (`cloudflared` o `ngrok`) y ponerla en `ENLACE_WEBHOOK_URL`. Sin túnel el pago solo se detecta cuando el QR vence (plan B).

---

## 10. Preguntas abiertas

| # | Pregunta | Por qué importa |
|---|---|---|
| 1 | ¿En qué están hechos los sistemas cliente? | Si son Laravel, se arma un paquete pequeño que se instala en cada uno (cliente de la API + verificación del aviso). |
| 2 | ¿Qué pasa si un cliente no paga? | Días de gracia, aviso en pantalla, bloqueo parcial o total. Lo decide la central y el sistema cliente lo obedece. |
| 3 | ¿El monto es fijo por cliente o por plan? | Define si el precio vive en la suscripción o en una tabla de planes. La landing hoy muestra Emprende (desde Bs 199) y Crecimiento (desde Bs 349). |
| 4 | ~~Documentación de Red Enlace~~ | ✅ Resuelta: <https://openhub.redenlace.com.bo/es/products/apis-de-cobro-mediante-qr/cobro-por-qr-simple> |
| 5 | Credenciales de sandbox (token Basic, `client_id`, `idEstablecimiento`) | Hacen falta para la primera prueba real. Van en el `.env` |
| 6 | Dudas de la doc de Enlace (header del token, qué referencia trae el webhook, zona horaria, vigencia máxima) | Se confirman en la primera prueba de sandbox. Ver [implementacion.md § 1](implementacion.md#cosas-que-la-documentación-no-deja-claras-confirmar-en-sandbox) |
