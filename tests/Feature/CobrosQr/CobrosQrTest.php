<?php

use App\Enums\CobrosQr\QrPaymentStatus;
use App\Events\CobrosQr\QrPaymentPaid;
use App\Models\CobrosQr\QrPayment;
use App\Models\CobrosQr\QrPaymentEvent;
use App\Models\User;
use App\Services\CobrosQr\Enlace\EnlaceException;
use App\Services\CobrosQr\QrPaymentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

// ─── Helpers ──────────────────────────────────────────────

function enlaceGenerateResponse(string $reference = '153980'): array
{
    return [
        'success' => true,
        'message' => 'QR generado exitosamente',
        'data' => [
            'numeroReferencia' => $reference,
            'estado' => 'PENDIENTE',
            'fechaExpiracion' => now('America/La_Paz')->addMinutes(15)->format('Y-m-d\TH:i:s.u'),
            'moneda' => 'BOB',
            'monto' => 10.5,
            'numeroReferenciaOriginante' => '1',
            'qr' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
        ],
    ];
}

function enlaceVerifyResponse(string $estado, float $importe = 10.5, string $reference = '153980'): array
{
    $paid = $estado === 'PAGADO';

    return [
        'success' => true,
        'message' => 'Estado de QR consultado exitosamente',
        'data' => [
            'estado' => $estado,
            'mensaje' => $paid ? 'Pago exitoso' : 'QR generado, esperando pago',
            'importe' => $importe,
            'moneda' => 'BOB',
            'numeroReferenciaOriginante' => '1',
            'numeroReferencia' => $reference,
            'clienteOrigen' => ['nombreCliente' => $paid ? 'Juan Perez' : '', 'numeroCuenta' => '', 'ciNitCliente' => ''],
            'bancoOrigen' => ['numeroOrdenAch' => $paid ? '987654321' : '', 'codigoBanco' => '', 'nombreBanco' => $paid ? 'Banco Unión' : '', 'fechaTransaccion' => $paid ? '2026-12-02T15:12:44' : ''],
        ],
    ];
}

function fakeEnlace(array $verify = []): void
{
    Http::fake([
        '*/oauth-client-credentials/*' => Http::response(['access_token' => 'tok-123', 'token_type' => 'Bearer', 'expires_in' => 3600, 'scope' => 'api.qr']),
        '*/qr/simple/v2/generate' => Http::response(enlaceGenerateResponse()),
        '*/qr/simple/v2/verify/*' => Http::response($verify ?: enlaceVerifyResponse('PENDIENTE')),
        '*/qr/simple/v2/cancel/*' => Http::response(['success' => true, 'message' => 'Transacción cancelada', 'data' => ['estado' => 'CANCELADO']]),
    ]);
}

function superAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole('super-admin');

    return $user;
}

/** El secreto del webhook viaja solo en el pedido a Enlace: lo sacamos de ahí. */
function webhookSecretSentToEnlace(): string
{
    $request = collect(Http::recorded())
        ->map(fn ($pair) => $pair[0])
        ->first(fn (Request $r) => str_contains($r->url(), 'generate'));

    return $request['webhook']['value'];
}

beforeEach(function () {
    config([
        'services.enlace.base_url' => 'https://enlace.test/sandbox',
        'services.enlace.client_id' => 'client-abc',
        'services.enlace.basic_token' => 'basic-xyz',
        'services.enlace.establishment_id' => '123',
        'services.enlace.webhook_url' => null,
    ]);

    $this->seed(RolesAndPermissionsSeeder::class);
});

// ─── Acceso ───────────────────────────────────────────────

test('users without payments permission cannot open cobros qr', function () {
    $editor = User::factory()->create();
    $editor->assignRole('editor');

    $this->actingAs($editor)->get('/admin/cobros-qr')->assertForbidden();
});

