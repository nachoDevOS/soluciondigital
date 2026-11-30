<?php

namespace App\Http\Controllers\CobrosQr;

use App\Http\Controllers\Controller;
use App\Models\CobrosQr\QrPayment;
use App\Models\CobrosQr\QrPaymentEvent;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Registro de llamadas: cada pedido a Red Enlace y cada aviso del webhook,
 * con lo que se envió y lo que se respondió. GET /admin/cobros-qr/registro
 * Filtros: ?pago={uuid}  ?errores=1
 */
class QrPaymentLogController extends Controller
{
    private const TYPE_LABELS = [
        'token' => 'Token (login)',
        'generate' => 'Generar QR',
        'verify' => 'Verificar estado',
        'cancel' => 'Anular QR',
        'webhook' => 'Aviso de pago',
        'webhook_rejected' => 'Aviso rechazado',
        'reference_taken' => 'Referencia usada',
        'error' => 'Error',
    ];

    public function __invoke(Request $request): Response
    {
        $payment = $request->filled('pago')
            ? QrPayment::query()->where('uuid', $request->string('pago'))->first()
            : null;

        $errorsOnly = $request->boolean('errores');

        $events = QrPaymentEvent::query()
            ->with(['user:id,name', 'payment:id,uuid,origin_reference,enlace_reference,amount'])
            ->when($payment, fn ($q) => $q->where('qr_payment_id', $payment->id))
            ->when($errorsOnly, fn ($q) => $q->where(fn ($q) => $q
                ->where('http_status', '>=', 400)
                ->orWhereIn('type', ['error', 'webhook_rejected'])
                ->orWhere(fn ($q) => $q->whereNotNull('request')->whereNull('http_status'))))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (QrPaymentEvent $e) => $this->present($e));

        return Inertia::render('admin/cobros-qr/Registro', [
            'events' => $events,
            'filters' => [
                'payment' => $payment ? [
                    'uuid' => $payment->uuid,
                    'origin_reference' => $payment->origin_reference,
                    'enlace_reference' => $payment->enlace_reference,
                ] : null,
                'errors_only' => $errorsOnly,
            ],
        ]);
    }

    private function present(QrPaymentEvent $e): array
    {
        $incoming = str_starts_with($e->type, 'webhook');
        $isCall = $e->request !== null;
        $status = $e->http_status;

        return [
            'id' => $e->id,
            'created_at' => $e->created_at?->toIso8601String(),
            'type' => $e->type,
            'type_label' => self::TYPE_LABELS[$e->type] ?? $e->type,
            // Entrante = Red Enlace nos llamó (webhook). Saliente = nosotros llamamos a Red Enlace.
            'direction' => $incoming ? 'in' : ($isCall ? 'out' : 'note'),
            'method' => $e->endpoint ? strtok($e->endpoint, ' ') : null,
            'path' => $e->endpoint ? substr($e->endpoint, strpos($e->endpoint, ' ') + 1) : null,
            'url' => $e->request['url'] ?? null,
            'http_status' => $status,
            'result' => match (true) {
                ! $isCall => $e->type === 'error' ? 'error' : 'note',
                $status === null => 'error',            // sin conexión
                $status >= 200 && $status < 300 => 'ok',
                default => 'error',
            },
            'duration_ms' => $e->duration_ms,
            // Sin usuario: el webhook lo manda Red Enlace; una llamada sin usuario la hizo la conciliación.
            'who' => $e->user?->name ?? match (true) {
                $incoming => 'Red Enlace',
                $isCall => 'Sistema (conciliación)',
                default => '—',
            },
            'payment' => $e->payment ? [
                'uuid' => $e->payment->uuid,
                'origin_reference' => $e->payment->origin_reference,
                'enlace_reference' => $e->payment->enlace_reference,
            ] : null,
            'request_headers' => $e->request['headers'] ?? null,
            'request_body' => $e->request['body'] ?? null,
            'response_body' => $e->response['body'] ?? null,
            'payload' => $e->payload,
        ];
    }
}
