<?php

namespace App\Services\CobrosQr;

use App\Enums\CobrosQr\QrPaymentStatus;
use App\Events\CobrosQr\QrPaymentPaid;
use App\Models\CobrosQr\QrPayment;
use App\Models\User;
use App\Services\CobrosQr\Enlace\EnlaceException;
use App\Services\CobrosQr\Enlace\EnlaceQrClient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lógica de cobros por QR. Todo cambio de estado de un QrPayment pasa por aquí.
 *
 * Regla de oro: un pago solo se marca "paid" después de CONSULTAR a Enlace (verify),
 * nunca solo por el aviso del webhook.
 */
class QrPaymentService
{
    // Header que Enlace nos devuelve en el webhook con el secreto de cada pago.
    // Nombre del header con el que ATC llama al callback. ATC solo acepta: x-api-key, api_key o basic.
    public const WEBHOOK_HEADER = 'x-api-key';

    public function __construct(private readonly EnlaceQrClient $enlace) {}

    /**
     * Crea el pago y pide el QR a Enlace.
     *
     * @param  int  $amount  en centavos
     *
     * @throws EnlaceException si Enlace no genera el QR (el pago queda "failed")
     */
    public function create(int $amount, string $description, ?Model $payable = null, ?User $user = null): QrPayment
    {
        $secret = Str::random(48);

        // Se guarda ANTES de llamar a Enlace: si Enlace falla queda el rastro.
        $payment = QrPayment::create([
            'amount' => $amount,
            'currency' => 'BOB',
            'description' => Str::limit($description, 120, ''),
            'status' => QrPaymentStatus::Pending,
            'payable_type' => $payable?->getMorphClass(),
            'payable_id' => $payable?->getKey(),
            'webhook_secret_hash' => hash('sha256', $secret),
            'created_by' => $user?->id,
        ]);

        $prefix = (string) config('services.enlace.reference_prefix');
        $payment->update(['origin_reference' => $prefix.$payment->id]);

        // REFERENCIA_YA_EXISTE: el sandbox es compartido y los números cortos (23, 24…) ya los usó otro.
        // Como en ese caso ATC no creó ningún QR, es seguro reintentar con una referencia más larga
        // (id + fecha/hora, solo dígitos). Cualquier otro error no se reintenta.
        $attempt = 0;

        while (true) {
            try {
                $data = $this->enlace->generate(
                    reference: $payment->origin_reference,
                    amount: $payment->amountDecimal(),
                    description: $payment->description,
                    webhookUrl: $this->webhookUrl(),
                    webhookHeader: self::WEBHOOK_HEADER,
                    webhookSecret: $secret,
                );

                $this->saveExchanges($payment);

                break;
            } catch (EnlaceException $e) {
                $logged = $this->saveExchanges($payment);

                if ($e->errorCode() === 'REFERENCIA_YA_EXISTE' && $attempt < 2) {
                    $attempt++;
                    $payment->log('reference_taken', ['reference' => $payment->origin_reference]);
                    $payment->update([
                        'origin_reference' => $prefix.$payment->id.now()->format('ymdHis').($attempt > 1 ? random_int(10, 99) : ''),
                    ]);

                    continue;
                }

                $payment->update(['status' => QrPaymentStatus::Failed]);

                if ($logged === 0) {
                    // Sin llamada registrada (p. ej. falta configurar): queda la nota del error.
                    $payment->log('error', ['action' => 'generate'] + $e->toArray());
                }

                throw $e;
            }
        }

        $payment->update([
            'enlace_reference' => (string) ($data['numeroReferencia'] ?? ''),
            'qr_image' => $data['qr'] ?? null,
            'expires_at' => $this->parseDate($data['fechaExpiracion'] ?? null)
                ?? now()->addSeconds((int) config('services.enlace.qr_validity')),
        ]);

        return $payment;
    }

    /**
     * Consulta el estado en Enlace (verify) y actualiza el pago. Solo es el plan B cuando el aviso
     * no llegó: lo usan la conciliación (QR ya vencido) y el botón manual del panel.
     */
    public function refresh(QrPayment $payment): QrPayment
    {
        if (! $payment->isPending() || blank($payment->enlace_reference)) {
            return $payment;
        }

        try {
            $data = $this->enlace->verify($payment->enlace_reference);
            $this->saveExchanges($payment);
        } catch (EnlaceException $e) {
            $payment->update(['last_checked_at' => now()]);

            if ($this->saveExchanges($payment) === 0) {
                $payment->log('error', ['action' => 'verify'] + $e->toArray());
            }

            return $payment;
        }

        $payment->update(['last_checked_at' => now()]);

        $status = QrPaymentStatus::fromEnlace($data['estado'] ?? null);

        return match ($status) {
            QrPaymentStatus::Paid => $this->confirm($payment, $data),
            QrPaymentStatus::Cancelled, QrPaymentStatus::Expired, QrPaymentStatus::Failed => $this->close($payment, $status),
            default => $this->expireIfOverdue($payment),
        };
    }

    /** Anula en Enlace un QR que sigue pendiente. */
    public function cancel(QrPayment $payment): QrPayment
    {
        if (! $payment->isPending()) {
            return $payment;
        }

        if (filled($payment->enlace_reference)) {
            try {
                $this->enlace->cancel($payment->enlace_reference);
                $this->saveExchanges($payment);
            } catch (EnlaceException $e) {
                if ($this->saveExchanges($payment) === 0) {
                    $payment->log('error', ['action' => 'cancel'] + $e->toArray());
                }

                // ESTADO_INVALIDO: ya no está pendiente en Enlace (quizá se pagó). Consultar.
                return $this->refresh($payment);
            }
        }

        return $this->close($payment, QrPaymentStatus::Cancelled);
    }

