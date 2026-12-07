<?php

namespace App\View\Composers;

use App\Models\IspLog;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\InventoryService;
use Illuminate\View\View;

/**
 * ============================================================================
 * VIEW COMPOSER GLOBAL: AppLayoutComposer
 * ============================================================================
 * Inyecta de forma desacoplada los indicadores operativos, alertas sanitarias
 * y usuarios de cambio rápido en la plantilla maestra (layouts.app), evitando
 * ejecutar consultas Eloquent o instanciar servicios dentro de vistas Blade.
 */
class AppLayoutComposer
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function compose(View $view): void
    {
        /** @var User|null $currentUser */
        $currentUser = auth()->user();
        $role = $currentUser?->role ?? 'vendedor';

        $pendingIspCount = in_array($role, ['quimico_farmaceutico', 'administrador'], true)
            ? IspLog::where('estado', 'PENDIENTE')->count()
            : 0;

        $lowStockAlertsLayout = $this->inventoryService->checkLowStockAlerts();
        $lowStockCountLayout = $lowStockAlertsLayout->count();

        $fefoAlertsCountLayout = in_array($role, ['bodeguero', 'quimico_farmaceutico', 'administrador'], true)
            ? $this->inventoryService->checkExpiryAlerts(30)->count()
            : 0;

        $auditIntegrityLayout = $role === 'administrador'
            ? $this->auditLogService->verifyChainIntegrity()
            : true;

        $pendingPasswordRequestsCount = $role === 'administrador'
            ? User::where('activo', true)->whereNotNull('solicitud_clave_at')->count()
            : 0;

        $quickSwitchUsers = User::with('rol')
            ->where('activo', true)
            ->where('acceso_rapido', true)
            ->orderBy('id_usuario', 'asc')
            ->get();

        $badgeColors = [
            'vendedor' => 'bg-blue-600/30 text-blue-300 border-blue-400/30',
            'quimico_farmaceutico' => 'bg-emerald-600/30 text-emerald-300 border-emerald-400/30',
            'bodeguero' => 'bg-amber-600/30 text-amber-300 border-amber-400/30',
            'administrador' => 'bg-purple-600/30 text-purple-300 border-purple-400/30',
        ];

        $view->with(compact(
            'currentUser',
            'role',
            'pendingIspCount',
            'lowStockAlertsLayout',
            'lowStockCountLayout',
            'fefoAlertsCountLayout',
            'auditIntegrityLayout',
            'pendingPasswordRequestsCount',
            'quickSwitchUsers',
            'badgeColors',
        ));
    }
}
