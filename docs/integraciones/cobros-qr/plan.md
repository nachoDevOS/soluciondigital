# Plan: central de cobros QR (Red Enlace)

> Estado: **propuesta, sin implementar**. Versión 2026-11-30.
> Los JSON son ejemplos con datos inventados. Los campos reales de Red Enlace se ajustan al leer su documentación.
> Versión visual con diagramas interactivos: [index.html](index.html) en esta misma carpeta (abrir en el navegador).
> Documentación del sistema actual: [SISTEMA.md](../../SISTEMA.md).

## Resumen

> **Sistema cliente:** cada sistema que Solución Digital alquila por mensualidad (por ejemplo, Capresi). En este documento todos se tratan igual.

Solución Digital pasa a ser la **central de cobros** de todos los sistemas que alquila por mensualidad (los sistemas cliente):

- La central es **el único sistema conectado a Red Enlace**. Las credenciales viven solo en su `.env`.
- Los sistemas cliente **piden el QR de su mensualidad por API** a la central, lo muestran y reciben un aviso cuando se pagó.
- **El monto lo fija la central** según la factura del cliente. El sistema cliente nunca lo manda.
- **Un pago se confirma dos veces** antes de extender la suscripción: el aviso de Enlace más una consulta de estado a Enlace.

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
    A([Enlace avisa al webhook]) --> B{"Webhook<br/>¿Firma o IP de Enlace válida?"}
    B -- no --> B1[401, se registra, fin]
    B -- sí --> C["Webhook<br/>Guarda el aviso y encola el job"]
    C --> D["Servicio QR<br/>Consulta el estado a Enlace"]
    T([Tarea cada 5 min<br/>aviso perdido]) --> D
    D --> E{"Servicio QR<br/>¿Pagado y el monto coincide?"}
    E -- no --> E1[review + alerta en panel admin]
    E -- sí --> F{"Servicio QR<br/>¿Ya estaba pagado?"}
    F -- sí --> F1[no hace nada, fin]
    F -- no --> G["Facturas<br/>Factura pagada, suscripción +1 mes"]
    G --> H["Avisos<br/>Envía payment.confirmed firmado al sistema cliente"]
    H --> I([Sistema cliente: 'Pago confirmado'])

    classDef bad stroke:#b42318,stroke-dasharray:5 4;
    classDef ok stroke:#0b8a4a,stroke-width:3px;
    class B1,E1 bad;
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
    SD->>E: crear QR (monto, glosa, vence)
    E-->>SD: QR + id de transacción
    SD-->>C: qr_image, expires_at, payment_id
    C-->>U: muestra el QR
    end

    Note over U,B: B. Pagar (lo hace la persona desde su banco)
    U->>B: escanea y paga
    B->>E: transferencia

    rect rgba(11,138,74,0.10)
    Note over SD,E: C. Confirmar (todo dentro de la central)
    E->>SD: webhook: pagado
    SD->>E: consulta estado (verifica)
    SD->>SD: marca pagado, extiende suscripción
    end

    Note over U,SD: D. Avisar
    SD->>C: aviso payment.confirmed (firmado)
    C->>U: "Pago confirmado"
```

Mientras el QR está en pantalla, el sistema cliente también consulta `GET /api/v1/billing/payments/{id}` cada 4 segundos. Así el usuario ve "pagado" aunque el aviso del paso 13 tarde.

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
- Si no, crea `qr_payments` en estado `pending` con su `uuid` **antes** de llamar a Enlace, para que quede rastro aunque Enlace falle.

```json
{ "uuid": "9b1e…c2", "invoice_id": 41, "amount": 30000, "currency": "BOB", "status": "pending" }
```

**Se valida:**
- Hay un solo QR vigente por factura.
- El monto sale de la factura, nunca del pedido.

**Si falla:** factura anulada o vencida hace mucho: responde `409` con un mensaje para el usuario.

#### Paso 4 · Central → Red Enlace: crear el QR

**Qué pasa:**
- La central se autentica en Enlace con las credenciales del `.env`. El token de Enlace se guarda en caché hasta que vence.
- Manda el monto, la moneda, una glosa legible y nuestro `uuid` como referencia, para poder cruzar el aviso después.

```json
{ "amount": "300.00", "currency": "BOB", "description": "Cliente ACME mensualidad 2026-12",
  "reference": "9b1e…c2", "expires_in_minutes": 30 }
