<?php

namespace App\Services\CobrosQr\Enlace;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Cliente HTTP de la API "Cobro por QR simple" de Red Enlace (ATC).
 *
 * Flujo: token OAuth2 (client credentials) -> generate / verify / cancel.
 * Las credenciales salen de config('services.enlace') (.env). Nunca se guardan completas:
 * cada llamada queda registrada (pullExchanges) con tokens y secretos enmascarados.
 */
class EnlaceQrClient
{
    private const TOKEN_CACHE_KEY = 'enlace.access_token';

    /** Intercambios (lo enviado y lo recibido) desde el último pullExchanges(). */
    private array $exchanges = [];

    public function __construct(private readonly array $config) {}

    public static function fromConfig(): self
    {
        return new self(config('services.enlace'));
    }

    public function isConfigured(): bool
    {
        return filled($this->config['client_id'] ?? null)
            && (filled($this->config['basic_token'] ?? null) || filled($this->config['client_secret'] ?? null))
            && filled($this->config['establishment_id'] ?? null);
    }

    /**
     * Genera un QR. Devuelve "data" de Enlace:
     * numeroReferencia (de ATC), estado, fechaExpiracion, moneda, monto, numeroReferenciaOriginante, qr (PNG base64).
     */
    public function generate(
        string $reference,
        string $amount,
        string $description,
        string $webhookUrl,
        string $webhookHeader,
        string $webhookSecret,
    ): array {
        $body = [
            'glosa' => $description,
            'moneda' => 'BOB',
            'monto' => (float) $amount,
            'numeroReferencia' => $reference,
            'vigencia' => (int) $this->config['qr_validity'],
            'idEstablecimiento' => (int) $this->config['establishment_id'],
            'nombreEstablecimiento' => (string) $this->config['establishment_name'],
            'webhook' => [
                'url' => $webhookUrl,
                'key' => $webhookHeader,
                'value' => $webhookSecret,
            ],
        ];

        // Sin reintento automático: un reintento podría crear dos QR.
        return $this->send('generate', 'POST', 'qr/simple/v2/generate', $body);
    }

    /** Consulta el estado de un QR por la referencia de ATC. */
    public function verify(string $enlaceReference): array
    {
        return $this->send('verify', 'GET', 'qr/simple/v2/verify/'.rawurlencode($enlaceReference), retryNetwork: true);
    }

    /** Anula un QR que sigue PENDIENTE. */
    public function cancel(string $enlaceReference): array
    {
        return $this->send('cancel', 'POST', 'qr/simple/v2/cancel/'.rawurlencode($enlaceReference));
    }

    /**
     * Devuelve los intercambios registrados y vacía la lista. Cada uno:
     * type, endpoint, http_status, duration_ms, request{method,url,headers,body}, response{status,body}.
     */
    public function pullExchanges(): array
    {
        [$exchanges, $this->exchanges] = [$this->exchanges, []];

        return $exchanges;
    }

    /**
     * Ejecuta una llamada autenticada y la registra. Si Enlace responde 401, renueva el token una vez.
     */
    private function send(string $type, string $method, string $path, ?array $body = null, bool $retryNetwork = false): array
    {
        $response = $this->attempt($type, $method, $path, $body, $retryNetwork);

        if ($response->status() === 401) {
            Cache::forget(self::TOKEN_CACHE_KEY);
            $response = $this->attempt($type, $method, $path, $body, $retryNetwork);
        }

        return $this->unwrap($response);
    }

    private function attempt(string $type, string $method, string $path, ?array $body, bool $retryNetwork): Response
    {
        $token = $this->accessToken();
        $http = $this->http($token);

        if ($retryNetwork) {
            $http = $http->retry(2, 500, fn ($e) => $e instanceof ConnectionException, throw: false);
        }

        $request = [
            'method' => $method,
            'url' => $this->baseUrl().$path,
            'headers' => $this->maskHeaders($this->authHeaders($token) + [
                'client_id' => (string) $this->config['client_id'],
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ]),
            'body' => $body === null ? null : $this->maskBody($body),
        ];

        $started = hrtime(true);

        try {
            $response = $method === 'GET' ? $http->get($path) : $http->post($path, $body ?? []);
        } catch (ConnectionException $e) {
            $this->record($type, $method, $path, $request, null, ['error' => 'Sin conexión: '.$e->getMessage()], $started);

            throw new EnlaceException('No se pudo conectar con Red Enlace (timeout o red).');
        }

        $this->record($type, $method, $path, $request, $response->status(), $this->responseBody($response), $started);

        return $response;
    }

