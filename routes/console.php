<?php

/**
 * ============================================================================
 * COMANDOS DE CONSOLA Y TAREAS DE DIAGNÓSTICO (routes/console.php)
 * ============================================================================
 * Comandos CLI administrativos y de verificación forense para FarmaNet Pro.
 */

use App\Services\AuditLogService;
use Illuminate\Support\Facades\Artisan;

Artisan::command('farmanet:verify-audit', function (AuditLogService $auditLogService): int {
    $report = $auditLogService->getIntegrityReport();
    $total = count($auditLogService->getLogs());

    if ($report['is_valid']) {
        $this->info("Cadena de auditoría SHA-256 íntegra ({$total} registro(s) verificado(s)).");

        return self::SUCCESS;
    }

    $this->error("Alerta forense: {$report['compromised_count']} registro(s) comprometido(s).");
    if ($report['first_failure_detail']) {
        $this->line('Detalle inicial: '.$report['first_failure_detail']);
    }

    return self::FAILURE;
})->purpose('Verifica criptográficamente la integridad SHA-256 de la bitácora de auditoría');
