import type { QrPaymentStatus } from '@/types';

// Clases de color por estado (mismo estilo que los badges de usuarios).
export const statusClasses: Record<QrPaymentStatus, string> = {
    pending: 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
    paid: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
    cancelled: 'bg-muted text-muted-foreground',
    expired: 'bg-muted text-muted-foreground',
    failed: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
    review: 'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-300',
};
