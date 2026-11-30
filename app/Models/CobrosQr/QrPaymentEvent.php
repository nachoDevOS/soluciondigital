<?php

namespace App\Models\CobrosQr;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de un pago QR. Tipos:
 * - token, generate, verify, cancel: llamada a Red Enlace (request + response).
 * - webhook, webhook_rejected: aviso recibido de Red Enlace (request + nuestra response).
 * - reference_taken, error: notas internas (payload).
 */
class QrPaymentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'qr_payment_id', 'user_id', 'type', 'endpoint', 'http_status', 'duration_ms', 'payload', 'request', 'response',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'request' => 'array',
            'response' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(QrPayment::class, 'qr_payment_id');
    }
}