    private function http(string $token): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())
            ->timeout((int) ($this->config['timeout'] ?? 15))
            ->acceptJson()
            ->asJson()
            ->withHeaders($this->authHeaders($token) + ['client_id' => (string) $this->config['client_id']]);
    }

    private function authHeaders(string $token): array
    {
        return ($this->config['token_header'] ?? 'access_token') === 'bearer'
            ? ['Authorization' => 'Bearer '.$token]
            : ['access_token' => $token];
    }

    /** Token OAuth2 en caché hasta un minuto antes de vencer (dura 3600 s). */
    public function accessToken(): string
    {
        if ($token = Cache::get(self::TOKEN_CACHE_KEY)) {
            return $token;
        }

        if (! $this->isConfigured()) {
            throw new EnlaceException('Red Enlace no está configurado: faltan variables ENLACE_* en el .env.');
        }

        $path = 'oauth-client-credentials/access-token?grant_type=client_credentials';
        $request = [
            'method' => 'POST',
            'url' => $this->baseUrl().$path,
            'headers' => [
                'Authorization' => 'Basic ***',
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Accept' => 'application/json',
            ],
            'body' => '',
        ];
        $started = hrtime(true);

        try {
            $response = Http::baseUrl($this->baseUrl())
                ->timeout((int) ($this->config['timeout'] ?? 15))
                ->acceptJson()
                ->withHeaders(['Authorization' => 'Basic '.$this->basicToken()])
                // grant_type solo en la URL (doc 3.1). Si también va en el body, ATC responde 400 "Invalid grant_type format".
                ->withBody('', 'application/x-www-form-urlencoded')
                ->post($path);
        } catch (ConnectionException $e) {
            $this->record('token', 'POST', $path, $request, null, ['error' => 'Sin conexión: '.$e->getMessage()], $started);

            throw new EnlaceException('No se pudo conectar con Red Enlace (timeout o red).');
        }

        $this->record('token', 'POST', $path, $request, $response->status(), $this->responseBody($response), $started);

        $token = $response->json('access_token');

        if ($response->failed() || blank($token)) {
            throw new EnlaceException('No se pudo obtener el token de Red Enlace.', [], $response->status());
        }

        $ttl = max(60, (int) $response->json('expires_in', 3600) - 60);
        Cache::put(self::TOKEN_CACHE_KEY, $token, $ttl);

        return $token;
    }

    private function basicToken(): string
    {
        return filled($this->config['basic_token'] ?? null)
            ? (string) $this->config['basic_token']
            : base64_encode($this->config['client_id'].':'.$this->config['client_secret']);
    }

    private function baseUrl(): string
    {
        return rtrim((string) $this->config['base_url'], '/').'/';
    }

    private function unwrap(Response $response): array
    {
        $json = $response->json() ?? [];

        if ($response->failed() || ($json['success'] ?? false) !== true) {
            throw new EnlaceException(
                $json['message'] ?? 'Red Enlace respondió con error HTTP '.$response->status().'.',
                is_array($json['errors'] ?? null) ? $json['errors'] : [],
                $response->status(),
            );
        }

        return $json['data'] ?? [];
    }

    // ─── Registro ────────────────────────────────────────────

    private function record(string $type, string $method, string $path, array $request, ?int $status, mixed $body, int $started): void
    {
        $this->exchanges[] = [
            'type' => $type,
            'endpoint' => $method.' '.Str::before($path, '?'),
            'http_status' => $status,
            'duration_ms' => (int) round((hrtime(true) - $started) / 1e6),
            'request' => $request,
            'response' => ['status' => $status, 'body' => $body],
        ];
    }

    /** Cuerpo de la respuesta: JSON si se puede (sin la imagen del QR ni el token), si no el texto. */
    private function responseBody(Response $response): mixed
    {
        $json = $response->json();

        if (! is_array($json)) {
            return Str::limit($response->body(), 2000);
        }

        if (isset($json['data']['qr']) && is_string($json['data']['qr'])) {
            $json['data']['qr'] = '(imagen PNG base64, '.strlen($json['data']['qr']).' caracteres)';
        }

        if (isset($json['access_token']) && is_string($json['access_token'])) {
            $json['access_token'] = self::mask($json['access_token']);
        }

        return $json;
    }

    private function maskHeaders(array $headers): array
    {
        foreach (['access_token', 'client_id', 'Authorization'] as $key) {
            if (isset($headers[$key])) {
                $headers[$key] = self::mask((string) $headers[$key], $key === 'Authorization' ? 11 : 8);
            }
        }

        return $headers;
    }

    private function maskBody(array $body): array
    {
        if (isset($body['webhook']['value'])) {
            $body['webhook']['value'] = '*** (secreto de '.strlen((string) $body['webhook']['value']).' caracteres)';
        }

        return $body;
    }

    /** "1442981c-…(36)": deja ver el principio para reconocerlo, nunca el valor completo. */
    public static function mask(string $value, int $keep = 8): string
    {
        return strlen($value) <= $keep ? '***' : substr($value, 0, $keep).'…('.strlen($value).')';
    }
}
