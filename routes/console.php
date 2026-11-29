<?php

/**
 * ============================================================================
 * RUTAS Y COMANDOS DE CONSOLA (routes/console.php)
 * ============================================================================
 * Define los comandos personalizados ejecutables mediante la terminal Artisan.
 */

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

// Comando de ejemplo de consola para verificar el estado del intérprete Artisan
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Muestra una cita en la consola para diagnóstico de Artisan')->hourly();
