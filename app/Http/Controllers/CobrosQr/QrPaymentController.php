<?php

namespace App\Http\Controllers\CobrosQr;

use App\Http\Controllers\Controller;
use App\Models\CobrosQr\QrPayment;
use App\Services\CobrosQr\Enlace\EnlaceException;
use App\Services\CobrosQr\Enlace\EnlaceQrClient;
use App\Services\CobrosQr\QrPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel de pagos QR: listado, QR de prueba, consulta y anulación.
 * Sirve para validar la integración con Red Enlace en sandbox antes de pedir producción.
 */
class QrPaymentController extends Controller
{
    public function index(EnlaceQrClient $enlace, QrPaymentService $service): Response
    {
        $payments = QrPayment::query()
            ->with('creator:id,name')
            ->latest('id')
            ->paginate(15)
            ->through(fn (QrPayment $p) => $this->present($p));

        return Inertia::render('admin/cobros-qr/Index', [
            'payments' => $payments,
            'enlace' => [
                'configured' => $enlace->isConfigured(),
                'environment' => str_contains((string) config('services.enlace.base_url'), 'sandbox') ? 'sandbox' : 'producción',
                'validity' => (int) config('services.enlace.qr_validity'),
                'webhook_url' => $service->webhookUrl(),
                'webhook_public' => $service->webhookIsPublic(),
            ],
        ]);
    }

    public function store(Request $request, QrPaymentService $service): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.1', 'max:100000', 'decimal:0,2'],
            'description' => ['required', 'string', 'max:120'],
        ]);

        try {
            $payment = $service->create(
                amount: (int) round($validated['amount'] * 100),
                description: $validated['description'],
                user: $request->user(),
            );
        } catch (EnlaceException $e) {
            return back()->with('toast', ['type' => 'error', 'message' => 'Red Enlace: '.$e->getMessage()]);
        }

        return redirect()->route('admin.cobros-qr.index')
            ->with('toast', ['type' => 'success', 'message' => "QR generado: Bs {$payment->amountDecimal()}."]);
    }

    /** JSON para la consulta periódica del modal. Consulta a Enlace como máximo cada 5 s. */
    /**
     * Lo consulta el navegador cada 4 s con el QR abierto. Solo lee la base: no llama a Enlace
     * (ATC pide no verificar mientras se espera el aviso). El estado cambia cuando llega el webhook.
     */
    public function status(QrPayment $payment): JsonResponse
    {
        return response()->json($this->present($payment, withQr: true));
    }

    public function refresh(QrPayment $payment, QrPaymentService $service): RedirectResponse
    {
        $payment = $service->refresh($payment);

        return back()->with('toast', ['type' => 'info', 'message' => 'Estado: '.$payment->status->label()]);
    }

    public function cancel(QrPayment $payment, QrPaymentService $service): RedirectResponse
    {
        $payment = $service->cancel($payment);

        return back()->with('toast', [
            'type' => $payment->status->value === 'cancelled' ? 'success' : 'warning',
            'message' => 'Estado: '.$payment->status->label(),
        ]);
    }

    private function present(QrPayment $p, bool $withQr = false): array
    {
        return [
            'uuid' => $p->uuid,
            'amount' => $p->amountDecimal(),
            'currency' => $p->currency,
            'description' => $p->description,
            'status' => $p->status->value,
            'status_label' => $p->status->label(),
            'origin_reference' => $p->origin_reference,
            'enlace_reference' => $p->enlace_reference,
            'expires_at' => $p->expires_at?->toIso8601String(),
            'paid_at' => $p->paid_at?->toIso8601String(),
            'payer_name' => $p->payer_name,
            'payer_bank' => $p->payer_bank,
            'created_at' => $p->created_at?->toIso8601String(),
            'created_by' => $p->creator?->name,
            'qr_image' => $withQr && $p->isPending() ? $p->qr_image : null,
        ];
    }
}
