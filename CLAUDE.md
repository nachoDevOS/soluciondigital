# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Caveman Mode
- Ingeniero senior. Ultra-terso, técnico, directo.
- Prohibido: introducciones, relleno, agradecimientos.
- Formato: código y comandos primero.
- Sin info suficiente: pregunta breve. Con info: ejecuta.

## Stack

Laravel 13 + Inertia.js v3 + Vue 3 (TypeScript) + Tailwind CSS v4 + Laravel Fortify + Reka UI (headless). Sin librerías de UI con estilos (no PrimeVue, Vuetify, etc.).

## Comandos

```bash
composer setup      # primera instalación
composer run dev    # serve + queue + schedule:work + Vite (sin pail: no corre en Windows)
composer test       # config:clear + pint:check + pest
composer lint       # Pint auto-corrige
composer ci:check   # lint + format + types + tests completo

npm run lint        # ESLint auto-corrige
npm run format      # Prettier auto-corrige
npm run types:check # vue-tsc sin emitir

./vendor/bin/pest tests/Feature/Auth/LoginTest.php  # test único
```

## Arquitectura

### Secciones

| Sección | URL | Middleware | Layout |
|---|---|---|---|
| Público | `/`, `/about`, `/contact` | — | `PublicLayout.vue` |
| Auth | `/login`, etc. | — | `AuthLayout.vue` |
| Admin | `/admin/*` | `auth + verified` | `AppLayout.vue` |
| Settings | `/settings/*` | `auth` | `AppLayout` + `settings/Layout.vue` |

### Layouts (`resources/js/layouts/`)

```
AppLayout.vue          ← sidebar colapsable (Reka UI) + breadcrumbs + Toaster
AuthLayout.vue         ← centrado, con logo, sin sidebar
PublicLayout.vue       ← navbar + footer público (pure Vue + Tailwind)
settings/Layout.vue    ← anidado dentro de AppLayout, nav lateral de settings
```

### Asignación automática de layouts (`app.ts`)

```
public/*             → PublicLayout
auth/*               → AuthLayout
admin/settings/*     → [AppLayout, settings/Layout]
admin/*  (resto)     → AppLayout
```

### Rutas (`routes/web.php`)

```
GET  /               → public/Welcome.vue
GET  /about          → public/About.vue
GET  /contact        → public/Contact.vue
POST /contact        → ContactController@store
GET  /admin/dashboard → admin/dashboard/Index.vue    (auth+verified)
GET  /admin/users     → admin/users/Index.vue        (auth+verified, permission:users.view)
GET  /admin/roles     → admin/roles/Index.vue        (permission:roles.view; POST/PUT roles.edit)
/settings/*           → routes/settings.php → admin/settings/*.vue
```

Fortify gestiona login, 2FA, reset y verificación. **Registro desactivado** — usuarios solo via `php artisan db:seed`.
Dev: `admin@soluciondigital.dev` / `password`.

### Estructura de páginas (`resources/js/pages/`)

```
pages/
  public/                ← landing (Welcome.vue), about, contact
  auth/                  ← login, 2FA, reset, verify
  admin/
    dashboard/           ← panel principal (Index.vue)
    users/               ← gestión de usuarios (Index.vue)
    settings/            ← perfil, seguridad, apariencia
```

### Agregar sección al admin

1. Ruta en `routes/web.php` bajo grupo `admin.`
2. Controlador en `app/Http/Controllers/Admin/`
3. Página en `resources/js/pages/admin/<modulo>/`
4. Item en `mainNavItems` de `AppSidebar.vue`

### Tipos (`resources/js/types/index.ts`)

Todos los tipos en un solo archivo: `User`, `Auth`, `BreadcrumbItem`, `NavItem`, `FlashToast`, `Appearance`.
`global.d.ts` y `vue-shims.d.ts` son declaraciones de módulo — no tocar.

### Flash toasts

```php
return back()->with(['toast' => ['type' => 'success', 'message' => 'OK']]);
// tipos: success | info | warning | error
```

`lib/flashToast.ts` escucha el evento `flash` de Inertia y lo pasa a `vue-sonner`.

### Rutas tipadas

`resources/js/routes/` — auto-generado por Wayfinder. No editar manualmente.

### Vista Pública (`pages/public/Welcome.vue`)

Landing corporativa de **Solución Digital** (SaaS, punto de venta, chatbot, software a medida). Antes fue VetCare; ya no.

- **Secciones:** Hero → Proceso → Diagnóstico WhatsApp → SaaS → Soluciones → Beneficios → Portafolio → Testimonios → Planes → Contacto (+ modal login)
- **Formulario:** POST `/contact` via Inertia (`throttle:5,1`), campos: `name`, `email`, `phone`, `business_type`, `message`. No envía email aún (TODO).
- **Sin dependencias externas** — solo Lucide icons + vue-sonner

Stitch project ID: `1229533722980827420` (privado, key en `.env` / config local)

- **Breakpoints responsive:**
  - `≤900px` — nav colapsable, hero 1 columna, proof-grid 1 col
  - `641–900px` — proof-grid 2 cols (tablet)
  - `≤640px` — hero-stats 3 cols, testimonials/solutions forzado 1 col
  - `≤480px` — nav oculta "Iniciar sesión" (accesible desde menú), hero h1 30px, sections padding reducido

### Roles y permisos (Spatie)

Roles `editor`, `admin`, `super-admin` en `RolesAndPermissionsSeeder`. Rutas admin protegidas con `->middleware('permission:x.view')`. Frontend: `usePermissions()` solo oculta UI, no protege. Rol `super-admin` no editable desde UI.

### Seguridad

`SecurityHeaders` middleware, `trustHosts()`, URL forzada a `APP_URL` en producción, seeder exige `ADMIN_PASSWORD` en producción, `User implements MustVerifyEmail`. Tests en `tests/Feature/SecurityTest.php`.

### Integraciones / módulos

Cada integración usa las carpetas estándar de Laravel con subcarpeta propia (`app/Http/Controllers/CobrosQr/`, `app/Models/CobrosQr/`, `app/Services/CobrosQr/`, `pages/admin/cobros-qr/`…). Migraciones en `database/migrations`, permisos en `RolesAndPermissionsSeeder`, rutas en `routes/<modulo>.php` incluido desde `web.php`, webhooks en `routes/webhooks.php` (fuera de `web`).

Cobros QR (Red Enlace): `docs/integraciones/cobros-qr/implementacion.md`.

### Documentación

`docs/` — `SISTEMA.md` (visión general), `ESTRUCTURA.md` (archivo por archivo), `ENTORNO.md` (cada variable de `.env`; actualizar al agregar una), `integraciones/<nombre>/` (plan.md + implementacion.md + index.html por integración; `cobros-qr/` = central de cobros QR Red Enlace para sistemas cliente: conector/webhook/panel hechos y probados en sandbox; el webhook confirma el pago y `verify` es solo plan B para QR vencidos sin aviso (pedido de ATC); faltan clientes/facturas/API). Actualizar al agregar módulos, rutas, tablas o permisos.

## Convenciones

**PHP:** PSR-4 (`App\` → `app/`), Pint, Pest. SQLite local, MySQL producción. Session/queue/cache usan driver `database` — correr `migrate` antes de `dev`.

**Frontend:** alias `@/` → `resources/js/`. `import type` obligatorio para tipos. `cn()` (`clsx` + `tailwind-merge`) para clases condicionales. `components/ui/` excluido de ESLint.
