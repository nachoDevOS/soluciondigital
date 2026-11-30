<?php

namespace App\Events\CobrosQr;

use App\Models\CobrosQr\QrPayment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

// Se dispara una sola vez cuando un pago QR queda confirmado.
// Aquí se engancharán: marcar la factura pagada, extender la suscripción y avisar al sistema cliente.
class QrPaymentPaid
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly QrPayment $payment) {}
}