    /**
     * Webhook de Enlace: valida el secreto y devuelve el pago. NO lo marca pagado
     * (eso lo hace refresh() tras consultar a Enlace).
     */
    public function findForWebhook(array $payload, ?string $token): ?QrPayment
    {
        $reference = (string) ($payload['numeroReferencia'] ?? '');

        if ($reference === '' || blank($token)) {
            return null;
        }

        // La doc no deja claro cuál referencia viene en el aviso: se aceptan ambas.
        $payment = QrPayment::query()
            ->where('enlace_reference', $reference)
            ->orWhere('origin_reference', $reference)
            ->first();

        if (! $payment || ! hash_equals((string) $payment->webhook_secret_hash, hash('sha256', $token))) {
            return null;
        }

        return $payment;
    }

    /**
     * Marca pagado. Idempotente y con bloqueo: dos avisos simultáneos no duplican nada.
     */
    /**
     * Procesa el aviso (callback) de Enlace. Flujo pedido por ATC: el pago se confirma con el aviso,
     * sin llamar a verify. Se valida que la referencia y el importe coincidan (doc 4.2):
     * la referencia ya la validó findForWebhook junto con el secreto; el importe y la moneda, confirm().
     */
    public function handleWebhook(QrPayment $payment, array $payload): QrPayment
    {
        $code = strtoupper((string) ($payload['codigoRespuesta'] ?? ''));
        $estado = strtoupper((string) ($payload['estado'] ?? ''));

        if ($code === 'SUCCESS' || $estado === 'PAGADO') {
            return $this->confirm($payment, $payload);
        }

        $status = QrPaymentStatus::fromEnlace($estado ?: null);

        return in_array($status, [QrPaymentStatus::Cancelled, QrPaymentStatus::Expired, QrPaymentStatus::Failed], true)
            ? $this->close($payment, $status)
            : $payment;
    }

    private function confirm(QrPayment $payment, array $data): QrPayment
    {
        $confirmed = DB::transaction(function () use ($payment, $data) {
            /** @var QrPayment $locked */
            $locked = QrPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if (! $locked->isPending()) {
                return null; // ya procesado
            }

            $paidAmount = (int) round(((float) ($data['importe'] ?? $data['monto'] ?? 0)) * 100);
            $currency = strtoupper((string) ($data['moneda'] ?? ''));
            $matches = $paidAmount === $locked->amount && $currency === $locked->currency;

            $locked->update([
                'status' => $matches ? QrPaymentStatus::Paid : QrPaymentStatus::Review,
                'paid_at' => $this->parseDate($data['bancoOrigen']['fechaTransaccion'] ?? $data['fechaHoraTransaccion'] ?? null) ?? now(),
                'payer_name' => $data['clienteOrigen']['nombreCliente'] ?? null,
                'payer_bank' => $data['bancoOrigen']['nombreBanco'] ?? null,
                'ach_order' => $data['bancoOrigen']['numeroOrdenAch'] ?? null,
            ]);

            if (! $matches) {
                $locked->log('error', [
                    'action' => 'confirm',
                    'message' => 'El monto o la moneda pagados no coinciden.',
                    'expected' => [$locked->amount, $locked->currency],
                    'received' => [$paidAmount, $currency],
                ]);
            }

            return $matches ? $locked : null;
        });

        if ($confirmed) {
            QrPaymentPaid::dispatch($confirmed);
        }

        return $payment->refresh();
    }

    private function close(QrPayment $payment, QrPaymentStatus $status): QrPayment
    {
        QrPayment::query()
            ->whereKey($payment->id)
            ->where('status', QrPaymentStatus::Pending)
            ->update(['status' => $status]);

        return $payment->refresh();
    }

    private function expireIfOverdue(QrPayment $payment): QrPayment
    {
        // Margen de 2 minutos por si el pago entró justo al vencer.
        if ($payment->expires_at && $payment->expires_at->addMinutes(2)->isPast()) {
            return $this->close($payment, QrPaymentStatus::Expired);
        }

        return $payment;
    }

    /** Guarda en qr_payment_events cada llamada hecha a Enlace (lo enviado y lo recibido). */
    private function saveExchanges(QrPayment $payment): int
    {
        $exchanges = $this->enlace->pullExchanges();

        foreach ($exchanges as $exchange) {
            $payment->logExchange($exchange);
        }

        return count($exchanges);
    }

    /** URL que se manda a Enlace para avisar el pago: ENLACE_WEBHOOK_URL o APP_URL/webhooks/enlace. */
    public function webhookUrl(): string
    {
        $configured = rtrim((string) config('services.enlace.webhook_url'), '/');

        if ($configured === '') {
            return route('webhooks.enlace');
        }

        // Si en ENLACE_WEBHOOK_URL pusieron solo el dominio (ej. el del túnel), se agrega la ruta del webhook.
        $path = (string) parse_url($configured, PHP_URL_PATH);

        return $path === '' ? $configured.'/'.ltrim(route('webhooks.enlace', absolute: false), '/') : $configured;
    }

    /** ATC solo puede llamar a una URL https pública (no localhost, 127.0.0.1, .test…). */
    public function webhookIsPublic(): bool
    {
        $url = $this->webhookUrl();
        $host = (string) parse_url($url, PHP_URL_HOST);

        return str_starts_with($url, 'https://')
            && ! in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            && ! str_ends_with($host, '.localhost')
            && ! str_ends_with($host, '.test')
            && ! str_ends_with($host, '.local');
    }

    private function parseDate(?string $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value, config('services.enlace.timezone'))->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}
