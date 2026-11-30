<?php

namespace App\Services\CobrosQr\Enlace;

use RuntimeException;

// Error al hablar con Red Enlace: HTTP fallido o respuesta con "success": false.
class EnlaceException extends RuntimeException
{
    /**
     * @param  array<int, array{field?: string, message?: string, code?: string}>  $errors
     */
    public function __construct(
        string $message,
        public readonly array $errors = [],
        public readonly ?int $httpStatus = null,
    ) {
        parent::__construct($message);
    }

    // Código del primer error de Enlace, ej: TRANSACCION_NO_ENCONTRADA, ESTADO_INVALIDO.
    public function errorCode(): ?string
    {
        return $this->errors[0]['code'] ?? null;
    }

    public function toArray(): array
    {
        return ['message' => $this->getMessage(), 'errors' => $this->errors, 'http_status' => $this->httpStatus];
    }
}
