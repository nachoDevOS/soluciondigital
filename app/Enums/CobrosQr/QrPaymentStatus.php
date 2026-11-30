<?php

namespace App\Enums\CobrosQr;

// Estados de un pago QR en la central.
// Los estados de Red Enlace (PENDIENTE, PAGADO, CANCELADO, EXPIRADO, ERROR) se traducen a estos.
enum QrPaymentStatus: string
{
    case Pending = 'pending';     // QR generado, esperando pago
    case Paid = 'paid';           // pago confirmado con Enlace
    case Cancelled = 'cancelled'; // anulado antes de pagarse
    case Expired = 'expired';     // venció sin pago
    case Failed = 'failed';       // Enlace no pudo generar el QR
    case Review = 'review';       // pagado pero con datos que no coinciden: revisar a mano

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Paid => 'Pagado',
            self::Cancelled => 'Anulado',
            self::Expired => 'Vencido',
            self::Failed => 'Falló',
            self::Review => 'En revisión',
        };
    }

    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }

    // Traduce el "estado" que devuelve Enlace.
    public static function fromEnlace(?string $estado): ?self
    {
        return match (strtoupper((string) $estado)) {
            'PENDIENTE' => self::Pending,
            'PAGADO' => self::Paid,
            'CANCELADO' => self::Cancelled,
            'EXPIRADO' => self::Expired,
            'ERROR' => self::Failed,
            default => null,
        };
    }
}
