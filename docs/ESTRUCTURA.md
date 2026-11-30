# Estructura del proyecto, archivo por archivo

> Estado al **2026-11-30**. Solo se listan los archivos versionados que importan para desarrollar. `vendor/`, `node_modules/`, `public/build/` y `storage/` se generan o instalan.
> Visión general del sistema: [SISTEMA.md](SISTEMA.md).

Leyenda: ✏️ archivo propio del proyecto (se edita) · 🧩 viene del starter kit de Laravel (se edita con cuidado) · ⚙️ configuración · 🚫 generado (no editar).

## Índice

1. [Raíz](#1-raíz)
2. [Backend: `app/`](#2-backend-app)
3. [Arranque y rutas: `bootstrap/`, `routes/`](#3-arranque-y-rutas)
4. [Configuración: `config/`](#4-configuración-config)
5. [Base de datos: `database/`](#5-base-de-datos-database)
6. [Vistas Blade: `resources/views/`](#6-vistas-blade)
7. [Frontend: `resources/js/`](#7-frontend-resourcesjs)
8. [Estilos y archivos públicos](#8-estilos-y-archivos-públicos)
9. [Tests: `tests/`](#9-tests-tests)
10. [Documentación y notas](#10-documentación-y-notas)
11. [Dónde tocar para…](#11-dónde-tocar-para)

---

## 1. Raíz

| Archivo | Tipo | Para qué |
|---|---|---|
| `composer.json` / `composer.lock` | ⚙️ | Dependencias PHP y scripts (`setup`, `dev`, `test`, `lint`, `ci:check`) |
| `package.json` / `package-lock.json` | ⚙️ | Dependencias JS y scripts (`dev`, `build`, `lint`, `format`, `types:check`) |
| `vite.config.ts` | ⚙️ | Plugins: Laravel (entradas `app.css` y `app.ts`, fuente *Instrument Sans* desde Bunny), Inertia, Tailwind, Vue, Wayfinder (con `formVariants`) |
| `tsconfig.json` | ⚙️ | TypeScript; define el alias `@/` → `resources/js/` |
| `eslint.config.js` | ⚙️ | Reglas de ESLint; excluye `components/ui/` y los archivos generados |
| `.prettierrc` / `.prettierignore` | ⚙️ | Formato del frontend (con el plugin de orden de clases de Tailwind) |
| `pint.json` | ⚙️ | Formato PHP (Laravel Pint) |
| `phpunit.xml` | ⚙️ | Entorno de tests: `APP_ENV=testing`, SQLite en memoria |
| `components.json` | ⚙️ | Configuración estilo shadcn-vue para generar componentes en `components/ui/` |
| `pnpm-workspace.yaml` | ⚙️ | Solo para pnpm (hoisting de `@inertiajs/core`); con npm no se usa |
| `.env.example` | ⚙️ | Plantilla de variables. Incluye `ADMIN_EMAIL` y `ADMIN_PASSWORD` y las notas de producción |
| `.editorconfig`, `.gitattributes`, `.gitignore`, `.npmrc` | ⚙️ | Editor, git y npm |
| `artisan` | 🧩 | CLI de Laravel |
| `README.md` | ✏️ | Instalación paso a paso (requisitos, comandos) |
| `CLAUDE.md`, `AGENTS.md` | ✏️ | Instrucciones para los asistentes de IA (Claude Code, Codex) |
| `laravel` | — | **Archivo vacío sin uso: borrar** |

---

## 2. Backend: `app/`

### `app/Http/Controllers/`

| Archivo | Tipo | Qué hace |
|---|---|---|
| `Controller.php` | 🧩 | Clase base vacía |
| `Admin/DashboardController.php` | ✏️ | `index`: total de usuarios, nuevos del mes y `activeSessions` (hoy fijo en 0) → `admin/dashboard/Index` |
| `Admin/UserController.php` | ✏️ | `index`: usuarios paginados de a 15, los más nuevos primero → `admin/users/Index` |
| `Admin/RoleController.php` | ✏️ | `index`: roles con sus permisos y cantidad de usuarios, más la lista de todos los permisos. `store`: crea un rol (kebab-case, único) con permisos. `update`: cambia los permisos de un rol (bloquea `super-admin`) |
| `Public/ContactController.php` | ✏️ | `store`: valida el formulario de contacto y responde con un toast. Tiene un `TODO` para enviar el correo |
| `Settings/ProfileController.php` | 🧩 | `edit`, `update` (si cambia el email, se pierde la verificación), `destroy` (borra la cuenta y cierra la sesión) |
| `Settings/SecurityController.php` | 🧩 | `edit`: estado del 2FA (pide reconfirmar la contraseña). `update`: cambia la contraseña |

### `app/Http/Middleware/`

| Archivo | Tipo | Qué hace |
|---|---|---|
| `HandleInertiaRequests.php` | ✏️ | Props globales para todas las páginas: `name`, `auth.user`, `auth.roles`, `auth.permissions`, `sidebarOpen` |
| `HandleAppearance.php` | ✏️ | Lee la cookie `appearance`, la valida (`light`, `dark`, `system`) y la comparte con Blade |
| `SecurityHeaders.php` | ✏️ | Agrega `X-Frame-Options`, CSP `frame-ancestors`, `nosniff`, `Referrer-Policy`, `Permissions-Policy` y HSTS (solo sobre https) |

### `app/Http/Requests/Settings/`

| Archivo | Qué valida |
|---|---|
| `ProfileUpdateRequest.php` | Nombre y email únicos (ignorando al propio usuario) |
| `ProfileDeleteRequest.php` | La contraseña actual, antes de borrar la cuenta |
| `PasswordUpdateRequest.php` | La contraseña actual + la nueva confirmada, con la política de `Password::defaults()` |
| `TwoFactorAuthenticationRequest.php` | Sin reglas; usa `InteractsWithTwoFactorState` de Fortify |

### Resto de `app/`

| Archivo | Tipo | Qué hace |
|---|---|---|
| `Models/User.php` | ✏️ | Traits `HasRoles` (Spatie), `TwoFactorAuthenticatable` (Fortify), `Notifiable`. Implementa `MustVerifyEmail`. `#[Fillable]`: name, email, password. `#[Hidden]`: password, secretos de 2FA, remember_token |
| `Concerns/PasswordValidationRules.php` | 🧩 | Reglas reutilizables: `passwordRules()` y `currentPasswordRules()` |
| `Concerns/ProfileValidationRules.php` | 🧩 | Reglas reutilizables de nombre y email |
| `Actions/Fortify/ResetUserPassword.php` | 🧩 | Lo que hace Fortify al resetear la contraseña |
| `Providers/AppServiceProvider.php` | ✏️ | Fechas inmutables. En producción: URL forzada a `APP_URL` + https, prohíbe comandos destructivos y aplica una política de contraseñas estricta |
| `Providers/FortifyServiceProvider.php` | 🧩 | Cada pantalla de auth → su página Inertia. Rate limiters `login` y `two-factor` |

---

## 3. Arranque y rutas

| Archivo | Tipo | Qué hace |
|---|---|---|
| `bootstrap/app.php` | ✏️ | Registra las rutas `web`, `console` y `/up`. Middleware: cookies sin cifrar (`appearance`, `sidebar_state`), `trustHosts()`, agrega al grupo `web` Appearance, Inertia, LinkHeaders y SecurityHeaders. Alias de Spatie: `role`, `permission`, `role_or_permission` |
| `bootstrap/providers.php` | 🧩 | Lista de service providers |
| `routes/web.php` | ✏️ | Sitio público, `/sitemap.xml`, `POST /contact` (con throttle), el grupo `admin.` con permisos, y la redirección de `/dashboard` |
| `routes/settings.php` | 🧩 | Perfil, seguridad, contraseña y apariencia |
| `routes/console.php` | 🧩 | Solo el comando de ejemplo `inspire`. Aquí irán las tareas programadas de la central de cobros |

Tabla completa de rutas: [SISTEMA.md § 6](SISTEMA.md#6-rutas).

---

## 4. Configuración: `config/`

| Archivo | Lo importante |
|---|---|
| `app.php` | `name`, `url`, más las claves propias `admin_email` y `admin_password` (desde `.env`, las usa el seeder) |
| `auth.php` | Guard `web`, broker de contraseñas `users` (token de 60 min, 60 s de espera entre pedidos) |
| `fortify.php` | Funciones activas (reset, verificación de email, 2FA con confirmación), `home` = `/dashboard`, limiters |
| `permission.php` | Configuración de Spatie (nombres de tablas, caché de permisos) |
| `inertia.php` | Configuración de Inertia (SSR desactivado) |
| `session.php` | Driver `database`. `secure`, `encrypt` y `same_site` salen del `.env` |
| `database.php`, `cache.php`, `queue.php` | Conexiones; caché y cola en `database` |
| `mail.php` | En local `MAIL_MAILER=log` (los correos van a `storage/logs`) |
| `services.php` | Credenciales de servicios externos. **Aquí irá `enlace`** para Red Enlace |
| `filesystems.php`, `logging.php` | Por defecto |

---

## 5. Base de datos: `database/`

| Archivo | Qué crea o hace |
|---|---|
| `migrations/0001_01_01_000000_create_users_table.php` | `users`, `password_reset_tokens`, `sessions` |
| `migrations/0001_01_01_000001_create_cache_table.php` | `cache`, `cache_locks` |
| `migrations/0001_01_01_000002_create_jobs_table.php` | `jobs`, `job_batches`, `failed_jobs` |
| `migrations/2025_08_14_170933_add_two_factor_columns_to_users_table.php` | `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at` |
| `migrations/2026_06_08_012911_create_permission_tables.php` | Las 5 tablas de Spatie |
| `factories/UserFactory.php` | Usuarios falsos para tests; `->unverified()` y `->withTwoFactor()` |
| `seeders/RolesAndPermissionsSeeder.php` | 7 permisos y 3 roles (`editor`, `admin`, `super-admin`) |
| `seeders/DatabaseSeeder.php` | Llama al seeder de roles y crea el super-admin con `ADMIN_EMAIL` y `ADMIN_PASSWORD`. Si ya existe, no cambia su contraseña |

---

## 6. Vistas Blade

| Archivo | Qué hace |
|---|---|
| `resources/views/app.blade.php` | HTML raíz de toda la app. En las páginas públicas arma el SEO (title, description, OG, Twitter, JSON-LD); en el resto pone `noindex`. Script del tema oscuro antes de cargar Vue, fondo inicial y `@vite` |
| `resources/views/sitemap.blade.php` | XML del sitemap |

---

## 7. Frontend: `resources/js/`

### Entrada

| Archivo | Qué hace |
|---|---|
| `app.ts` | Crea la app Inertia, define el título (`"Página - Solución Digital"`), **elige el layout según la carpeta de la página**, inicializa el tema y los toasts |

### `pages/` (una por pantalla, el nombre lo usa `Inertia::render`)

| Página | Ruta | Qué muestra |
|---|---|---|
| `public/Welcome.vue` | `/` | Landing completa (unas 4200 líneas): hero, proceso, SaaS, soluciones, beneficios, portafolio con filtro, testimonios, planes, contacto y modal de login |
| `public/About.vue` | `/about` | Quiénes somos |
| `public/Contact.vue` | `/contact` | Página de contacto |
| `auth/Login.vue` | `/login` | Login |
| `auth/TwoFactorChallenge.vue` | `/two-factor-challenge` | Código 2FA o código de recuperación |
| `auth/ForgotPassword.vue` | `/forgot-password` | Pedir link de reset |
| `auth/ResetPassword.vue` | `/reset-password/{token}` | Nueva contraseña |
| `auth/VerifyEmail.vue` | `/email/verify` | Aviso de verificación + reenviar |
| `auth/ConfirmPassword.vue` | `/user/confirm-password` | Reconfirmar la contraseña |
| `admin/dashboard/Index.vue` | `/admin/dashboard` | 3 tarjetas de métricas |
| `admin/users/Index.vue` | `/admin/users` | Tabla de usuarios con paginación |
| `admin/roles/Index.vue` | `/admin/roles` | Roles, permisos y modal de crear/editar (solo con `roles.edit`; nunca para `super-admin`) |
| `admin/settings/Profile.vue` | `/settings/profile` | Nombre, email, borrar cuenta |
| `admin/settings/Security.vue` | `/settings/security` | Cambiar contraseña, activar 2FA |
| `admin/settings/Appearance.vue` | `/settings/appearance` | Claro, oscuro o sistema |

### `layouts/`

| Archivo | Lo usa | Qué tiene |
|---|---|---|
| `AppLayout.vue` | `pages/admin/**` | `AppShell` + `AppSidebar` + `AppContent` + breadcrumbs + Toaster |
| `AuthLayout.vue` | `pages/auth/**` | Tarjeta centrada con logo |
| `PublicLayout.vue` | `pages/public/**` | Navbar + footer. En `/` no los dibuja, porque la landing trae los suyos |
| `settings/Layout.vue` | `pages/admin/settings/**` | Menú lateral de settings, dentro de `AppLayout` |

### `components/admin/` (estructura del panel)

| Archivo | Qué es |
|---|---|
| `AppShell.vue` | Contenedor raíz del panel (proveedor del sidebar) |
| `AppSidebar.vue` | Sidebar: grupos *Principal* (Dashboard) y *Seguridad* (Usuarios, Roles), filtrados con `hasPermission()`. **Aquí se agregan los módulos nuevos** |
| `AppSidebarHeader.vue` | Barra superior con el botón del sidebar y los breadcrumbs |
| `AppContent.vue` | Área de contenido principal |
| `AppHeader.vue` | Variante con navegación arriba en vez de sidebar. **Hoy no se usa** |
| `AppFooter.vue` | Pie del panel |
| `Breadcrumbs.vue` | Migas de pan |
| `NavMain.vue` / `NavFooter.vue` | Listas de items del sidebar |
| `NavUser.vue`, `UserInfo.vue`, `UserMenuContent.vue` | Avatar, nombre y menú del usuario (settings, logout) |

### `components/` (reutilizables propios)

| Archivo | Qué es |
|---|---|
| `AppLogo.vue` / `AppLogoIcon.vue` | Logo completo / solo el ícono |
| `Heading.vue` | Título + descripción de una sección |
| `InputError.vue` | Mensaje de error bajo un input |
| `PasswordInput.vue` | Input de contraseña con mostrar/ocultar |
| `TextLink.vue` | Link de texto con estilo |
| `AlertError.vue` | Alerta de error |
| `AppearanceTabs.vue` | Selector claro/oscuro/sistema |
| `DeleteUser.vue` | Bloque "borrar mi cuenta" con confirmación |
| `TwoFactorSetupModal.vue` | Modal para activar el 2FA (QR + código) |
| `TwoFactorRecoveryCodes.vue` | Ver y regenerar los códigos de recuperación |
| `PlaceholderPattern.vue` | Patrón de relleno para espacios vacíos |

### `components/ui/` 🧩 (componentes base, estilo shadcn-vue sobre Reka UI, excluidos de ESLint)

`alert`, `avatar`, `badge`, `breadcrumb`, `button`, `card`, `checkbox`, `collapsible`, `dialog`, `dropdown-menu`, `input`, `input-otp`, `label`, `navigation-menu`, `select`, `separator`, `sheet`, `sidebar`, `skeleton`, `sonner`, `spinner`, `table`, `tooltip`.

Cada carpeta tiene sus `.vue` y un `index.ts` que exporta los componentes y sus variantes (`class-variance-authority`). Se importan así: `import { Button } from '@/components/ui/button'`.

### `composables/`

| Archivo | Para qué |
|---|---|
| `usePermissions.ts` | `hasPermission`, `hasRole`, `hasAnyPermission`, `hasAnyRole` (leen `auth` de las props) |
| `useAppearance.ts` | Tema: guarda en la cookie y en `localStorage`, y aplica la clase `dark` |
| `useTwoFactorAuth.ts` | Pide el QR, la clave y los códigos de recuperación del 2FA |
| `useCurrentUrl.ts` | Saber si una URL es la actual (item activo del menú) |
| `useInitials.ts` | Iniciales del nombre para el avatar |

### `lib/` y `types/`

| Archivo | Para qué |
|---|---|
| `lib/utils.ts` | `cn()` = `clsx` + `tailwind-merge` |
| `lib/flashToast.ts` | Escucha el evento `flash` de Inertia y muestra el toast con `vue-sonner` |
| `types/index.ts` | **Todos los tipos**: `User`, `Auth`, `NavItem`, `BreadcrumbItem`, `FlashToast`, `Appearance`, `TwoFactorConfigContent` |
| `types/global.d.ts`, `types/vue-shims.d.ts` | Declaraciones de módulos: no tocar |

### Generados por Wayfinder 🚫

`resources/js/routes/`, `resources/js/actions/`, `resources/js/wayfinder/`: helpers tipados de rutas y controladores, por ejemplo `loginStore.url()`. Se regeneran con Vite y están en `.gitignore`.

---

## 8. Estilos y archivos públicos

| Archivo | Para qué |
|---|---|
| `resources/css/app.css` | Tailwind v4 (`@import "tailwindcss"`), variables de color del tema claro y oscuro, `tw-animate-css` |
| `public/index.php`, `public/.htaccess` | Punto de entrada del servidor web |
| `public/robots.txt` | Bloquea `/admin`, `/settings` y las rutas de auth. Apunta al sitemap de `soluciondigital.dev` (dominio fijo) |
| `public/image/logo.png`, `public/image/icono.png` | Logo para SEO/OG y favicon |
| `public/favicon.*`, `public/apple-touch-icon.png` | Íconos |

---

## 9. Tests: `tests/`

| Archivo | Qué prueba |
|---|---|
| `Pest.php` | Configura Pest: `TestCase` + `RefreshDatabase` para los tests de Feature |
| `TestCase.php` | Clase base |
| `Feature/Auth/AuthenticationTest.php` | Login, login con 2FA, contraseña incorrecta, logout, rate limit |
| `Feature/Auth/EmailVerificationTest.php` | Verificar email, hash inválido, usuario ya verificado |
| `Feature/Auth/VerificationNotificationTest.php` | Reenvío de la verificación |
| `Feature/Auth/PasswordResetTest.php` | Pedir link, resetear con token válido o inválido |
| `Feature/Auth/PasswordConfirmationTest.php` | Pantalla de reconfirmar contraseña |
| `Feature/Auth/TwoFactorChallengeTest.php` | Pantalla del 2FA |
| `Feature/Settings/ProfileUpdateTest.php` | Editar perfil, email, borrar cuenta |
| `Feature/Settings/SecurityTest.php` | Página de seguridad, cambiar contraseña |
| `Feature/DashboardTest.php` | Invitado redirigido, usuario entra al dashboard |
| `Feature/SecurityTest.php` | Cabeceras de seguridad, throttle de contacto, cookie de tema, protección de `super-admin` |
| `Feature/ExampleTest.php`, `Unit/ExampleTest.php` | Ejemplos del starter kit |

Hay 10 tests desactualizados: ver [SISTEMA.md § 13](SISTEMA.md#13-tests-y-calidad).

---

## 10. Documentación y notas

| Ubicación | Contenido |
|---|---|
| `docs/README.md` | Índice de la documentación |
| `docs/SISTEMA.md` | Visión general: stack, rutas, auth, permisos, seguridad, despliegue, pendientes |
| `docs/ESTRUCTURA.md` | Este archivo |
| `docs/integraciones/` | Una carpeta por integración externa, con su plan (`plan.md`) y su página visual (`index.html`) |
| `docs/integraciones/cobros-qr/` | Central de cobros QR con Red Enlace: `plan.md`, `implementacion.md` (archivos del módulo y cómo probar) e `index.html` (diagramas interactivos) |
| `.codex/memory.md`, `.codex/implementation.md` | Notas de trabajo de Codex (decisiones, historial) |
| `.codex/*-guide.md` | Guías de aprendizaje: layout del admin, estructura de Vue, landing |
| `CLAUDE.md` | Instrucciones para Claude Code |

---

## 11. Dónde tocar para…

| Quiero… | Archivos |
|---|---|
| Agregar un módulo al admin | `routes/web.php` → `Controllers/Admin/` → `pages/admin/<modulo>/Index.vue` → `AppSidebar.vue` → permisos en `RolesAndPermissionsSeeder.php` → test |
| Agregar un permiso | `RolesAndPermissionsSeeder.php` (y volver a correr el seeder), luego `->middleware('permission:…')` en la ruta |
| Cambiar textos o secciones de la landing | `pages/public/Welcome.vue` (los arrays `plans`, `testimonials`, `filters`… están arriba, en el `<script>`) |
| Cambiar SEO / meta tags | `resources/views/app.blade.php` |
| Cambiar colores del tema | `resources/css/app.css` |
| Agregar una prop global para todas las páginas | `HandleInertiaRequests::share()` + su tipo en `types/index.ts` |
| Mostrar un toast desde PHP | `back()->with(['toast' => [...]])` |
| Cambiar los límites de login | `FortifyServiceProvider::configureRateLimiting()` |
| Agregar una cabecera de seguridad | `app/Http/Middleware/SecurityHeaders.php` |
| Configurar un servicio externo (Enlace, correo) | `.env` + `config/services.php` / `config/mail.php` |
| Programar una tarea | `routes/console.php` con `Schedule::…` |
| Agregar un webhook de otro servicio | `routes/webhooks.php` (fuera del grupo `web`) |
| Tocar Cobros QR | Subcarpeta `CobrosQr` en controladores, modelos, servicios, enums, eventos y comandos; vista en `pages/admin/cobros-qr/`. Lista completa: [implementacion.md](integraciones/cobros-qr/implementacion.md) |