```

**Se valida:**
- Timeout de 10 segundos.
- Reintenta 2 veces **solo si es un error de red**, nunca si Enlace ya respondió.
- Se registra en `payment_events`, sin credenciales.

**Si falla:** si Enlace está caído, el pago queda `failed` y el sistema cliente recibe `502` "Intentá de nuevo en un momento".

#### Paso 5 · Red Enlace → Central: devuelve el QR

**Qué pasa:**
- Enlace responde con el QR (imagen base64 o texto para dibujarlo) y su id de transacción.
- La central guarda el id de Enlace (**único** en la base), el QR y la hora de vencimiento.

```json
{ "transaction_id": "ENL-55120931", "qr": "iVBORw0KGgoAAAANSUhEUgAA…",
  "expires_at": "2026-12-02T15:30:00-04:00" }
```

**Se valida:** si el QR viene como texto, la central lo dibuja con `bacon/bacon-qr-code`, que ya está instalado (lo usa el 2FA).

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

**Se valida:** la consulta se detiene al cerrar el modal o cuando el estado deja de ser `pending`.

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

**Qué pasa:** Enlace llama a nuestro webhook. La central guarda el aviso crudo en `payment_events`, **responde 200 enseguida** y deja el trabajo pesado a un job en la cola.

```http
POST /webhooks/enlace
{ "transaction_id": "ENL-55120931", "status": "PAID", "amount": "300.00", "reference": "9b1e…c2" }
```

**Se valida:**
- La firma, el secreto o la IP de Enlace, según lo que diga su documentación.
- La ruta va sin CSRF (es una llamada entre servidores) y con límite de requests.

**Si falla:** si el aviso es falso o no trae firma, responde `401`, se registra y no se hace nada más.

#### Paso 11 · Central → Red Enlace: verificar

**Qué pasa:**
- El job `ConfirmQrPayment` **no confía en el aviso**: le pregunta a Enlace el estado de esa transacción.
- Compara el estado (pagado), el monto (`300.00`) y la moneda (`BOB`) contra lo que esperábamos.

```http
GET <api enlace>/transactions/ENL-55120931
→ { "status": "PAID", "amount": "300.00", "paid_at": "2026-12-02T15:12:44-04:00" }
```

**Se valida:** el monto y la moneda tienen que coincidir exacto.

**Si falla:** si algo no coincide, el pago queda en `review`, se alerta al admin y **no** se extiende la suscripción.

#### Paso 12 · Central (interno): marcar pagado y extender

**Qué pasa:**
- Todo ocurre dentro de una transacción de base de datos, con el registro bloqueado:
  - `qr_payments` pasa a `paid`;
  - la factura pasa a pagada;
  - la suscripción suma un mes (pagado hasta el 31/01/2027).
- Se dispara el evento `PaymentConfirmed`.

```php
DB::transaction(function () use ($id) {
    $p = QrPayment::lockForUpdate()->find($id);
    if ($p->status === 'paid') {
        return; // ya procesado: idempotente
    }
    $p->markPaid();
    $p->invoice->markPaid();
    $p->invoice->subscription->extendOneMonth();
});
```

**Se valida:** es idempotente: si el aviso llega dos veces, la segunda vez no hace nada.

**Si falla:** si algo falla adentro, se revierte todo y el job se reintenta.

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
| **El QR venció y nadie pagó** | La tarea programada lo marca `expired`. El sistema cliente muestra "El QR venció" y se genera uno nuevo (vuelve al paso 2). La factura sigue pendiente. |
| **El aviso de Enlace nunca llegó** | Cada 5 minutos la conciliación pregunta a Enlace por los pagos `pending`. Si alguno está pagado, sigue desde el paso 11. |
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
| POST | `/webhooks/enlace` | Red Enlace | Aviso de pago | 10 |
| POST | `{callback_url del cliente}` | Central | Aviso `payment.confirmed` firmado | 13 |

Las llamadas a Red Enlace (crear QR, consultar estado) se definen al leer su documentación.

---

## 7. Tablas nuevas

```mermaid
erDiagram
    clients ||--o{ subscriptions : tiene
    subscriptions ||--o{ invoices : genera
    invoices ||--o{ qr_payments : "se paga con"
    qr_payments ||--o{ payment_events : registra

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
        uuid uuid
        bigint invoice_id
        int amount "centavos"
        string enlace_transaction_id "único"
        text qr
        datetime expires_at
        string status "pending | paid | expired | failed | review"
        datetime paid_at
    }
    payment_events {
        bigint id
        bigint qr_payment_id
        string type "aviso | consulta | respuesta"
        json payload "tal cual llegó"
        datetime created_at
    }
```

- Los tokens de API de cada cliente usan la tabla `personal_access_tokens` de Sanctum (`php artisan install:api`).
- `webhook_secret` se guarda con el cast `encrypted`.

---

## 8. Reglas que no se negocian

1. **El monto sale de la factura en la central.** El sistema cliente solo dice qué factura quiere pagar.
2. **Cada sistema cliente tiene su propio token** y solo ve sus facturas. Si un token se filtra, se revoca sin afectar a los demás.
3. **Un pago se marca como pagado una sola vez:** transacción con bloqueo, y el id de Enlace único en la base.
4. **El aviso de Enlace no alcanza:** siempre se consulta el estado antes de extender la suscripción.
5. **El aviso al sistema cliente va firmado (HMAC)** y se reintenta con la cola.
6. **Una tarea programada** concilia los pendientes y vence los QR viejos.
7. **Credenciales de Enlace solo en `.env`**: nunca en código, en logs ni en respuestas.

---

## 9. Fases de construcción

Cada fase termina con tests y se puede probar sola. Los sistemas cliente recién se tocan en la fase 6.

| Fase | Qué se construye | Cómo se prueba |
|---|---|---|
| **1. Clientes y facturas** | Tablas `clients`, `subscriptions` e `invoices`. Alta del sistema cliente y su plan en el panel admin. Tarea del día 1 que crea las facturas. | Crear el sistema cliente y ver su factura de diciembre. |
| **2. Conexión con Red Enlace** | Config y variables en `.env`. `EnlaceQrClient` (crear QR, consultar estado). Tests con respuestas simuladas (`Http::fake`). Página `/admin/payments/test` (solo super-admin). | Generar un QR real en sandbox y pagarlo. |
| **3. API para los sistemas** | Sanctum con un token por cliente. Los 3 endpoints con permisos y límites. Test de que un cliente no ve facturas de otro. | Pedir el QR con Postman usando el token del sistema cliente. |
| **4. Confirmación del pago** | Webhook `/webhooks/enlace`. Job `ConfirmQrPayment` (pasos 11 y 12). Conciliación cada 5 minutos. Tests de aviso doble y de aviso perdido. | Pagar en sandbox y ver la suscripción extendida. |
| **5. Avisos a los sistemas** | Aviso firmado `payment.confirmed`. Reintentos con la cola. Registro de cada envío. | Un receptor de prueba recibe el aviso y valida la firma. |
| **6. Integrar un sistema cliente** | Cliente de la API en el sistema cliente. Aviso de pago pendiente + modal con el QR. Receptor del aviso con verificación de firma. Piloto real con un pago chico. | Un sistema cliente paga su mes de punta a punta. |

Para la fase 4 en local, el webhook necesita una URL pública: usar un túnel (`cloudflared` o `ngrok`). La consulta de estado funciona sin túnel.

---

## 10. Preguntas abiertas

| # | Pregunta | Por qué importa |
|---|---|---|
| 1 | ¿En qué están hechos los sistemas cliente? | Si son Laravel, se arma un paquete pequeño que se instala en cada uno (cliente de la API + verificación del aviso). |
| 2 | ¿Qué pasa si un cliente no paga? | Días de gracia, aviso en pantalla, bloqueo parcial o total. Lo decide la central y el sistema cliente lo obedece. |
| 3 | ¿El monto es fijo por cliente o por plan? | Define si el precio vive en la suscripción o en una tabla de planes. La landing hoy muestra Emprende (desde Bs 199) y Crecimiento (desde Bs 349). |
| 4 | Documentación de Red Enlace | Saber si tienen webhook, cómo se autentican, si exigen IP autorizada, cuánto dura un QR y si hay sandbox. |
| 5 | ¿Las credenciales son de sandbox o de producción? | Con credenciales de producción se prueba con montos mínimos reales. |
