<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cobros QR: guarda cada intercambio con Red Enlace (lo que se envió y lo que respondió)
// y cada aviso del webhook. Los secretos y tokens se guardan enmascarados.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qr_payment_events', function (Blueprint $table) {
            $table->string('endpoint', 160)->nullable()->after('type');   // "POST qr/simple/v2/generate"
            $table->unsignedSmallInteger('http_status')->nullable()->after('endpoint');
            $table->unsignedInteger('duration_ms')->nullable()->after('http_status');
            $table->json('request')->nullable()->after('payload');        // método, url, headers, body
            $table->json('response')->nullable()->after('request');       // status, body
            // Quién la disparó: un usuario del panel. Vacío = Red Enlace (webhook) o la conciliación.
            $table->foreignId('user_id')->nullable()->after('qr_payment_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('qr_payment_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['endpoint', 'http_status', 'duration_ms', 'request', 'response']);
        });
    }
};
