<?php

/**
 * ============================================================================
 * ARCHIVO DE ENRUTAMIENTO WEB (routes/web.php) — FARMANET PRO
 * ============================================================================
 * Define todos los puntos de entrada HTTP de la aplicación divididos en bloques
 * según el módulo funcional y protegidos por Middlewares de Autenticación ('auth'),
 * Control de Acceso Basado en Roles ('role:...') y Límite de Peticiones ('throttle').
 */

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BeautyPromotionController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HealthAgreementController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\IspValidationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Redirección raíz hacia la pantalla de inicio de sesión
Route::get('/', fn () => redirect()->route('login'));

/* ============================================================================
 * BLOQUE 1: AUTENTICACIÓN Y CAMBIO RÁPIDO DE TURNO POR PIN (Pantalla 1)
 * - GET /login: Muestra el formulario de ingreso y operadores designados.
 * - POST /login: Valida RUN/Correo + Contraseña (protegido contra fuerza bruta con throttle).
 * - POST /login/demo/{role}: Cambio rápido de sesión validando PIN de 4 dígitos.
 * - POST /logout: Cierra sesión, invalida token CSRF y registra evento en auditoría.
 * ============================================================================ */
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:30,1')->name('login.submit');
Route::get('/login/csrf', function () {
    return response()->json(['token' => csrf_token()], 200, ['Cache-Control' => 'private, no-store']);
})->middleware('throttle:45,1,login-csrf:')->name('login.csrf');
Route::get('/login/demo/{role}', [AuthController::class, 'blockDirectDemoUrlNavigation'])->where('role', '.*')->name('login.demo.block_get');
Route::post('/login/demo/{role}', [AuthController::class, 'quickLogin'])->middleware('throttle:10,1')->name('login.demo');
Route::get('/recuperar-contrasena', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
Route::post('/recuperar-contrasena/identificar', [PasswordResetController::class, 'identifyAccount'])->middleware('throttle:12,1,pwd-identify:')->name('password.identify');
Route::post('/recuperar-contrasena', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:6,1,pwd-email:')->name('password.email');
Route::post('/recuperar-contrasena/verificar-codigo', [PasswordResetController::class, 'verifyEmailCode'])->middleware('throttle:10,1,pwd-otp:')->name('password.verify_code');
Route::post('/recuperar-contrasena/solicitar-admin', [PasswordResetController::class, 'requestAdminAssistance'])->middleware('throttle:6,1,pwd-admin:')->name('password.request_admin');
Route::get('/restablecer-contrasena/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
Route::post('/restablecer-contrasena', [PasswordResetController::class, 'resetPassword'])->middleware('throttle:10,1,pwd-update:')->name('password.update');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

/* ============================================================================
 * GRUPO PROTEGIDO: RUTAS QUE EXIGEN SESIÓN ACTIVA (Middleware 'auth')
 * ============================================================================ */
Route::middleware(['auth'])->group(function () {
    // Endpoint AJAX para validar en vivo el PIN criptográfico del Químico Farmacéutico
    Route::post('/auth/validate-mfa', [AuthController::class, 'validateMFA'])
        ->middleware('throttle:30,1')
        ->name('auth.validate_mfa');

    /* ------------------------------------------------------------------------
     * BLOQUE 2: MI PERFIL INSTITUCIONAL Y CAMBIO DE CONTRASEÑA
     * Accesible para los 4 roles autenticados. Permite consultar su credencial
     * sanitaria, cambiar su contraseña personal y ver su historial de actividad.
     * Incluye blindaje Anti-IDOR: si un usuario intenta agregar o cambiar un ID
     * numérico en la URL (ej. /perfil/2), el sistema bloquea y audita el intento.
     * ------------------------------------------------------------------------ */
    Route::middleware(['role:vendedor,quimico_farmaceutico,bodeguero,administrador'])->group(function () {
        Route::get('/perfil', [UserController::class, 'showProfile'])->name('perfil.index');
        Route::put('/perfil/password', [UserController::class, 'updateOwnPassword'])->name('perfil.password');
        Route::put('/perfil/primer-ingreso', [UserController::class, 'completeFirstLoginPassword'])->name('perfil.first_login_password');
        Route::put('/perfil/datos', [UserController::class, 'updateOwnProfile'])->name('perfil.update');
        Route::put('/perfil/pin-qf', [UserController::class, 'updateOwnQfPin'])->name('perfil.pin_qf');
        Route::get('/perfil/{idUsuario}', [UserController::class, 'showProfileById'])->whereNumber('idUsuario')->name('perfil.show_id');
        Route::any('/perfil/{segmentoIdor}', [UserController::class, 'blockProfileUrlTampering'])->where('segmentoIdor', '.*')->name('perfil.anti_idor_catchall');
        Route::any('/perfiles/{segmentoIdor?}', [UserController::class, 'blockProfileUrlTampering'])->where('segmentoIdor', '.*')->name('perfiles.anti_idor');
        Route::any('/usuario/{segmentoIdor?}', [UserController::class, 'blockProfileUrlTampering'])->where('segmentoIdor', '.*')->name('usuario.anti_idor');
    });

    /* ------------------------------------------------------------------------
     * BLOQUE 3: TERMINAL PUNTO DE VENTA (POS) — Pantalla 2
     * Gestiona el carrito en sesión, aplicación de convenios, envío de recetas
     * retenidas a la bandeja del Q.F. y emisión transaccional de boletas (ACID).
     * ------------------------------------------------------------------------ */
    Route::middleware(['role:vendedor,quimico_farmaceutico,administrador'])->group(function () {
        Route::get('/pos', [SaleController::class, 'index'])->middleware('throttle:60,1')->name('pos.index');
        Route::get('/comprobantes', [ReceiptController::class, 'index'])->name('comprobantes.index');
        Route::get('/comprobantes/exportar', [ReceiptController::class, 'export'])->middleware('throttle:10,1')->name('comprobantes.export');
        Route::get('/comprobantes/{venta}', [ReceiptController::class, 'show'])->whereNumber('venta')
            ->middleware('signed')
            ->name('comprobantes.show');
        Route::get('/comprobantes/{venta}/pdf', [ReceiptController::class, 'downloadPdf'])->whereNumber('venta')
            ->middleware('signed')
            ->name('comprobantes.pdf');
        Route::post('/comprobantes/{venta}/correo', [ReceiptController::class, 'sendEmail'])->whereNumber('venta')
            ->middleware(['signed', 'throttle:6,1,receipt-email:'])
            ->name('comprobantes.email');
        Route::post('/comprobantes/{venta}/factura-correo', [ReceiptController::class, 'retryInvoiceEmail'])->whereNumber('venta')
            ->middleware(['signed', 'throttle:6,1,invoice-email:'])
            ->name('comprobantes.factura.email');
        Route::post('/pos/add', [SaleController::class, 'addItem'])->middleware('throttle:60,1')->name('pos.add');
        Route::patch('/pos/item/{idMedicamento}', [SaleController::class, 'updateItemQuantity'])->whereNumber('idMedicamento')->name('pos.update_qty');
        Route::delete('/pos/remove/{idMedicamento}', [SaleController::class, 'removeItem'])->whereNumber('idMedicamento')->name('pos.remove');
        Route::post('/pos/discount', [SaleController::class, 'applyHealthDiscount'])->name('pos.discount');
        Route::post('/pos/rut', [SaleController::class, 'verifyOrClearRut'])->middleware('throttle:45,1')->name('pos.rut');
        Route::post('/pos/afiliar', [SaleController::class, 'enrollCustomerInPos'])->middleware('throttle:30,1')->name('pos.enroll');
        Route::post('/pos/clear', [SaleController::class, 'clearCart'])->name('pos.clear');
        Route::post('/pos/request-isp', [SaleController::class, 'requestPrescriptionQueue'])->name('pos.request_isp');
        Route::post('/pos/checkout', [SaleController::class, 'processCheckout'])->middleware('throttle:60,1')->name('pos.checkout');
    });

    /* ------------------------------------------------------------------------
     * BLOQUE 4: CONVENIOS DE SALUD Y VADEMÉCUM — Pantalla 3
     * Separación de privilegios: Vendedor y Q.F. solo consultan (GET);
     * exclusivamente el Administrador puede crear, editar o deshabilitar convenios.
     * ------------------------------------------------------------------------ */
    Route::middleware(['role:vendedor,quimico_farmaceutico,administrador'])->group(function () {
        Route::get('/convenios', [HealthAgreementController::class, 'index'])->name('convenios.index');
        Route::get('/clientes', [CustomerController::class, 'index'])->name('clientes.index');
        Route::post('/clientes', [CustomerController::class, 'store'])->middleware('throttle:30,1')->name('clientes.store');
    });

    Route::middleware(['role:administrador'])->group(function () {
        Route::put('/clientes/{idCliente}', [CustomerController::class, 'update'])->whereNumber('idCliente')->name('clientes.update');
        Route::patch('/clientes/{idCliente}/estado', [CustomerController::class, 'toggleStatus'])->whereNumber('idCliente')->name('clientes.toggle_status');
        Route::post('/clientes/ofertas/enviar', [CustomerController::class, 'sendOfferCampaign'])->middleware('throttle:10,1')->name('clientes.offers.send');
        Route::post('/convenios/sincronizar-oficial', [HealthAgreementController::class, 'syncOfficial'])->middleware('throttle:15,1')->name('convenios.sync_official');
        Route::post('/convenios', [HealthAgreementController::class, 'store'])->name('convenios.store');
        Route::put('/convenios/{idConvenio}', [HealthAgreementController::class, 'update'])->whereNumber('idConvenio')->name('convenios.update');
        Route::patch('/convenios/{idConvenio}/estado', [HealthAgreementController::class, 'toggleStatus'])->whereNumber('idConvenio')->name('convenios.toggle_status');
        Route::delete('/convenios/{idConvenio}', [HealthAgreementController::class, 'destroy'])->whereNumber('idConvenio')->name('convenios.destroy');
    });

    /* ------------------------------------------------------------------------
     * BLOQUE 5: BANDEJA DE AUTORIZACIÓN DE RECETAS RETENIDAS ISP — Pantalla 4
     * Fiscalización de psicotrópicos y estupefacientes (D.S. 404/405).
     * La aprobación exige PIN del Q.F. y sella el registro en SQL y NoSQL.
     * ------------------------------------------------------------------------ */
    Route::middleware(['role:quimico_farmaceutico,administrador'])->group(function () {
        Route::get('/autorizaciones', [IspValidationController::class, 'index'])->name('autorizaciones.index');
        Route::get('/api/autorizaciones/pendientes', [IspValidationController::class, 'listPending'])->name('autorizaciones.pending');
        Route::post('/autorizaciones/{idRegistro}/aprobar', [IspValidationController::class, 'authorizePrescription'])->whereNumber('idRegistro')->middleware('throttle:10,1')->name('autorizaciones.approve');
        Route::post('/autorizaciones/{idRegistro}/rechazar', [IspValidationController::class, 'rejectPrescription'])->whereNumber('idRegistro')->name('autorizaciones.reject');
    });

    /* ------------------------------------------------------------------------
     * BLOQUE 6: GESTIÓN LOGÍSTICA DE INVENTARIO FEFO — Pantalla 5
     * - Lectura FEFO: Todos los roles operativos.
     * - Alta/edición de medicamentos del catálogo: Q.F. y Administrador.
     * - Ingreso de lotes (remesas) y traspaso Bodega -> Vitrina: Bodeguero y Admin.
     * - Baja sanitaria por caducidad/merma (D.S. 466): Exclusivo Q.F. (SoD).
     * ------------------------------------------------------------------------ */
    Route::middleware(['role:bodeguero,quimico_farmaceutico,vendedor,administrador'])->group(function () {
        Route::get('/inventario', [InventoryController::class, 'index'])->name('inventario.index');
        Route::get('/api/inventario/fefo', [InventoryController::class, 'getFefoList'])->name('inventario.fefo');
    });

    Route::middleware(['role:quimico_farmaceutico,administrador'])->group(function () {
        Route::post('/inventario/medicamentos', [InventoryController::class, 'storeMedication'])->name('inventario.medications.store');
        Route::put('/inventario/medicamentos/{idMedicamento}', [InventoryController::class, 'updateMedication'])->whereNumber('idMedicamento')->name('inventario.medications.update');
        Route::patch('/inventario/medicamentos/{idMedicamento}/receta', [InventoryController::class, 'togglePrescriptionRestriction'])->whereNumber('idMedicamento')->name('inventario.medications.toggle_prescription');
    });

    // Gestión de fotografías del catálogo: Exclusivo Administrador General
    Route::middleware(['role:administrador'])->group(function () {
        Route::post('/inventario/medicamentos/{idMedicamento}/imagen', [InventoryController::class, 'updateMedicationImage'])->whereNumber('idMedicamento')->name('inventario.medications.update_image');
    });

    Route::middleware(['role:bodeguero,administrador'])->group(function () {
        Route::post('/inventario/remesa', [InventoryController::class, 'registerBatch'])->name('inventario.register');
        Route::post('/inventario/traspaso', [InventoryController::class, 'transferToDisplay'])->name('inventario.transfer');
    });

    Route::middleware(['role:bodeguero,quimico_farmaceutico,administrador'])->group(function () {
        Route::post('/inventario/retiro-vitrina', [InventoryController::class, 'transferToStorage'])->name('inventario.return_to_storage');
    });

    // Baja sanitaria por caducidad o merma: Exclusivo Químico Farmacéutico (Director Técnico ISP)
    Route::middleware(['role:quimico_farmaceutico'])->group(function () {
        Route::patch('/inventario/lotes/{idLote}/estado', [InventoryController::class, 'toggleBatchStatus'])->whereNumber('idLote')->name('inventario.toggle_batch');
    });

    /* ------------------------------------------------------------------------
     * BLOQUE 7: DASHBOARD GERENCIAL, MANTENEDOR DE USUARIOS Y EXPORTACIÓN DE LOGS
     * Exclusivo Administrador General. Incluye reportes SII/ISP y extracción
     * forense de logs de inicios de sesión y modificaciones del sistema.
     * ------------------------------------------------------------------------ */
    Route::middleware(['role:administrador'])->group(function () {
        Route::get('/promociones/belleza', [BeautyPromotionController::class, 'edit'])->name('promociones.edit');
        Route::put('/promociones/belleza', [BeautyPromotionController::class, 'update'])->name('promociones.update');
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard.index');
        Route::get('/dashboard/export/pdf', [DashboardController::class, 'exportPdf'])->name('dashboard.export.pdf');
        Route::get('/dashboard/export/excel', [DashboardController::class, 'exportExcel'])->name('dashboard.export.excel');

        // HU-05: Mantenedor de Usuarios RBAC, Configuración de Cambio Rápido por PIN y Auditoría Forense NoSQL
        Route::get('/usuarios', [UserController::class, 'index'])->name('usuarios.index');
        Route::post('/usuarios/logs/resellar', [UserController::class, 'resealLogs'])->name('usuarios.logs.reseal');
        Route::get('/usuarios/logs/export/excel', [UserController::class, 'exportLogsExcel'])->name('usuarios.logs.export.excel');
        Route::get('/usuarios/logs/export/csv', [UserController::class, 'exportLogsCsv'])->name('usuarios.logs.export.csv');
        Route::get('/usuarios/logs/export/pdf', [UserController::class, 'exportLogsPdf'])->name('usuarios.logs.export.pdf');
        Route::get('/usuarios/logs/export/json', [UserController::class, 'exportLogsJson'])->name('usuarios.logs.export.json');
        Route::post('/usuarios', [UserController::class, 'store'])->name('usuarios.store');
        Route::post('/usuarios/acceso-rapido', [UserController::class, 'updateQuickAccessList'])->name('usuarios.update_quick_access_list');
        Route::put('/usuarios/{idUsuario}', [UserController::class, 'update'])->whereNumber('idUsuario')->name('usuarios.update');
        Route::put('/usuarios/{idUsuario}/rol', [UserController::class, 'updateRole'])->whereNumber('idUsuario')->name('usuarios.update_role');
        Route::patch('/usuarios/{idUsuario}/estado', [UserController::class, 'toggleStatus'])->whereNumber('idUsuario')->name('usuarios.toggle_status');
        Route::post('/usuarios/{idUsuario}/restablecer-clave', [UserController::class, 'resetTemporaryPassword'])->whereNumber('idUsuario')->middleware('throttle:15,1,admin-pwd-reset:')->name('usuarios.reset_password');
        Route::delete('/usuarios/{idUsuario}/solicitud-clave', [UserController::class, 'dismissPasswordRequest'])->whereNumber('idUsuario')->name('usuarios.dismiss_password_request');
        Route::patch('/usuarios/{idUsuario}/acceso-rapido', [UserController::class, 'toggleQuickAccess'])->whereNumber('idUsuario')->name('usuarios.toggle_quick_access');
    });

    // Bloqueo Anti-IDOR sobre navegación GET directa a /usuarios/{id_o_rut} en la barra de direcciones
    Route::get('/usuarios/{segmentoIdor}', [UserController::class, 'blockDirectUserUrlAccess'])
        ->where('segmentoIdor', '^(?!logs(?:/|$)).+')
        ->name('usuarios.anti_idor_get');
});

// Ruta comodín de respaldo: cualquier dirección inexistente redirige limpiamente al inicio sin exponer pantallas 404
Route::fallback(fn () => redirect()->route('login'));
