<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cobros QR: consulta a Red Enlace los pagos pendientes (por si se perdió un webhook)
// y vence los QR expirados. Necesita el cron de "php artisan schedule:run".
Schedule::command('qr-payments:reconcile')->everyFiveMinutes()->withoutOverlapping();
