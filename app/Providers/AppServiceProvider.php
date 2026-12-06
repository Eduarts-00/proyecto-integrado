<?php

namespace App\Providers;

use App\Models\User;
use App\View\Composers\AppLayoutComposer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/**
 * ============================================================================
 * PROVEEDOR DE SERVICIOS PRINCIPAL: AppServiceProvider
 * ============================================================================
 * Inicializa las políticas de autorización (Gates RBAC), protege la base de
 * datos en producción contra comandos destructivos y vincula View Composers.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Registro de servicios en el contenedor de inyección de dependencias.
     */
    public function register(): void
    {
        //
    }

    /**
     * Arranque de servicios, protección de producción y compuertas RBAC.
     */
    public function boot(): void
    {
        DB::prohibitDestructiveCommands($this->app->isProduction());

        Gate::define('Can_Manage_Stock', fn (User $user): bool => $user->hasPermission('Can_Manage_Stock'));
        Gate::define('Can_Sell_OTC', fn (User $user): bool => $user->hasPermission('Can_Sell_OTC'));
        Gate::define('Can_Authorize_Prescription', fn (User $user): bool => $user->hasPermission('Can_Authorize_Prescription'));
        Gate::define('Can_Audit_Logs', fn (User $user): bool => $user->hasPermission('Can_Audit_Logs'));
        Gate::define('Can_Manage_Users', fn (User $user): bool => $user->hasPermission('Can_Manage_Users'));

        View::composer('layouts.app', AppLayoutComposer::class);
    }
}
