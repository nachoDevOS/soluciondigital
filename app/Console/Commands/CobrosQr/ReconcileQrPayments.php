<?php

namespace App\Console\Commands\CobrosQr;

use App\Enums\CobrosQr\QrPaymentStatus;
use App\Models\CobrosQr\QrPayment;
use App\Services\CobrosQr\QrPaymentService;
use Illuminate\Console\Command;

// Conciliación (plan B del webhook): ATC pide verificar SOLO si el aviso no llegó.
// Por eso se consulta verify únicamente para los QR pendientes que ya vencieron sin aviso,
// una vez por QR (después quedan pagados o vencidos). Programado cada 5 minutos.
class ReconcileQrPayments extends Command
{
    protected $signature = 'qr-payments:reconcile';

    protected $description = 'Verifica en Red Enlace los QR vencidos sin aviso de pago y los cierra';

    public function handle(QrPaymentService $service): int
    {
        $checked = 0;

        QrPayment::query()
            ->where('status', QrPaymentStatus::Pending)
            ->where('created_at', '>=', now()->subDays(2))
            ->where('expires_at', '<=', now()->subMinutes(2)) // margen por si el aviso viene en camino
            ->orderBy('id')
            ->each(function (QrPayment $payment) use ($service, &$checked) {
                $before = $payment->status;
                $payment = $service->refresh($payment);
                $checked++;

                if ($payment->status !== $before) {
                    $this->line("{$payment->origin_reference}: {$before->value} -> {$payment->status->value}");
                }
            });

        // Pendientes muy viejos que Enlace ya no reconoce: se vencen sin consultar.
        QrPayment::query()
            ->where('status', QrPaymentStatus::Pending)
            ->where('created_at', '<', now()->subDays(2))
            ->update(['status' => QrPaymentStatus::Expired]);

        $this->info("Pagos pendientes revisados: {$checked}");

        return self::SUCCESS;
    }
}