test('admin can view but not generate', function () {
    fakeEnlace();
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get('/admin/cobros-qr')->assertOk();
    $this->actingAs($admin)->post('/admin/cobros-qr', ['amount' => 10, 'description' => 'x'])->assertForbidden();
});

// ─── Generar ──────────────────────────────────────────────

test('generating a qr calls enlace with the right headers and body', function () {
    fakeEnlace();

    $this->actingAs(superAdmin())
        ->post('/admin/cobros-qr', ['amount' => '10.50', 'description' => 'Mensualidad diciembre'])
        ->assertRedirect('/admin/cobros-qr');

    $payment = QrPayment::sole();
    expect($payment->status)->toBe(QrPaymentStatus::Pending)
        ->and($payment->amount)->toBe(1050)
        ->and($payment->enlace_reference)->toBe('153980')
        ->and($payment->origin_reference)->toBe((string) $payment->id)
        ->and($payment->qr_image)->not->toBeNull()
        ->and($payment->expires_at)->not->toBeNull();

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth-client-credentials/access-token')
        && $r->hasHeader('Authorization', 'Basic basic-xyz'));

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'qr/simple/v2/generate')
        && $r->hasHeader('access_token', 'tok-123')
        && $r->hasHeader('client_id', 'client-abc')
        && $r['monto'] == 10.5
        && $r['moneda'] === 'BOB'
        && $r['glosa'] === 'Mensualidad diciembre'
        && $r['numeroReferencia'] === (string) $payment->id
        && $r['idEstablecimiento'] === 123
        && $r['webhook']['url'] === route('webhooks.enlace')
        && $r['webhook']['key'] === QrPaymentService::WEBHOOK_HEADER
        && strlen($r['webhook']['value']) === 48);

    // El secreto se guarda solo como hash.
    expect($payment->webhook_secret_hash)->toBe(hash('sha256', webhookSecretSentToEnlace()));
});

test('the access token is reused between calls', function () {
    fakeEnlace();
    $user = superAdmin();

    $this->actingAs($user)->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'uno']);
    $this->actingAs($user)->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'dos']);

    Http::assertSentCount(3); // 1 token + 2 generate
});

test('an enlace error marks the payment as failed and shows a toast', function () {
    Http::fake([
        '*/oauth-client-credentials/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
        '*/qr/simple/v2/generate' => Http::response(['success' => false, 'message' => 'Error al generar QR', 'errors' => []], 400),
    ]);

    $this->actingAs(superAdmin())
        ->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'x'])
        ->assertSessionHas('toast', fn ($t) => $t['type'] === 'error');

    expect(QrPayment::sole()->status)->toBe(QrPaymentStatus::Failed);
});

test('a taken reference is retried with a longer one', function () {
    $taken = ['success' => false, 'message' => 'La referencia ya existe', 'errors' => [['field' => 'numeroReferencia', 'message' => 'ya existe', 'code' => 'REFERENCIA_YA_EXISTE']]];

    Http::fake([
        '*/oauth-client-credentials/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
        '*/qr/simple/v2/generate' => Http::sequence()->push($taken, 409)->push(enlaceGenerateResponse('777')),
    ]);

    $payment = app(QrPaymentService::class)->create(1050, 'x');

    expect($payment->status)->toBe(QrPaymentStatus::Pending)
        ->and($payment->enlace_reference)->toBe('777')
        ->and($payment->origin_reference)->toStartWith((string) $payment->id)
        ->and(strlen($payment->origin_reference))->toBeGreaterThan(10)
        ->and($payment->events()->where('type', 'reference_taken')->count())->toBe(1);

    $sent = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/generate'))->map(fn ($p) => $p[0]['numeroReferencia']);
    expect($sent->values()->all())->toBe([(string) $payment->id, $payment->origin_reference]);
});

// ─── Confirmar (webhook = flujo principal) ────────────────

