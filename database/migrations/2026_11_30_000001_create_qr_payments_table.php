<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cada QR generado en Red Enlace. Un intento = una fila.
        Schema::create('qr_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();

            // A qué se le está cobrando (más adelante: invoices). Nullable para pagos de prueba.
            $table->nullableMorphs('payable');

            $table->unsignedBigInteger('amount');            // en centavos: Bs 300.00 = 30000
            $table->char('currency', 3)->default('BOB');
            $table->string('description');                    // "glosa" que ve quien paga

            $table->string('origin_reference')->nullable()->unique();  // nuestro numeroReferencia
            $table->string('enlace_reference')->nullable()->unique();  // numeroReferencia de ATC

            $table->string('status', 20)->default('pending')->index();
            $table->longText('qr_image')->nullable();          // PNG en base64
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();

            // Secreto que Enlace devuelve en el header del webhook (guardado como hash SHA-256).
            $table->string('webhook_secret_hash', 64)->nullable();

            // Datos de quien pagó (de la consulta a Enlace).
            $table->string('payer_name')->nullable();
            $table->string('payer_bank')->nullable();
            $table->string('ach_order')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Auditoría: cada llamada y cada aviso, tal cual (sin credenciales).
        Schema::create('qr_payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('qr_payment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 30);   // generate | verify | cancel | webhook | error
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_payment_events');
        Schema::dropIfExists('qr_payments');
    }
};
