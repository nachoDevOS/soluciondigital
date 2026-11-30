import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from 'lucide-vue-next';

// Usuario y autenticación
export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

// Auth es el objeto que llega en $page.props.auth desde HandleInertiaRequests.php.
// Está disponible en cualquier componente Vue con: usePage().props.auth
export type Auth = {
    // El usuario logueado. Coincide con los campos del modelo User de Laravel
    // (excluyendo los campos hidden: password, 2FA secrets, remember_token).
    user: User;

    // NUEVO: array de nombres de roles del usuario.
    // Ejemplo: ['super-admin'] o ['admin'] o ['editor']
    // Viene de $user->getRoleNames() en el middleware.
    // Array vacío [] si no hay usuario logueado.
    roles: string[];

    // NUEVO: array con TODOS los permisos del usuario (directos + heredados del rol).
    // Ejemplo: ['dashboard.view', 'users.view', 'users.edit', 'settings.view']
    // Viene de $user->getAllPermissions()->pluck('name') en el middleware.
    // Array vacío [] si no hay usuario logueado.
    permissions: string[];
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};

// Navegación (sidebar y breadcrumbs)
export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
};

// UI y apariencia
export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';
export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

// Cobros QR (Red Enlace). Coinciden con App\Http\Controllers\CobrosQr\QrPaymentController::present().
export type QrPaymentStatus = 'pending' | 'paid' | 'cancelled' | 'expired' | 'failed' | 'review';

export type QrPayment = {
    uuid: string;
    amount: string; // "300.00"
    currency: string; // "BOB"
    description: string;
    status: QrPaymentStatus;
    status_label: string;
    origin_reference: string | null;
    enlace_reference: string | null;
    expires_at: string | null;
    paid_at: string | null;
    payer_name: string | null;
    payer_bank: string | null;
    created_at: string | null;
    created_by: string | null;
    qr_image: string | null; // PNG base64, solo en la consulta de estado y si está pendiente
};

export type EnlaceInfo = {
    configured: boolean;
    environment: 'sandbox' | 'producción';
    validity: number; // segundos
    webhook_url: string; // URL que se manda a Enlace para avisar el pago
    webhook_public: boolean; // false = ATC no puede llegar (localhost / http)
};

export type QrPaymentLogEntry = {
    id: number;
    created_at: string | null;
    type: string; // token | generate | verify | cancel | webhook | webhook_rejected | reference_taken | error
    type_label: string;
    direction: 'out' | 'in' | 'note'; // out = llamamos a Red Enlace · in = Red Enlace nos avisó · note = nota interna
    method: string | null;
    path: string | null;
    url: string | null;
    http_status: number | null;
    result: 'ok' | 'error' | 'note';
    duration_ms: number | null;
    who: string;
    payment: { uuid: string; origin_reference: string | null; enlace_reference: string | null } | null;
    request_headers: Record<string, string | null> | null;
    request_body: unknown;
    response_body: unknown;
    payload: unknown;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: Array<{ url: string | null; label: string; active: boolean }>;
};
