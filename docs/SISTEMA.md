# Solución Digital: documentación del sistema

> Estado al **2026-11-30**. Revisado contra el código, `composer.lock`, `routes/` y `php artisan route:list`.
> Plan de la próxima funcionalidad grande: [integraciones/cobros-qr/plan.md](integraciones/cobros-qr/plan.md).

## Índice

1. [Qué es](#1-qué-es)
2. [Stack](#2-stack)
3. [Puesta en marcha](#3-puesta-en-marcha)
4. [Estructura de carpetas](#4-estructura-de-carpetas)
5. [Cómo viaja un request](#5-cómo-viaja-un-request)
6. [Rutas](#6-rutas)
7. [Autenticación](#7-autenticación)
8. [Roles y permisos](#8-roles-y-permisos)
9. [Frontend](#9-frontend)
10. [Sitio público](#10-sitio-público)
11. [Base de datos](#11-base-de-datos)
12. [Seguridad](#12-seguridad)
13. [Tests y calidad](#13-tests-y-calidad)
14. [Despliegue a producción](#14-despliegue-a-producción)
15. [Pendientes y observaciones](#15-pendientes-y-observaciones)

---

## 1. Qué es

Un solo proyecto Laravel con tres caras:

| Cara | Para quién | Qué hace |
|---|---|---|
| **Sitio público** (`/`, `/about`, `/contact`) | Clientes potenciales | Presenta a Solución Digital: sistemas SaaS, punto de venta, chatbot, software a medida. Formulario de contacto y WhatsApp. |
| **Panel admin** (`/admin/*`) | Equipo de Solución Digital | Dashboard, usuarios y roles con permisos. |
| **Settings** (`/settings/*`) | Cada usuario logueado | Perfil, contraseña, 2FA, apariencia (claro/oscuro). |

No hay registro público: los usuarios se crean con el seeder o desde la base.

**En curso:** el módulo **Cobros QR** (conector Red Enlace, pagos, webhook, panel `/admin/cobros-qr`) ya está implementado: ver [integraciones/cobros-qr/implementacion.md](integraciones/cobros-qr/implementacion.md). **Siguiente:** convertirlo en la **central de cobros** de los sistemas que Solución Digital alquila (los sistemas cliente), cobrando la mensualidad por QR de Red Enlace. Ver [integraciones/cobros-qr/plan.md](integraciones/cobros-qr/plan.md).

---

## 2. Stack

| Capa | Tecnología | Versión |
|---|---|---|
| Lenguaje backend | PHP | ^8.3 |
| Framework | Laravel | 13.44.1 |
| Puente back/front | Inertia.js (`inertia-laravel` + `@inertiajs/vue3`) | v3 |
| Frontend | Vue 3 + TypeScript | Vue 3.5, TS 5 |
| Build | Vite (con Rolldown) | 8 |
| Estilos | Tailwind CSS + `tw-animate-css` | 4 |
| Componentes | Reka UI (sin estilos) + componentes estilo shadcn-vue en `components/ui/` | Reka 2.6 |
| Iconos / toasts | `lucide-vue-next` / `vue-sonner` | |
| Autenticación | Laravel Fortify | 1.37 |
| Roles y permisos | `spatie/laravel-permission` | 8 |
| Rutas tipadas en TS | Laravel Wayfinder | 0.1 |
| Tests | Pest | 4 |
| Calidad | Pint (PHP), ESLint 9, Prettier, `vue-tsc` | |

**No es una SPA con API.** Inertia hace que Laravel devuelva páginas Vue con sus props directamente, sin endpoints JSON intermedios. La primera API JSON llegará con la central de cobros.

---

## 3. Puesta en marcha

### Primera vez

```bash
composer setup          # composer install, .env, key:generate, migrate, npm install, build
php artisan db:seed     # roles, permisos y el super-admin
composer run dev        # servidor + cola + scheduler + Vite, todo junto
```

`.env` mínimo para desarrollo (partiendo de `.env.example`). Todas las variables explicadas en [ENTORNO.md](ENTORNO.md):

```dotenv
APP_ENV=local
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=mysql         # Laragon; sqlite también sirve en local
ADMIN_EMAIL=admin@soluciondigital.dev
ADMIN_PASSWORD=             # vacío en local = "password"; obligatorio en producción
```

Usuario de desarrollo: `admin@soluciondigital.dev` / `password` (rol `super-admin`).

> Sesión, cola y caché usan el driver `database`: hay que correr `migrate` antes de `composer run dev`.

### Comandos del día a día

| Comando | Qué hace |
|---|---|
| `composer run dev` | Levanta todo en paralelo |
| `composer test` | `config:clear` + Pint en modo chequeo + Pest |
| `composer lint` | Pint corrige el formato PHP |
| `composer ci:check` | ESLint + Prettier + `vue-tsc` + tests (lo que correría un CI) |
| `npm run lint` / `npm run format` | ESLint / Prettier corrigen |
| `npm run types:check` | Chequeo de tipos de Vue/TS |
| `npm run build` | Build de producción en `public/build` |
| `./vendor/bin/pest tests/Feature/SecurityTest.php` | Un solo archivo de tests |

---

## 4. Estructura de carpetas

```
app/
  Actions/Fortify/ResetUserPassword.php     reset de contraseña (Fortify)
  Concerns/                                 reglas de validación compartidas (password, perfil)
  Http/
    Controllers/
      Admin/        DashboardController, UserController, RoleController
      Public/       ContactController
      Settings/     ProfileController, SecurityController
    Middleware/
      HandleAppearance.php       comparte el tema (light/dark/system) con Blade
      HandleInertiaRequests.php  props globales: app name, auth.user, roles, permisos, sidebar
      SecurityHeaders.php        cabeceras de seguridad HTTP
    Requests/Settings/           FormRequests de perfil, contraseña, 2FA
  Models/User.php                HasRoles (Spatie), 2FA (Fortify), MustVerifyEmail
  Providers/
    AppServiceProvider.php       defaults de producción (URL forzada, política de contraseñas)
    FortifyServiceProvider.php   vistas Inertia de auth y rate limiters
bootstrap/app.php                middleware, alias de Spatie, trustHosts
config/                          app.php incluye admin_email / admin_password
database/
  migrations/                    users, cache, jobs, 2FA, tablas de Spatie
  seeders/                       DatabaseSeeder, RolesAndPermissionsSeeder
resources/
  views/app.blade.php            HTML raíz: SEO, JSON-LD, tema, @vite
  views/sitemap.blade.php        /sitemap.xml
  js/
    app.ts                       arranque de Inertia y asignación de layouts
    pages/                       una página Vue por pantalla (ver 9)
    layouts/                     AppLayout, AuthLayout, PublicLayout, settings/Layout
    components/                  componentes propios + admin/ (sidebar, header) + ui/ (base)
    composables/                 useAppearance, usePermissions, useTwoFactorAuth, useInitials, useCurrentUrl
    lib/                         flashToast.ts, utils.ts (cn)
    types/index.ts               todos los tipos TS del proyecto
    routes/ actions/ wayfinder/  GENERADOS por Wayfinder: no editar
routes/
  web.php                        público + admin
  settings.php                   perfil, seguridad, apariencia
tests/Feature/                   Auth, Settings, Dashboard, Security
docs/                            esta documentación
.codex/                          notas de trabajo y guías internas (memoria del proyecto)
```

---

## 5. Cómo viaja un request

```mermaid
flowchart LR
    B[Navegador] -->|GET /admin/users| R[routes/web.php]
    R --> M1[TrustHosts]
    M1 --> M2[Sesión, CSRF, cookies]
    M2 --> M3[auth + verified]
    M3 --> M4["permission:users.view (Spatie)"]
    M4 --> C[UserController::index]
    C -->|"Inertia::render('admin/users/Index', props)"| I[HandleInertiaRequests<br/>agrega auth, roles, permisos]
    I --> SH[SecurityHeaders]
    SH -->|"1ª visita: HTML de app.blade.php<br/>siguientes: JSON de Inertia"| B
    B --> V["app.ts elige layout<br/>AppLayout + pages/admin/users/Index.vue"]
```

1. **Middleware del grupo `web`** (en `bootstrap/app.php`): además de los de Laravel, se agregan `HandleAppearance`, `HandleInertiaRequests`, `AddLinkHeadersForPreloadedAssets` y `SecurityHeaders`. `trustHosts()` rechaza requests con un Host que no sea el de `APP_URL` (desactivado en local y tests).
2. **Cookies sin cifrar:** solo `appearance` y `sidebar_state`, porque las lee JavaScript. `appearance` se valida contra `light|dark|system`.
3. **Props compartidas** (`HandleInertiaRequests::share`), disponibles en toda página con `usePage().props`:

| Prop | Contenido |
|---|---|
| `name` | `config('app.name')` |
| `auth.user` | Usuario logueado sin campos ocultos (password, secretos 2FA, remember_token) |
| `auth.roles` | `['super-admin']`, etc. |
| `auth.permissions` | Todos los permisos (directos + por rol) |
| `sidebarOpen` | Estado del sidebar desde cookie |
| `flash` | Mensajes flash, incluido `toast` |

---

## 6. Rutas

Salida de `php artisan route:list` (sin rutas internas de paquetes).

### Públicas

| Método | Ruta | Nombre | Middleware extra | Qué hace |
|---|---|---|---|---|
| GET | `/` | `home` | | Landing (`public/Welcome`) |
| GET | `/about` | `about` | | `public/About` |
| GET | `/contact` | `contact` | | `public/Contact` |
| POST | `/contact` | `contact.store` | `throttle:5,1` | Valida y responde con toast. **No envía email todavía.** |
| GET | `/sitemap.xml` | `sitemap` | | Sitemap de las 3 páginas públicas |
| GET | `/up` | | | Health check de Laravel |
| ANY | `/dashboard` | | | Redirige a `/admin/dashboard` (Fortify redirige aquí tras login) |

### Panel admin (`auth` + `verified`)

| Método | Ruta | Nombre | Permiso |
|---|---|---|---|
| GET | `/admin/dashboard` | `admin.dashboard` | `dashboard.view` |
| GET | `/admin/users` | `admin.users` | `users.view` |
| GET | `/admin/roles` | `admin.roles` | `roles.view` |
| POST | `/admin/roles` | `admin.roles.store` | `roles.edit` |
| PUT | `/admin/roles/{role}` | `admin.roles.update` | `roles.edit` (el rol `super-admin` no se puede editar) |
| GET | `/admin/cobros-qr` | `admin.cobros-qr.index` | `payments.view` |
| GET | `/admin/cobros-qr/registro` | `admin.cobros-qr.log` | `payments.logs` |
| POST | `/admin/cobros-qr` | `admin.cobros-qr.store` | `payments.create` |
| GET | `/admin/cobros-qr/{uuid}/status` | `admin.cobros-qr.status` | `payments.view` |
| POST | `/admin/cobros-qr/{uuid}/refresh` | `admin.cobros-qr.refresh` | `payments.view` |
| POST | `/admin/cobros-qr/{uuid}/cancel` | `admin.cobros-qr.cancel` | `payments.cancel` |

### Webhooks (`routes/webhooks.php`, sin sesión ni CSRF)

| Método | Ruta | Nombre | Protección |
|---|---|---|---|
| POST | `/webhooks/enlace` | `webhooks.enlace` | Aviso de pago de Red Enlace: **confirma el pago**. Secreto por pago en `X-Webhook-Token` + `throttle:120,1`. Necesita URL https pública |

### Settings

| Método | Ruta | Nombre | Middleware |
|---|---|---|---|
| GET | `/settings` | | redirige a `/settings/profile` |
| GET / PATCH | `/settings/profile` | `profile.edit` / `profile.update` | `auth` |
| DELETE | `/settings/profile` | `profile.destroy` | `auth`, `verified` (pide contraseña) |
| GET | `/settings/security` | `security.edit` | `auth`, `verified`, `password.confirm` |
| PUT | `/settings/password` | `user-password.update` | `auth`, `verified`, `throttle:6,1` |
| GET | `/settings/appearance` | `appearance.edit` | `auth`, `verified` |

### Fortify (autenticación)

| Ruta | Para qué | Límite |
|---|---|---|
| `GET/POST /login` | Login | `throttle:login` = 5/min por email+IP |
| `POST /logout` | Logout | |
| `GET/POST /two-factor-challenge` | Código 2FA tras el login | `throttle:two-factor` = 5/min por sesión |
| `GET/POST /forgot-password` | Pedir link de reset | sin límite por IP (ver 15) |
| `GET /reset-password/{token}`, `POST /reset-password` | Nueva contraseña | |
| `GET /email/verify`, `GET /email/verify/{id}/{hash}` | Verificar email | link firmado, 6/min |
| `POST /email/verification-notification` | Reenviar verificación | 6/min |
| `/user/confirm-password`, `/user/confirmed-password-status` | Reconfirmar contraseña antes de acciones sensibles | |
| `/user/two-factor-*` | Activar, confirmar, desactivar 2FA, QR, códigos de recuperación | requieren `password.confirm` |

En el frontend se usan con helpers tipados de Wayfinder, por ejemplo `loginStore.url()`.

---

## 7. Autenticación

- **Fortify** maneja todo; las vistas son páginas Inertia definidas en `FortifyServiceProvider::configureViews()`.
- **Funciones activas** (`config/fortify.php`): reset de contraseña, verificación de email, 2FA con confirmación y con reconfirmación de contraseña. **Registro desactivado.**
- **Usuario de login:** `email`, guardado en minúsculas.
- **Verificación de email:** `User` implementa `MustVerifyEmail`, así que `verified` exige el email verificado y cambiar el email obliga a verificarlo de nuevo. Necesita `MAIL_*` configurado en producción.
- **Política de contraseñas** (`AppServiceProvider`):
  - en producción: mínimo 12 caracteres, mayúsculas y minúsculas, números, símbolos, y no filtrada en brechas conocidas;
  - fuera de producción: el mínimo por defecto de Laravel.
- **Login dentro de la landing:** `Welcome.vue` tiene un modal de login que hace POST a `/login`, igual que `auth/Login.vue`.
- **Después del login**, Fortify redirige a `/dashboard`, que reenvía a `/admin/dashboard`.

---

## 8. Roles y permisos

Implementado con Spatie. Se crean en `RolesAndPermissionsSeeder` (idempotente, se puede correr varias veces).

### Matriz

| Permiso | `editor` | `admin` | `super-admin` | Se usa en |
|---|:-:|:-:|:-:|---|
| `dashboard.view` | ✅ | ✅ | ✅ | ruta + sidebar |
| `users.view` | | ✅ | ✅ | ruta + sidebar |
| `users.edit` | | ✅ | ✅ | **sin uso todavía** |
| `users.delete` | | | ✅ | **sin uso todavía** |
| `settings.view` | | ✅ | ✅ | **sin uso todavía** (settings solo pide `auth`) |
| `roles.view` | | ✅ | ✅ | ruta + sidebar |
| `roles.edit` | | | ✅ | crear rol / editar permisos |
| `payments.view` | | ✅ | ✅ | Cobros QR: ver, consultar estado |
| `payments.create` | | | ✅ | Cobros QR: generar QR |
| `payments.cancel` | | | ✅ | Cobros QR: anular QR |
| `payments.logs` | | | ✅ | Cobros QR: ver el registro de llamadas a Red Enlace (lo enviado y lo recibido) |

`super-admin` recibe `Permission::all()`: cualquier permiso nuevo que agregue el seeder le llega al volver a correrlo. Su rol **no se puede editar desde la interfaz**, para no perder el acceso a la gestión de roles.

### Cómo se aplica

- **Backend (la protección real):** middleware `permission:xxx` en cada ruta admin. Sin permiso, Spatie responde 403.
- **Frontend (solo visual):** `usePermissions()` lee `auth.permissions` y `auth.roles`:

```ts
const { hasPermission, hasRole } = usePermissions();
if (hasPermission('users.view')) { /* mostrar item */ }
```

`AppSidebar.vue` arma sus grupos *Principal* y *Seguridad* con esto. Ocultar un botón **no** protege nada: toda acción nueva necesita su middleware o policy en el backend.

### Gestión de roles (`/admin/roles`)

- Lista los roles con sus permisos y la cantidad de usuarios.
- `super-admin` puede crear roles (nombre en kebab-case, único) y cambiar los permisos de cualquier rol menos `super-admin`.
- No existe todavía: borrar roles ni asignar roles a usuarios desde la interfaz.

---

## 9. Frontend

### Páginas y layouts

`app.ts` asigna el layout según la carpeta de la página:

| Carpeta | Layout | Páginas |
|---|---|---|
| `pages/public/` | `PublicLayout` (navbar + footer; en `/` lo omite porque la landing trae los suyos) | Welcome, About, Contact |
| `pages/auth/` | `AuthLayout` (centrado, con logo) | Login, ForgotPassword, ResetPassword, VerifyEmail, ConfirmPassword, TwoFactorChallenge |
| `pages/admin/settings/` | `AppLayout` + `settings/Layout` | Profile, Security, Appearance |
| `pages/admin/` (resto) | `AppLayout` (sidebar colapsable, breadcrumbs, Toaster) | dashboard/Index, users/Index, roles/Index |

Las migas de pan (breadcrumbs) se declaran en cada página:

```ts
defineOptions({ layout: { breadcrumbs: [{ title: 'Dashboard', href: '/admin/dashboard' }] } });
```

### Convenciones

- Alias `@/` → `resources/js/`.
- `import type` obligatorio para tipos.
- Todos los tipos viven en `types/index.ts`: `User`, `Auth`, `NavItem`, `BreadcrumbItem`, `FlashToast`, `Appearance`. No tocar `global.d.ts` ni `vue-shims.d.ts`.
- Clases condicionales con `cn()` (`clsx` + `tailwind-merge`).
- `components/ui/` son componentes base (estilo shadcn-vue sobre Reka UI) y están excluidos de ESLint. No se usan librerías de UI con estilos propios.
- `routes/`, `actions/` y `wayfinder/` los genera Wayfinder: no se editan.

### Toasts desde el backend

```php
return back()->with(['toast' => ['type' => 'success', 'message' => 'Guardado']]);
// también: Inertia::flash('toast', [...]);   tipos: success | info | warning | error
```

`lib/flashToast.ts` escucha el evento `flash` de Inertia y lo muestra con `vue-sonner`.

### Tema claro/oscuro

`useAppearance` guarda la preferencia en la cookie `appearance` y en `localStorage`. `app.blade.php` aplica la clase `dark` antes de que cargue Vue, para evitar el parpadeo.

### Agregar un módulo al admin

1. Ruta en `routes/web.php`, dentro del grupo `admin.`, con su `->middleware('permission:modulo.view')`.
2. Permisos nuevos en `RolesAndPermissionsSeeder` y volver a correr el seeder.
3. Controlador en `app/Http/Controllers/Admin/`.
4. Página en `resources/js/pages/admin/<modulo>/Index.vue`.
5. Item en `AppSidebar.vue`, condicionado con `hasPermission()`.
6. Tests de acceso con Pest: con permiso responde 200, sin permiso 403.

---

## 10. Sitio público

### Landing (`pages/public/Welcome.vue`, unas 4200 líneas)

| Sección | `id` | Contenido |
|---|---|---|
| Hero | `inicio` | Propuesta de valor + panel de métricas ilustrativo |
| Proceso | | Pasos de implementación |
| Diagnóstico | | Llamado a WhatsApp |
| SaaS | `saas` | Plataforma (ventas, chatbot, agenda, reportes) |
| Soluciones | `soluciones` | Rubros: restaurantes, retail, farmacia, ferretería, veterinaria |
| Beneficios | `beneficios` | |
| Portafolio | `portafolio` | Casos con filtro por rubro |
| Testimonios | `testimonios` | 3 testimonios (ver 15) |
| Planes | `planes` | Emprende desde Bs 199, Crecimiento desde Bs 349, Distribuidor a medida |
| Contacto | `contacto` | Formulario + modal de login |

- **Formulario de contacto:** POST `/contact` con `name`, `email`, `phone`, `business_type`, `message`. Hoy solo valida y muestra un toast.
- **WhatsApp:** `https://wa.me/59177149775` con mensaje precargado.

### SEO (`resources/views/app.blade.php`)

- **Páginas públicas:** title, description y keywords por página, canonical, Open Graph, Twitter Card, microdata y JSON-LD (`Organization`, `WebSite`, `WebPage`).
- **Admin y auth:** `noindex, nofollow`.
- **Sitemap:** `/sitemap.xml`.

---

## 11. Base de datos

| Tabla | Origen | Uso |
|---|---|---|
| `users` | Laravel + columnas 2FA | Usuarios del panel |
| `password_reset_tokens` | Laravel | Tokens de reset |
| `sessions` | Laravel | Sesiones (driver `database`) |
| `cache`, `cache_locks` | Laravel | Caché (driver `database`) |
| `jobs`, `job_batches`, `failed_jobs` | Laravel | Cola (driver `database`) |
| `permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions` | Spatie | Roles y permisos |
| `qr_payments` | Cobros QR | Cada QR generado en Red Enlace: monto en centavos, referencias, estado, QR, quién pagó |
| `qr_payment_events` | Cobros QR | Registro de cada llamada a Enlace y cada webhook: `endpoint`, `http_status`, `duration_ms`, `request` y `response` (tokens y secretos enmascarados), `user_id` (quién la disparó) |

- **Motor:** SQLite en local, MySQL en producción. Los tests usan SQLite en memoria (`phpunit.xml`).
- **Modelo:** el único modelo propio es `User`. Asignación masiva limitada a `name`, `email` y `password`; ocultos al serializar: `password`, `two_factor_secret`, `two_factor_recovery_codes` y `remember_token`.

---

## 12. Seguridad

### Medidas activas

| Riesgo | Medida | Dónde |
|---|---|---|
| Fuerza bruta en login / 2FA | 5 intentos por minuto | `FortifyServiceProvider` |
| Links de reset apuntando a otro dominio (Host header) | `trustHosts()` + en producción `URL::forceRootUrl(APP_URL)` y `forceScheme('https')` | `bootstrap/app.php`, `AppServiceProvider` |
| Super-admin con contraseña pública | El seeder exige `ADMIN_PASSWORD` en producción y no cambia la contraseña si el admin ya existe | `DatabaseSeeder` |
| Spam en contacto | `throttle:5,1` | `routes/web.php` |
| Cuentas sin email verificado | `MustVerifyEmail` + `verified` en admin | `User` |
| Clickjacking, MIME sniffing | `X-Frame-Options`, CSP `frame-ancestors 'self'`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS sobre https | `SecurityHeaders` |
| Cookie de tema manipulada | Solo acepta `light`, `dark` o `system` | `HandleAppearance` |
| Perder el control de roles | El rol `super-admin` no se puede editar | `RoleController::update` + `roles/Index.vue` |
| Asignación masiva / fuga de secretos | `#[Fillable]` y `#[Hidden]` | `User` |
| Comandos destructivos en producción | `DB::prohibitDestructiveCommands()` | `AppServiceProvider` |
| CSRF | Middleware de Laravel en todo el grupo `web` | |
| Dependencias vulnerables | Actualizadas el 2026-11-30: `composer audit` sin avisos, `npm audit` solo con 3 moderados en `vue-tsc` (herramienta de desarrollo) | |

Los tests de estas medidas están en `tests/Feature/SecurityTest.php`.

### Reglas para código nuevo

- Toda ruta admin nueva lleva `permission:*`. Ocultar el botón no alcanza.
- Validar siempre con `$request->validate()` o un FormRequest, y nunca usar `$request->all()` para crear modelos.
- No usar `v-html` con datos que vengan de usuarios.
- Los secretos van solo en `.env`, que no está en git.
- Correr `composer audit` y `npm audit` antes de cada despliegue.

---

## 13. Tests y calidad

| Archivo | Cubre |
|---|---|
| `Feature/Auth/AuthenticationTest.php` | Login, logout, 2FA, rate limit |
| `Feature/Auth/EmailVerificationTest.php`, `VerificationNotificationTest.php` | Verificación de email |
| `Feature/Auth/PasswordResetTest.php`, `PasswordConfirmationTest.php` | Reset y confirmación de contraseña |
| `Feature/Auth/TwoFactorChallengeTest.php` | Pantalla de 2FA |
| `Feature/Settings/ProfileUpdateTest.php`, `SecurityTest.php` | Perfil, borrar cuenta, contraseña, página de seguridad |
| `Feature/DashboardTest.php` | Acceso al dashboard |
| `Feature/SecurityTest.php` | Cabeceras, throttle de contacto, cookie de tema, protección de super-admin |

**Requisitos para correrlos:** `.env` con `APP_KEY`, y `npm run build` hecho, porque las páginas necesitan `public/build/manifest.json`.

**Estado al 2026-11-30:** 33 de 43 pasan. Los 10 que fallan son **tests desactualizados**, no fallas del sistema:

- 7 usan `route('dashboard')`, que ahora se llama `admin.dashboard`.
- 3 esperan el componente `settings/Security`, que ahora es `admin/settings/Security`.

---

## 14. Despliegue a producción

Checklist antes de publicar:

- [ ] `.env` de producción con:
  ```dotenv
  APP_ENV=production
  APP_DEBUG=false
  APP_URL=https://dominio-real         # trustHosts y los links dependen de esto
  DB_CONNECTION=mysql
  SESSION_SECURE_COOKIE=true
  SESSION_ENCRYPT=true
  ADMIN_PASSWORD=<contraseña fuerte>
  MAIL_MAILER=smtp                     # y el resto de MAIL_*: verificación y reset envían correo
  ```
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] `npm ci && npm run build`
- [ ] `php artisan migrate --force`
- [ ] `php artisan db:seed --force` (solo la primera vez)
- [ ] `php artisan config:cache && php artisan route:cache && php artisan view:cache`
- [ ] Worker de cola corriendo (`php artisan queue:work`) con supervisor o similar.
- [ ] Cron para el scheduler: `* * * * * php artisan schedule:run` (conciliación de Cobros QR cada 5 min: verifica solo los QR vencidos sin aviso).
- [ ] Variables `ENLACE_*` de producción (las entrega ATC después de aprobar el sandbox). `ENLACE_WEBHOOK_URL` vacía: usa `APP_URL/webhooks/enlace`, que tiene que ser https y accesible desde internet.
- [ ] HTTPS activo, y el vhost respondiendo solo al dominio real.
- [ ] `composer audit` y `npm audit` limpios.

---

## 15. Pendientes y observaciones

| # | Tema | Detalle | Prioridad |
|---|---|---|---|
| 1 | Tests desactualizados | 10 tests con rutas y componentes viejos (ver 13) | Alta: sin eso no hay CI confiable |
| 2 | Testimonios de ejemplo en la landing | Nombres, negocios y fotos de `randomuser.me` que no son clientes reales. Publicados como reales afectan la credibilidad y pueden traer problemas legales. Reemplazar por testimonios reales o quitar la sección. | Alta |
| 3 | Contacto no envía correo | `ContactController` tiene un `TODO`: falta el `Mailable` | Media |
| 4 | `/forgot-password` sin límite por IP | Solo aplica el límite del broker (60 s por email) | Media |
| 5 | Permisos sin usar | `users.edit`, `users.delete` y `settings.view` existen pero ninguna ruta los usa | Media (al crear el CRUD de usuarios) |
| 6 | Usuarios solo lectura | No hay alta, edición ni asignación de roles desde el panel | Media |
| 7 | Dashboard | `activeSessions` siempre devuelve 0. "Nuevos este mes" dice "últimos 30 días" pero cuenta el mes calendario | Baja |
| 8 | `Welcome.vue` enorme | Unas 4200 líneas en un archivo; conviene partirlo en componentes por sección | Baja |
| 9 | Archivo `laravel` vacío en la raíz | Está versionado en git y no sirve: borrarlo | Baja |
| 10 | Notas en `.codex/memory.md` desactualizadas | Dicen "no es repo git" y "sin pdo_sqlite"; ambas cosas ya no son ciertas | Baja |
| 11 | Formulario de contacto sin honeypot | Tiene throttle, pero un campo oculto frenaría más bots | Baja |
| 12 | `robots.txt` con el dominio escrito a mano | Apunta a `https://soluciondigital.dev/sitemap.xml`; si cambia el dominio, hay que editarlo | Baja |
| 13 | `components/admin/AppHeader.vue` sin uso | El layout usa siempre la variante con sidebar | Baja |
| 14 | Fuente del panel | Vite carga *Instrument Sans* (Bunny); `CLAUDE.md` habla de *Inter* para la landing. Unificar | Baja |
