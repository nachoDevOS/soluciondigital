<?php

use App\Http\Controllers\CobrosQr\EnlaceWebhookController;
use Illuminate\Support\Facades\Route;

// Webhooks: llamadas de servidor a servidor.
// Se cargan en bootstrap/app.php FUERA del grupo "web": sin sesión, cookies ni CSRF.
// Cada webhook valida su propio secreto.

// Red Enlace avisa aquí cuando se paga un QR (módulo Cobros QR).
Route::post('webhooks/enlace', EnlaceWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.enlace');