/** Aviso tal como lo documenta ATC (doc 4.2). */
function enlaceWebhookPayload(float $monto = 10.5, string $codigo = 'SUCCESS', string $reference = '153980'): array
{
    return [
        'detalleRespuesta' => 'Transacción procesada correctamente',
        'codigoRespuesta' => $codigo,
        'numeroReferencia' => $reference,
        'monto' => $monto,
        'fechaHoraTransaccion' => '2026-05-26T14:35:20',
        'moneda' => 'BOB',
        'clienteOrigen' => ['ciCliente' => '12345678', 'nombreCliente' => 'Juan Perez', 'numeroCuenta' => '1234567890'],
        'bancoOrigen' => ['codigoBanco' => '101', 'nombreBanco' => 'Banco Unión', 'numeroOrdenAch' => '987654321'],
    ];
}

test('a valid webhook confirms the payment without calling verify', function () {
    Event::fake([QrPaymentPaid::class]);
    fakeEnlace();

    $this->actingAs(superAdmin())->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'x']);
    $secret = webhookSecretSentToEnlace();

    $this->postJson('/webhooks/enlace', enlaceWebhookPayload(), [QrPaymentService::WEBHOOK_HEADER => $secret])
        ->assertOk();

    $payment = QrPayment::sole();
    expect($payment->status)->toBe(QrPaymentStatus::Paid)
        ->and($payment->payer_name)->toBe('Juan Perez')
        ->and($payment->payer_bank)->toBe('Banco Unión')
        ->and($payment->ach_order)->toBe('987654321')
        ->and($payment->paid_at->copy()->setTimezone('America/La_Paz')->format('Y-m-d H:i'))->toBe('2026-05-26 14:35');

    // ATC pide no verificar si el aviso llegó.
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/verify/'));
    Event::assertDispatchedTimes(QrPaymentPaid::class, 1);
});

test('a webhook with a wrong secret is rejected and changes nothing', function () {
    fakeEnlace();
    $this->actingAs(superAdmin())->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'x']);

    $this->postJson('/webhooks/enlace', enlaceWebhookPayload(), [QrPaymentService::WEBHOOK_HEADER => 'otro'])
        ->assertUnauthorized();

    $this->postJson('/webhooks/enlace', enlaceWebhookPayload())->assertUnauthorized();

    expect(QrPayment::sole()->status)->toBe(QrPaymentStatus::Pending);
});

test('a webhook with an amount that does not match goes to review', function () {
    Event::fake([QrPaymentPaid::class]);
    fakeEnlace();
    $this->actingAs(superAdmin())->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'x']);

    $this->postJson('/webhooks/enlace', enlaceWebhookPayload(monto: 1.0), [QrPaymentService::WEBHOOK_HEADER => webhookSecretSentToEnlace()])
        ->assertOk();

    expect(QrPayment::sole()->status)->toBe(QrPaymentStatus::Review);
    Event::assertNotDispatched(QrPaymentPaid::class);
});

test('a webhook that is not a success does not mark the payment as paid', function () {
    fakeEnlace();
    $this->actingAs(superAdmin())->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'x']);

    $this->postJson('/webhooks/enlace', enlaceWebhookPayload(codigo: 'ERROR'), [QrPaymentService::WEBHOOK_HEADER => webhookSecretSentToEnlace()])
        ->assertOk();

    expect(QrPayment::sole()->status)->toBe(QrPaymentStatus::Pending);
});

test('the same webhook twice only dispatches the paid event once', function () {
    Event::fake([QrPaymentPaid::class]);
    fakeEnlace();
    $this->actingAs(superAdmin())->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'x']);
    $headers = [QrPaymentService::WEBHOOK_HEADER => webhookSecretSentToEnlace()];

    $this->postJson('/webhooks/enlace', enlaceWebhookPayload(), $headers)->assertOk();
    $this->postJson('/webhooks/enlace', enlaceWebhookPayload(), $headers)->assertOk();

    expect(QrPayment::sole()->status)->toBe(QrPaymentStatus::Paid);
    Event::assertDispatchedTimes(QrPaymentPaid::class, 1);
});

