# Variables de entorno (`.env`)

Qué hace cada variable de `.env`, qué valor poner en local y cuál en producción.

> **Regla de oro:** los valores reales (claves, contraseñas, credenciales de ATC) van **solo en `.env`**. Ese archivo no está en git. `.env.example` es la plantilla: lleva nombres y valores de ejemplo, **nunca** secretos.

## Índice

1. [Cómo se usa](#1-cómo-se-usa)
2. [Aplicación](#2-aplicación)
3. [Base de datos](#3-base-de-datos)
4. [Sesión, cola y caché](#4-sesión-cola-y-caché)
5. [Correo](#5-correo)
6. [Logs](#6-logs)
7. [Super-admin](#7-super-admin)
8. [Red Enlace — Cobro por QR](#8-red-enlace--cobro-por-qr)
9. [Variables que no se usan hoy](#9-variables-que-no-se-usan-hoy)
10. [Plantillas listas](#10-plantillas-listas)
11. [Problemas comunes](#11-problemas-comunes)

---

## 1. Cómo se usa

```bash
cp .env.example .env        # Windows (cmd): copy .env.example .env
php artisan key:generate    # llena APP_KEY
# editar .env con los valores reales
php artisan config:clear    # obligatorio después de cada cambio en .env
```

- Laravel lee `.env` a través de los archivos de `config/`. El código **nunca** llama `env()` directo: usa `config('services.enlace.client_id')`, etc.
- Si corrés `php artisan config:cache` (producción), los cambios en `.env` **no se ven** hasta volver a correr `config:cache` o `config:clear`.
- Los valores con espacios van entre comillas: `APP_NAME="Solución Digital"`.
- Un valor vacío (`ENLACE_CLIENT_ID=`) cuenta como "no configurado".

**Leyenda:** 🔴 obligatoria · 🟡 obligatoria en producción · ⚪ opcional (tiene valor por defecto)

---

## 2. Aplicación

| Variable | | Local | Producción | Para qué sirve |
|---|---|---|---|---|
| `APP_NAME` | ⚪ | `"Solución Digital"` | igual | Nombre en títulos, correos y la pestaña del navegador. |
| `APP_ENV` | 🔴 | `local` | `production` | Cambia el comportamiento: en `production` se fuerza HTTPS y `APP_URL`, y el seeder exige `ADMIN_PASSWORD`. |
| `APP_KEY` | 🔴 | lo genera `key:generate` | uno propio, generado una vez | Cifra sesiones, cookies y datos encriptados. **Si cambia en producción, se cierran todas las sesiones y no se puede leer lo cifrado antes.** No compartirla. |
| `APP_DEBUG` | 🔴 | `true` | **`false`** | Muestra el error completo en pantalla. En producción expone código y datos: siempre `false`. |
| `APP_URL` | 🔴 | `http://127.0.0.1:8000` | `https://dominio-real` | URL base de links, correos y del webhook de Enlace. `trustHosts()` solo acepta este dominio. Debe coincidir con la URL donde se abre el sistema. |
| `APP_LOCALE` | ⚪ | `en` | `es` si se traduce | Idioma de los mensajes de Laravel (validación, etc.). |
| `APP_FALLBACK_LOCALE` | ⚪ | `en` | `en` | Idioma si falta una traducción. |
| `APP_FAKER_LOCALE` | ⚪ | `en_US` | — | Idioma de los datos falsos en factories/seeders (`es_ES` para nombres en español). |
| `APP_MAINTENANCE_DRIVER` | ⚪ | `file` | `file` | Dónde se guarda el modo mantenimiento (`php artisan down`). |
| `BCRYPT_ROUNDS` | ⚪ | `12` | `12` | Costo del hash de contraseñas. Más alto = más seguro y más lento. |
| `VITE_APP_NAME` | ⚪ | `"${APP_NAME}"` | igual | Nombre visible desde el frontend (Vue). Toda variable `VITE_*` llega al navegador: **nunca poner secretos con ese prefijo.** |

---

## 3. Base de datos

| Variable | | Local | Producción | Para qué sirve |
|---|---|---|---|---|
| `DB_CONNECTION` | 🔴 | `mysql` (Laragon) o `sqlite` | `mysql` | Motor de base de datos. |
| `DB_HOST` | 🟡 | `127.0.0.1` | host del servidor | Dirección de MySQL. |
| `DB_PORT` | ⚪ | `3306` | `3306` | Puerto de MySQL. |
| `DB_DATABASE` | 🔴 | `soluciondigital` | nombre real | Nombre de la base. Con MySQL hay que crearla antes de `migrate`. Con `sqlite`, ruta del archivo (vacío = `database/database.sqlite`). |
| `DB_USERNAME` | 🟡 | `root` | usuario propio | Usuario de MySQL. En producción, **no** `root`: un usuario con permisos solo sobre esta base. |
| `DB_PASSWORD` | 🟡 | vacío (Laragon) | contraseña fuerte | Contraseña de MySQL. |

En `.env.example` las líneas `DB_HOST`…`DB_PASSWORD` están comentadas (`#`). Para usarlas, quitar el `#`.

---

## 4. Sesión, cola y caché

Las tres usan el driver `database`: guardan en tablas de la base. Por eso **hay que correr `php artisan migrate` antes de `composer run dev`**.

| Variable | | Local | Producción | Para qué sirve |
|---|---|---|---|---|
| `SESSION_DRIVER` | ⚪ | `database` | `database` | Dónde se guardan las sesiones (tabla `sessions`). |
| `SESSION_LIFETIME` | ⚪ | `120` | `120` | Minutos sin actividad hasta que se cierra la sesión. |
| `SESSION_ENCRYPT` | 🟡 | `false` | **`true`** | Cifra el contenido de la sesión. |
| `SESSION_SECURE_COOKIE` | 🟡 | (no está) | **`true`** | La cookie viaja solo por HTTPS. Agregarla a mano en producción. |
| `SESSION_PATH` | ⚪ | `/` | `/` | Ruta de la cookie. |
| `SESSION_DOMAIN` | ⚪ | `null` | `null` | Dominio de la cookie. `null` = el dominio actual. |
| `QUEUE_CONNECTION` | ⚪ | `database` | `database` | Cola de trabajos (tabla `jobs`). Hoy Cobros QR no la usa; la van a usar los avisos a los sistemas cliente (fase 5). **Necesita un worker corriendo:** en local lo levanta `composer run dev`; en producción, `php artisan queue:work` con supervisor. |
| `CACHE_STORE` | ⚪ | `database` | `database` | Caché (tabla `cache`). Guarda el token OAuth de Enlace (1 hora). |
| `CACHE_PREFIX` | ⚪ | (comentada) | — | Prefijo de las claves. Solo hace falta si varios sistemas comparten la misma caché. |
| `BROADCAST_CONNECTION` | ⚪ | `log` | `log` | Eventos en tiempo real. No se usa: queda en `log`. |
| `FILESYSTEM_DISK` | ⚪ | `local` | `local` | Disco por defecto para archivos (`storage/app`). |

---

## 5. Correo

Hoy se envían correos de **verificación de email** y **recuperar contraseña** (Fortify). En local van al log; en producción hace falta SMTP real.

| Variable | | Local | Producción | Para qué sirve |
|---|---|---|---|---|
| `MAIL_MAILER` | 🟡 | `log` | `smtp` | `log` = el correo se escribe en `storage/logs/laravel.log` en vez de enviarse. |
| `MAIL_SCHEME` | ⚪ | `null` | `smtps` (puerto 465) o `null` (587) | Cifrado de la conexión SMTP. |
| `MAIL_HOST` | 🟡 | `127.0.0.1` | servidor SMTP | Ej: `smtp.gmail.com`, `smtp.hostinger.com`. |
| `MAIL_PORT` | 🟡 | `2525` | `587` o `465` | Puerto SMTP. |
| `MAIL_USERNAME` | 🟡 | `null` | cuenta de correo | Usuario SMTP. |
| `MAIL_PASSWORD` | 🟡 | `null` | contraseña / app password | Contraseña SMTP. Secreto. |
| `MAIL_FROM_ADDRESS` | 🟡 | `"hello@example.com"` | `"no-reply@dominio-real"` | Remitente de los correos. |
| `MAIL_FROM_NAME` | ⚪ | `"${APP_NAME}"` | igual | Nombre del remitente. |

---

## 6. Logs

| Variable | | Local | Producción | Para qué sirve |
|---|---|---|---|---|
| `LOG_CHANNEL` | ⚪ | `stack` | `stack` | Canal de logs. |
| `LOG_STACK` | ⚪ | `single` | `daily` | `single` = un solo `laravel.log`. `daily` = un archivo por día (no crece sin fin). |
| `LOG_LEVEL` | ⚪ | `debug` | `warning` o `error` | Nivel mínimo que se escribe. |
| `LOG_DEPRECATIONS_CHANNEL` | ⚪ | `null` | `null` | Avisos de funciones obsoletas. `null` = no se guardan. |

Ver los logs en vivo en Windows (`pail` no funciona sin `pcntl`):

```powershell
Get-Content storage\logs\laravel.log -Wait -Tail 50
```

---

## 7. Super-admin

Los usa `php artisan db:seed` para crear el primer usuario (rol `super-admin`). El registro público está desactivado: es la única forma de crear el primer usuario.

| Variable | | Local | Producción | Para qué sirve |
|---|---|---|---|---|
| `ADMIN_EMAIL` | ⚪ | `admin@soluciondigital.dev` | correo real del dueño | Email del super-admin. |
| `ADMIN_PASSWORD` | 🟡 | vacío = `password` | **contraseña fuerte** | Contraseña del super-admin. En producción, si está vacía, el seeder se detiene con error. Si el usuario ya existe, el seeder **no** cambia su contraseña. |

---

## 8. Red Enlace — Cobro por QR

Conector con la API **QR SIMPLE** de Red Enlace (ATC). Lo usa el módulo [Cobros QR](integraciones/cobros-qr/implementacion.md).

- Doc oficial: <https://openhub.redenlace.com.bo/es/products/apis-de-cobro-mediante-qr/cobro-por-qr-simple>
- Se leen en `config/services.php` → clave `enlace`.
- **Mínimo para que funcione:** `ENLACE_CLIENT_ID` + (`ENLACE_CLIENT_SECRET` **o** `ENLACE_BASIC_TOKEN`) + `ENLACE_ESTABLISHMENT_ID`. Si falta algo, el panel `/admin/cobros-qr` muestra un aviso "no configurado" y no deja generar QR.

| Variable | | Sandbox (pruebas) | Producción | Para qué sirve |
|---|---|---|---|---|
| `ENLACE_BASE_URL` | ⚪ | `https://atcgwapitest.redenlace.com.bo/sandbox` | `https://api.redenlace.com.bo` | URL de la API. Por defecto, sandbox. |
| `ENLACE_CLIENT_ID` | 🔴 | el de sandbox | el de producción | Client ID / Consumer Key / "key" de ATC. Va en el header `client_id` de cada llamada y sirve para pedir el token. |
| `ENLACE_CLIENT_SECRET` | 🔴* | el de sandbox | el de producción | Client Secret / Consumer Secret. Con `CLIENT_ID:CLIENT_SECRET` el sistema arma el token Basic del login OAuth. *No hace falta si se usa `ENLACE_BASIC_TOKEN`. **Secreto.** |
| `ENLACE_BASIC_TOKEN` | ⚪ | vacío | vacío | Solo si ATC entregó el token Basic ya armado (texto base64, **sin** la palabra `Basic`). Si está lleno, reemplaza a `CLIENT_ID:CLIENT_SECRET`. **Secreto.** |
| `ENLACE_ESTABLISHMENT_ID` | 🔴 | el de sandbox | el de producción | `idEstablecimiento`: número de comercio registrado en ATC. Obligatorio para generar QR. **Lo entrega ATC** (la doc no publica ninguno). |
| `ENLACE_ESTABLISHMENT_NAME` | ⚪ | `"Solucion Digital"` | nombre registrado | Nombre del establecimiento, tal como está en ATC. |
| `ENLACE_QR_VALIDITY` | ⚪ | `900` | `900` | Segundos que dura cada QR antes de vencer (900 = 15 min). Se manda como `vigencia`. |
| `ENLACE_TOKEN_HEADER` | ⚪ | `access_token` | `access_token` | Cómo se manda el token en las llamadas QR. **Confirmado en sandbox: `access_token`** (el login responde `token_type: "access_token"`). `bearer` = `Authorization: Bearer <token>`, solo si ATC lo cambia. |
| `ENLACE_WEBHOOK_URL` | 🟡 | URL del túnel + `/webhooks/enlace` | vacío | URL **https pública** donde Enlace avisa (callback) que se pagó un QR. **ATC la exige**: el pago se confirma con ese aviso. Vacío = `APP_URL/webhooks/enlace`. En local, Enlace no llega a `localhost`/`127.0.0.1`: hace falta un túnel (ver abajo). Sin aviso, el pago recién se detecta cuando el QR vence (la conciliación consulta `verify` cada 5 min). El panel muestra un aviso si la URL no es https pública. |
| `ENLACE_REFERENCE_PREFIX` | ⚪ | `sd-dev-` | vacío o `prod-` | Prefijo de nuestro número de referencia (`origin_reference` = prefijo + id del pago). El sandbox es compartido: con números cortos ATC responde `REFERENCIA_YA_EXISTE`. El sistema reintenta solo con una referencia más larga, pero el prefijo evita gastar esas llamadas. Falta confirmar que ATC acepta letras; si no, usar un prefijo numérico (ej. `7319`). |
| `ENLACE_TIMEZONE` | ⚪ | `America/La_Paz` | igual | Zona horaria de las fechas que devuelve Enlace (vienen sin zona). |
| `ENLACE_TIMEOUT` | ⚪ | `15` | `15` | Segundos máximos de espera por cada llamada a Enlace. |

### Cómo llenarlas con lo que entregó ATC

ATC puede usar otros nombres. Equivalencias:

| Lo que dice ATC | Variable |
|---|---|
| Client ID, Consumer Key, Key, usuario API | `ENLACE_CLIENT_ID` |
| Client Secret, Consumer Secret, Secret | `ENLACE_CLIENT_SECRET` |
| Authorization Basic, token Basic (base64) | `ENLACE_BASIC_TOKEN` |
| idEstablecimiento, código de comercio | `ENLACE_ESTABLISHMENT_ID` |
| URL sandbox / URL producción | `ENLACE_BASE_URL` |

### Webhook en local (lo exige ATC)

```bash
cloudflared tunnel --url http://127.0.0.1:8000
# copia la URL que imprime, ej: https://xxxx.trycloudflare.com
```

```dotenv
ENLACE_WEBHOOK_URL=https://xxxx.trycloudflare.com/webhooks/enlace
```

Después: `php artisan config:clear`. La URL del túnel cambia cada vez que se reinicia.

### Probar que quedó bien

```bash
php artisan config:clear
php artisan tinker --execute="dump(app(App\Services\CobrosQr\Enlace\EnlaceQrClient::class)->isConfigured());"
# true = credenciales cargadas
```

Después entrar a `/admin/cobros-qr` y generar un QR de prueba (ej. Bs 1).

### Pasar a producción

1. ATC aprueba el sandbox y entrega credenciales de producción.
2. Cambiar `ENLACE_BASE_URL`, `ENLACE_CLIENT_ID`, `ENLACE_CLIENT_SECRET` (o `ENLACE_BASIC_TOKEN`) y `ENLACE_ESTABLISHMENT_ID`.
3. Dejar `ENLACE_WEBHOOK_URL` vacío (usa `APP_URL`, que debe ser HTTPS) y `ENLACE_REFERENCE_PREFIX` vacío o `prod-`.
4. `php artisan config:cache`.

---

## 9. Variables que no se usan hoy

Vienen de la plantilla de Laravel. Se pueden dejar como están.

| Variable | Para qué serviría |
|---|---|
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_USE_PATH_STYLE_ENDPOINT` | Guardar archivos en Amazon S3. |
| `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT` | Usar Redis para caché, cola o sesión. |
| `MEMCACHED_HOST` | Usar Memcached como caché. |
| `APP_MAINTENANCE_STORE` | Guardar el modo mantenimiento en caché (varios servidores). |
| `PHP_CLI_SERVER_WORKERS` | Procesos de `php artisan serve` (no funciona en Windows). |

---

## 10. Plantillas listas

### Local (Windows + Laragon + MySQL)

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=soluciondigital
DB_USERNAME=root
DB_PASSWORD=

MAIL_MAILER=log
ADMIN_PASSWORD=

ENLACE_BASE_URL=https://atcgwapitest.redenlace.com.bo/sandbox
ENLACE_CLIENT_ID=<sandbox>
ENLACE_CLIENT_SECRET=<sandbox>
ENLACE_ESTABLISHMENT_ID=<sandbox>
ENLACE_REFERENCE_PREFIX=sd-dev-
```

### Producción

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://dominio-real

DB_CONNECTION=mysql
DB_HOST=<host>
DB_DATABASE=<base>
DB_USERNAME=<usuario-propio>
DB_PASSWORD=<contraseña-fuerte>

SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true

LOG_STACK=daily
LOG_LEVEL=warning

MAIL_MAILER=smtp
MAIL_HOST=<smtp>
MAIL_PORT=587
MAIL_USERNAME=<cuenta>
MAIL_PASSWORD=<contraseña>
MAIL_FROM_ADDRESS="no-reply@dominio-real"

ADMIN_EMAIL=<correo-real>
ADMIN_PASSWORD=<contraseña-fuerte>

ENLACE_BASE_URL=https://api.redenlace.com.bo
ENLACE_CLIENT_ID=<producción>
ENLACE_CLIENT_SECRET=<producción>
ENLACE_ESTABLISHMENT_ID=<producción>
ENLACE_WEBHOOK_URL=
ENLACE_REFERENCE_PREFIX=
```

Checklist completo de despliegue: [SISTEMA.md § 14](SISTEMA.md#14-despliegue-a-producción).

---

## 11. Problemas comunes

| Síntoma | Causa | Solución |
|---|---|---|
| `No application encryption key has been specified` | `APP_KEY` vacío | `php artisan key:generate` |
| Cambié `.env` y no pasa nada | Config en caché | `php artisan config:clear` |
| `SQLSTATE[HY000] [1049] Unknown database` | La base MySQL no existe | Crearla (HeidiSQL o `CREATE DATABASE soluciondigital`) y `php artisan migrate --seed` |
| `SQLSTATE[HY000] [2002]` | MySQL apagado | Iniciar MySQL en Laragon |
| `Table 'sessions' doesn't exist` | Faltan migraciones | `php artisan migrate` |
| Links o redirects a `localhost` sin puerto | `APP_URL` no coincide | `APP_URL=http://127.0.0.1:8000` |
| Panel Cobros QR dice "no configurado" | Falta alguna `ENLACE_*` mínima | Ver [§ 8](#8-red-enlace--cobro-por-qr) |
| Enlace responde 401 al generar | Header del token | Probar `ENLACE_TOKEN_HEADER=bearer` |
| El QR se pagó pero sigue "pendiente" | No llega el webhook (URL `localhost` o túnel cerrado) | Exponer el webhook con una URL https pública (`ENLACE_WEBHOOK_URL`). Sin aviso, el pago se detecta cuando el QR vence (conciliación cada 5 min, la levanta `composer run dev`) o con el botón ⟳ |
| `429 Too Many Requests` · `Current billing (…) exceeds the maximum quota (100.0)` | Se agotó la cuota de llamadas del sandbox de ATC | Pedirle a ATC que la reinicie o la amplíe. Mientras tanto, no dejar QR abiertos en el panel |
| `REFERENCIA_YA_EXISTE` | El `numeroReferencia` ya se usó en el comercio de sandbox | Poner `ENLACE_REFERENCE_PREFIX` (ej. `sd-dev-`) |
| `The [pcntl] extension is required to run Pail` | `pail` no funciona en Windows | Ya resuelto: `composer run dev` no usa `pail` |
