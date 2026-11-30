<?php

namespace App\Models\CobrosQr;

use App\Enums\CobrosQr\QrPaymentStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

class QrPayment extends Model
{
    // Solo el servicio QrPaymentService escribe aquí; no hay asignación masiva desde requests.
    protected $guarded = ['id'];

    protected $hidden = ['webhook_secret_hash'];

    protected function casts(): array
    {
        return [
            'status' => QrPaymentStatus::class,
            'amount' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (QrPayment $payment) {
            $payment->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function events(): HasMany
    {
        return $this->hasMany(QrPaymentEvent::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Monto en formato decimal para Enlace y la UI: 30000 -> "300.00".
    public function amountDecimal(): string
    {
        return number_format($this->amount / 100, 2, '.', '');
    }

    public function isPending(): bool
    {
        return $this->status === QrPaymentStatus::Pending;
    }

    /** Nota interna (reference_taken, error…). */
    public function log(string $type, array $payload = []): void
    {
        $this->events()->create(['type' => $type, 'payload' => $payload, 'user_id' => auth()->id()]);
    }

    /** Llamada a Red Enlace con lo enviado y lo recibido (ver EnlaceQrClient::pullExchanges). */
    public function logExchange(array $exchange): void
    {
        $this->events()->create([
            'type' => $exchange['type'],
            'endpoint' => $exchange['endpoint'],
            'http_status' => $exchange['http_status'],
            'duration_ms' => $exchange['duration_ms'],
            'request' => $exchange['request'],
            'response' => $exchange['response'],
            'user_id' => auth()->id(),
        ]);
    }
}