test('a paid amount that does not match in verify goes to review', function () {
    Event::fake([QrPaymentPaid::class]);
    fakeEnlace(enlaceVerifyResponse('PAGADO', importe: 1.0));
    $service = app(QrPaymentService::class);

    $payment = $service->refresh($service->create(1050, 'x'));

    expect($payment->status)->toBe(QrPaymentStatus::Review);
    Event::assertNotDispatched(QrPaymentPaid::class);
});

// ─── Anular y conciliar (verify = plan B) ─────────────────

test('a pending qr can be cancelled', function () {
    fakeEnlace();
    $user = superAdmin();
    $this->actingAs($user)->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'x']);
    $payment = QrPayment::sole();

    $this->actingAs($user)->post("/admin/cobros-qr/{$payment->uuid}/cancel")->assertRedirect();

    expect($payment->fresh()->status)->toBe(QrPaymentStatus::Cancelled);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'qr/simple/v2/cancel/153980'));
});

test('reconcile does not verify qrs that are still valid', function () {
    fakeEnlace(enlaceVerifyResponse('PAGADO'));
    $payment = app(QrPaymentService::class)->create(1050, 'x');

    $this->artisan('qr-payments:reconcile')->assertSuccessful();

    expect($payment->fresh()->status)->toBe(QrPaymentStatus::Pending);
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/verify/'));
});

test('reconcile expires overdue qrs that enlace still reports as pending', function () {
    fakeEnlace(enlaceVerifyResponse('PENDIENTE'));
    $payment = app(QrPaymentService::class)->create(1050, 'x');
    $payment->update(['expires_at' => now()->subMinutes(10)]);

    $this->artisan('qr-payments:reconcile')->assertSuccessful();

    expect($payment->fresh()->status)->toBe(QrPaymentStatus::Expired);
});

test('reconcile confirms overdue payments whose webhook never arrived', function () {
    fakeEnlace(enlaceVerifyResponse('PAGADO'));
    $payment = app(QrPaymentService::class)->create(1050, 'x');
    $payment->update(['expires_at' => now()->subMinutes(10)]);

    $this->artisan('qr-payments:reconcile')->assertSuccessful();

    expect($payment->fresh()->status)->toBe(QrPaymentStatus::Paid);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'qr/simple/v2/verify/153980'));
});

test('status endpoint reads the database without calling enlace', function () {
    fakeEnlace();
    $user = superAdmin();
    $this->actingAs($user)->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'x']);
    $payment = QrPayment::sole();

    $this->actingAs($user)->getJson("/admin/cobros-qr/{$payment->uuid}/status")
        ->assertOk()
        ->assertJsonPath('status', 'pending')
        ->assertJsonPath('amount', '10.50')
        ->assertJsonMissingPath('webhook_secret_hash')
        ->assertJson(fn ($json) => $json->whereType('qr_image', 'string')->etc());

    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/verify/'));
});

// ─── Registro de llamadas ─────────────────────────────────

test('each call to enlace is logged with what was sent and received, without secrets', function () {
    fakeEnlace();
    $user = superAdmin();
    $this->actingAs($user)->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'Mensualidad']);
    $payment = QrPayment::sole();
    $secret = webhookSecretSentToEnlace();

    $token = $payment->events()->where('type', 'token')->sole();
    expect($token->endpoint)->toBe('POST oauth-client-credentials/access-token')
        ->and($token->http_status)->toBe(200)
        ->and($token->request['headers']['Authorization'])->toBe('Basic ***')
        ->and($token->response['body']['access_token'])->not->toBe('tok-123');

    $generate = $payment->events()->where('type', 'generate')->sole();
    expect($generate->endpoint)->toBe('POST qr/simple/v2/generate')
        ->and($generate->http_status)->toBe(200)
        ->and($generate->user_id)->toBe($user->id)
        ->and($generate->request['body']['glosa'])->toBe('Mensualidad')
        ->and($generate->request['body']['numeroReferencia'])->toBe((string) $payment->id)
        ->and($generate->response['body']['data']['numeroReferencia'])->toBe('153980')
        ->and($generate->response['body']['data']['qr'])->toStartWith('(imagen PNG base64');

    // Ni el secreto del webhook ni el token quedan guardados completos.
    $stored = json_encode($payment->events()->get()->map->only(['request', 'response']));
    expect($stored)->not->toContain($secret)
        ->and($stored)->not->toContain('tok-123')
        ->and($stored)->not->toContain('basic-xyz');
});

