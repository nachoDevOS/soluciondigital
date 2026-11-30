<?php

use App\Http\Controllers\CobrosQr\QrPaymentController;
use App\Http\Controllers\CobrosQr\QrPaymentLogController;
use Illuminate\Support\Facades\Route;

// Cobros QR (Red Enlace): panel admin. Se incluye desde routes/web.php (grupo "web").

// ─────────────────────────────────────────────
// PANEL ADMIN — /admin/cobros-qr   ({payment} = uuid)
// ─────────────────────────────────────────────
Route::middleware(['auth', 'verified'])
    ->prefix('admin/cobros-qr')
    ->name('admin.cobros-qr.')
    ->group(function () {
        Route::get('/', [QrPaymentController::class, 'index'])
            ->middleware('permission:payments.view')
            ->name('index');

        // Registro de llamadas a Red Enlace y avisos del webhook (lo enviado y lo recibido)
        Route::get('registro', QrPaymentLogController::class)
            ->middleware('permission:payments.logs')
            ->name('log');

        Route::post('/', [QrPaymentController::class, 'store'])
            ->middleware(['permission:payments.create', 'throttle:10,1'])
            ->name('store');

        Route::get('{payment}/status', [QrPaymentController::class, 'status'])
            ->middleware(['permission:payments.view', 'throttle:60,1'])
            ->name('status');

        Route::post('{payment}/refresh', [QrPaymentController::class, 'refresh'])
            ->middleware(['permission:payments.view', 'throttle:20,1'])
            ->name('refresh');

        Route::post('{payment}/cancel', [QrPaymentController::class, 'cancel'])
            ->middleware('permission:payments.cancel')
            ->name('cancel');
    });
