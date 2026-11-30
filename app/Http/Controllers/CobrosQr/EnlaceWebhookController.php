<?php

namespace App\Http\Controllers\CobrosQr;

use App\Http\Controllers\Controller;
use App\Models\CobrosQr\QrPayment;
use App\Models\CobrosQr\QrPaymentEvent;
use App\Services\CobrosQr\Enlace\EnlaceQrClient;
use App\Services\CobrosQr\QrPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Aviso de pago de Red Enlace: POST /webhooks/enlace
 *
 * Flujo pedido por ATC: generar QR → pago → esperar este aviso. Solo si el aviso no llega se
 * consulta verify (lo hace la conciliación cuando el QR vence).
 *
 * 1. Busca el pago por la referencia y valida el secreto del header (distinto por cada QR).
 * 2. Si el aviso es de pago exitoso, confirma: el importe y la moneda tienen que coincidir.
 * 3. Responde 200 (lo exige Enlace).
 * Cada aviso queda en qr_payment_events: lo que mandó Enlace y lo que le respondimos.
 */
class EnlaceWebhookController extends Controller
{
    public function __invoke(Request $request, QrPaymentService $service): JsonResponse
    {
        $started = hrtime(true);
        $payload = $request->json()->all();

        $payment = $service->findForWebhook($payload, $request->header(QrPaymentService::WEBHOOK_HEADER));

        if (! $payment) {
            // Aviso desconocido o con secreto inválido: se registra para auditoría y se rechaza.
            $body = ['received' => false];
            $this->record(null, 'webhook_rejected', $request, $payload, 401, $body, $started);

            return response()->json($body, 401);
        }

        $service->handleWebhook($payment, $payload);

        $body = ['received' => true];
        $this->record($payment, 'webhook', $request, $payload, 200, $body, $started);

        return response()->json($body);
    }

    private function record(?QrPayment $payment, string $type, Request $request, array $payload, int $status, array $body, int $started): void
    {
        $token = (string) $request->header(QrPaymentService::WEBHOOK_HEADER, '');

        QrPaymentEvent::create([
            'qr_payment_id' => $payment?->id,
            'type' => $type,
            'endpoint' => 'POST '.$request->path(),
            'http_status' => $status,
            'duration_ms' => (int) round((hrtime(true) - $started) / 1e6),
            'request' => [
                'method' => 'POST',
                'url' => $request->fullUrl(),
                'ip' => $request->ip(),
                'headers' => [
                    QrPaymentService::WEBHOOK_HEADER => $token === '' ? '(no vino)' : EnlaceQrClient::mask($token, 4),
                    'Content-Type' => $request->header('Content-Type'),
                    'User-Agent' => $request->userAgent(),
                ],
                'body' => $payload ?: $request->getContent(),
            ],
            'response' => ['status' => $status, 'body' => $body],
        ]);
    }
}