test('a failed call is logged with the error response', function () {
    Http::fake([
        '*/oauth-client-credentials/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
        '*/qr/simple/v2/generate' => Http::response('Current billing (101.0) exceeds the maximum quota (100.0) for this API', 429),
    ]);

    expect(fn () => app(QrPaymentService::class)->create(1050, 'x'))->toThrow(EnlaceException::class);

    $generate = QrPayment::sole()->events()->where('type', 'generate')->sole();
    expect($generate->http_status)->toBe(429)
        ->and($generate->response['body'])->toContain('exceeds the maximum quota');
});

test('the webhook is logged with what enlace sent and what we answered', function () {
    fakeEnlace();
    $this->actingAs(superAdmin())->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'x']);
    $secret = webhookSecretSentToEnlace();

    $this->postJson('/webhooks/enlace', enlaceWebhookPayload(), [QrPaymentService::WEBHOOK_HEADER => $secret])->assertOk();
    $this->postJson('/webhooks/enlace', enlaceWebhookPayload(), [QrPaymentService::WEBHOOK_HEADER => 'otro'])->assertUnauthorized();

    $webhook = QrPayment::sole()->events()->where('type', 'webhook')->sole();
    expect($webhook->http_status)->toBe(200)
        ->and($webhook->user_id)->toBeNull()
        ->and($webhook->request['body']['codigoRespuesta'])->toBe('SUCCESS')
        ->and($webhook->request['headers'][QrPaymentService::WEBHOOK_HEADER])->not->toBe($secret)
        ->and($webhook->response['body'])->toBe(['received' => true]);

    expect(QrPaymentEvent::where('type', 'webhook_rejected')->sole()->http_status)->toBe(401);
});

test('only users with payments.logs can open the log page', function () {
    fakeEnlace();
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $super = superAdmin();
    $this->actingAs($super)->post('/admin/cobros-qr', ['amount' => 10.5, 'description' => 'x']);
    $payment = QrPayment::sole();

    $this->actingAs($admin)->get('/admin/cobros-qr/registro')->assertForbidden();

    $this->actingAs($super)->get("/admin/cobros-qr/registro?pago={$payment->uuid}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/cobros-qr/Registro')
            ->where('filters.payment.uuid', $payment->uuid)
            ->has('events.data', 2)
            ->where('events.data.0.type', 'generate')
            ->where('events.data.0.result', 'ok')
            ->where('events.data.0.method', 'POST')
            ->where('events.data.0.path', 'qr/simple/v2/generate')
            ->where('events.data.0.who', $super->name)
            ->where('events.data.1.type', 'token'));
});

test('a webhook url without path gets the webhook route appended', function () {
    $service = app(QrPaymentService::class);

    config(['services.enlace.webhook_url' => 'https://abc.trycloudflare.com']);
    expect($service->webhookUrl())->toBe('https://abc.trycloudflare.com/webhooks/enlace');

    config(['services.enlace.webhook_url' => 'https://abc.trycloudflare.com/']);
    expect($service->webhookUrl())->toBe('https://abc.trycloudflare.com/webhooks/enlace');

    config(['services.enlace.webhook_url' => 'https://abc.trycloudflare.com/webhooks/enlace']);
    expect($service->webhookUrl())->toBe('https://abc.trycloudflare.com/webhooks/enlace');
});
