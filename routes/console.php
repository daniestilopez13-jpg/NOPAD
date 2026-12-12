<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Comando de ejemplo que trae Laravel (php artisan inspire); NOPAD no lo usa.
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Recalcula la prioridad de las solicitudes pendientes cada hora.
Schedule::command('nopad:recalcular-prioridades')->hourly();