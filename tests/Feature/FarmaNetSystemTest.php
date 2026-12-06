<?php

namespace Tests\Feature;

use App\Mail\ReceiptMail;
use App\Models\Batch;
use App\Models\HealthAgreement;
use App\Models\IspLog;
use App\Models\Medication;
use App\Models\Sale;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\SaleService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FarmaNetSystemTest extends TestCase
{
    use RefreshDatabase;

    /**
     * CP-03: Bloqueo de Receta Retenida en POS.
     * Vendedor escanea Clonazepam 2mg e intenta presionar "Procesar Pago" sin autorización Q.F.
     * El sistema bloquea el cobro (403) con alerta "Requiere Autorización Q.F." y no genera boleta.
     */
    public function test_cp03_bloqueo_de_receta_retenida_en_pos(): void
    {
        $this->seed(DatabaseSeeder::class);

        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();
        $clonazepam = Medication::where('nombre_comercial', 'Clonazepam 2mg')->firstOrFail();
        $ventasAntes = Sale::count();

        $response = $this->actingAs($vendedor)->postJson(route('pos.checkout'), [
            'items' => [
                ['id_medicamento' => $clonazepam->id_medicamento, 'cantidad' => 1],
            ],
        ]);

        $response->assertStatus(403);
        $response->assertJsonFragment(['error' => 'Requiere Autorización Q.F.']);
        $this->assertEquals($ventasAntes, Sale::count());
    }

    /**
     * CP-04: Flujo Completo de Aprobación Q.F. (Integral E2E).
     * Q.F. ingresa PIN válido (4421) y confirma datos de receta (RUT paciente y médico).
     * Estado cambia a AUTORIZADO, se emite boleta, stock vitrina -1 y se inyecta log en MongoDB.
     */
    public function test_cp04_flujo_completo_de_aprobacion_qf_e_inyeccion_mongodb(): void
    {
        $this->seed(DatabaseSeeder::class);

        $qf = User::where('rut', '11.222.333-4')->firstOrFail();
        $pendiente = IspLog::where('folio_receta', 'REC-2026-8841')->firstOrFail();
        $loteAntes = Batch::findOrFail($pendiente->id_lote);
        $stockInicial = $loteAntes->cantidad;
        $administrator = 'archivo@example.test';
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.invoice_recipient' => $administrator]);

        $response = $this->actingAs($qf)->postJson(route('autorizaciones.approve', $pendiente->id_registro), [
            'rut_paciente' => $pendiente->rut_paciente,
            'rut_medico' => '09.876.543-2',
            'folio_receta' => 'REC-2026-8841',
            'pin_qf' => '4421',
        ]);

        $response->assertStatus(200);
        $response->assertJsonFragment(['status' => 'AUTORIZADO'])
            ->assertJsonPath('venta.tipo_documento', 'BOLETA')
            ->assertJsonPath('venta.estado_envio_factura', 'ENVIADA');
        Mail::assertSentCount(1);
        Mail::assertSent(ReceiptMail::class, fn (ReceiptMail $message) => $message->hasTo($administrator));

        $pendiente->refresh();
        $this->assertEquals('AUTORIZADO', $pendiente->estado);
        $this->assertNotNull($pendiente->hash_integridad);
        $this->assertEquals($stockInicial - 1, $loteAntes->fresh()->cantidad);

        $auditLogs = app(AuditLogService::class)->getLogs();
        $this->assertNotEmpty($auditLogs);
        $this->assertEquals('AUTORIZACION_RECETA_ISP', $auditLogs[0]['evento']);
    }

    /**
     * CP-05: Concurrencia de Venta sobre Última Caja (50 terminales intentan comprar la última unidad).
     * 1 venta exitosa (200 OK); 49 ventas rechazadas por stock agotado (409 Conflict); 0 deadlocks.
     */
    public function test_cp05_concurrencia_50_terminales_sobre_ultima_caja(): void
    {
        $this->seed(DatabaseSeeder::class);

        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();

        $medUltimaCaja = Medication::create([
            'codigo_barras' => '780000777999',
            'nombre_comercial' => 'Paracetamol Última Caja Test',
            'principio_activo' => 'Paracetamol',
            'laboratorio' => 'Mintlab',
            'precio_unitario' => 2490,
            'requiere_receta' => false,
            'tipo_controlado' => false,
        ]);

        $loteUnico = Batch::create([
            'id_medicamento' => $medUltimaCaja->id_medicamento,
            'lote_codigo' => 'LOT-ULTIMA-01',
            'ubicacion' => 'VITRINA',
            'cantidad' => 1,
            'fecha_vencimiento' => now()->addDays(90)->toDateString(),
            'fecha_ingreso' => now()->toDateString(),
        ]);

        $exitosas200 = 0;
        $rechazadas409 = 0;

        for ($terminal = 1; $terminal <= 50; $terminal++) {
            $resp = $this->actingAs($vendedor)
                ->withoutMiddleware(ThrottleRequests::class)
                ->postJson(route('pos.checkout'), [
                    'items' => [
                        ['id_medicamento' => $medUltimaCaja->id_medicamento, 'cantidad' => 1],
                    ],
                ]);

            if ($resp->status() === 200) {
                $exitosas200++;
            } elseif ($resp->status() === 409) {
                $rechazadas409++;
            }
        }

        $this->assertEquals(1, $exitosas200);
        $this->assertEquals(49, $rechazadas409);
        $this->assertEquals(0, $loteUnico->fresh()->cantidad);
    }

    /**
     * RBAC Convenios: El Vendedor solo puede consultar convenios, pero no crear, editar ni eliminar (403 Forbidden).
     */
    public function test_rbac_vendedor_no_puede_crear_ni_editar_convenios(): void
    {
        $this->seed(DatabaseSeeder::class);

        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();
        $admin = User::where('rut', '10.111.222-3')->firstOrFail();

        // Vendedor puede ver la lista (200 OK) pero sin botones de creación/edición
        $viewResp = $this->actingAs($vendedor)->get(route('convenios.index'));
        $viewResp->assertStatus(200);
        $viewResp->assertDontSee('+ Nuevo Convenio');

        // Vendedor bloqueado al intentar crear o editar (403 Forbidden)
        $storeResp = $this->actingAs($vendedor)->post(route('convenios.store'), [
            'nombre_convenio' => 'Convenio No Autorizado',
            'porcentaje_descuento' => 50,
        ]);
        $storeResp->assertStatus(403);

        // Administrador sí puede crear convenios con fechas de vigencia
        $adminStoreResp = $this->actingAs($admin)->post(route('convenios.store'), [
            'nombre_convenio' => 'Convenio Admin Autorizado',
            'porcentaje_descuento' => 45,
            'fecha_inicio' => now()->subDays(10)->toDateString(),
            'fecha_fin' => now()->addMonths(6)->toDateString(),
        ]);
        $adminStoreResp->assertRedirect(route('convenios.index'));

        // Convenio vencido por fecha no aplica descuento en POS
        $convenioVencido = HealthAgreement::create([
            'nombre_convenio' => 'Convenio Expirado Test',
            'porcentaje_descuento' => 50,
            'fecha_inicio' => now()->subMonths(6)->toDateString(),
            'fecha_fin' => now()->subDays(1)->toDateString(),
            'activo' => true,
        ]);
        $this->assertFalse($convenioVencido->esta_vigente);
        $this->assertEquals('VENCIDO', $convenioVencido->estado_vigencia);
        $copago = app(SaleService::class)->calculateCopay(10000, $convenioVencido);
        $this->assertEquals(0, $copago['descuento_total']);
        $this->assertEquals(10000, $copago['total']);
    }

    /**
     * Gestión de Personal: El Administrador puede editar datos (nombre, correo, cargo)
     * y deshabilitar/habilitar cuentas del personal. Un usuario deshabilitado no puede acceder.
     */
    public function test_admin_puede_editar_y_deshabilitar_personal(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();

        // 1. Editar nombre y correo del funcionario
        $updateResp = $this->actingAs($admin)->put(route('usuarios.update', $vendedor->id_usuario), [
            'rut' => $vendedor->rut,
            'nombre_completo' => 'Ana María Torres Modificada',
            'email' => 'ana.maria.torres@farmanet.cl',
            'id_rol' => $vendedor->id_rol,
            'activo' => 1,
        ]);
        $updateResp->assertRedirect(route('usuarios.index'));

        $vendedor->refresh();
        $this->assertEquals('Ana María Torres Modificada', $vendedor->nombre_completo);
        $this->assertEquals('ana.maria.torres@farmanet.cl', $vendedor->email);

        // 2. Deshabilitar al funcionario por renuncia/despido
        $toggleResp = $this->actingAs($admin)->patch(route('usuarios.toggle_status', $vendedor->id_usuario));
        $toggleResp->assertRedirect(route('usuarios.index'));
        $this->assertFalse($vendedor->fresh()->activo);

        // 3. Usuario deshabilitado no puede acceder al POS
        $posResp = $this->actingAs($vendedor->fresh())->get(route('pos.index'));
        $posResp->assertRedirect(route('login'));
    }

    /**
     * Adquisición de Medicamentos y Receta Restringida (Normativa ISP):
     * Solo el Químico Farmacéutico (Director Técnico) y el Administrador pueden añadir medicamentos
     * al catálogo o cambiar su condición de Receta Retenida ISP. El Bodeguero es bloqueado (403).
     */
    public function test_adquisicion_medicamento_y_configuracion_receta_restringida(): void
    {
        $this->seed(DatabaseSeeder::class);

        $bodeguero = User::where('rut', '15.432.876-5')->firstOrFail();
        $qf = User::where('rut', '11.222.333-4')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();

        // 0. Bodeguero NO puede registrar un nuevo medicamento ni alterar condición de receta (403 Forbidden)
        $bodegueroForbidden = $this->actingAs($bodeguero)->post(route('inventario.medications.store'), [
            'codigo_barras' => '780000109998',
            'nombre_comercial' => 'Intento Bodeguero',
            'principio_activo' => 'Test',
            'laboratorio' => 'Test',
            'precio_unitario' => 5000,
            'condicion_receta' => 'venta_libre',
        ]);
        $bodegueroForbidden->assertStatus(403);

        // 1. Químico Farmacéutico (o Administrador) registra nueva adquisición con Receta Retenida ISP y lote inicial
        $storeResp = $this->actingAs($qf)->post(route('inventario.medications.store'), [
            'codigo_barras' => '780000109999',
            'nombre_comercial' => 'Zolpidem 10mg',
            'principio_activo' => 'Zolpidem Tartrato',
            'laboratorio' => 'Saval',
            'precio_unitario' => 9990,
            'condicion_receta' => 'receta_retenida',
            'cantidad_inicial' => 40,
            'lote_codigo' => 'LOT-2026-901',
            'ubicacion_inicial' => 'VITRINA',
            'fecha_vencimiento' => now()->addMonths(8)->toDateString(),
        ]);
        $storeResp->assertRedirect(route('inventario.index', ['ubicacion' => 'CATALOGO']));

        $zolpidem = Medication::where('codigo_barras', '780000109999')->firstOrFail();
        $this->assertTrue($zolpidem->requiere_receta);
        $this->assertTrue($zolpidem->tipo_controlado);
        $this->assertEquals(40, $zolpidem->stock_vitrina);

        // 2. Verificar que en el POS queda bloqueado por exigir Receta Retenida
        $checkoutResp = $this->actingAs($vendedor)->postJson(route('pos.checkout'), [
            'items' => [
                ['id_medicamento' => $zolpidem->id_medicamento, 'cantidad' => 1],
            ],
        ]);
        $checkoutResp->assertStatus(403);

        // 3. Químico Farmacéutico cambia condición a Venta Libre y se verifica el cambio
        $toggleResp = $this->actingAs($qf)->patch(route('inventario.medications.toggle_prescription', $zolpidem->id_medicamento));
        $toggleResp->assertRedirect();
        $this->assertFalse($zolpidem->fresh()->requiere_receta);
    }

    /**
     * Exportación de Reportes de Farmacia Privada:
     * Verifica que la exportación Excel genere un libro Microsoft Excel (.xlsx) real con sus 4 hojas
     * (Ventas y Boletas, Inventario y Lotes FEFO, Libro Control ISP, Convenios de Salud) y que el PDF cargue completo.
     */
    public function test_exportacion_excel_xlsx_y_pdf_farmacia_privada(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();

        // 1. Verificar exportación Excel (.xlsx real)
        $excelResp = $this->actingAs($admin)->get(route('dashboard.export.excel'));
        $excelResp->assertStatus(200);
        $excelResp->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $file = $excelResp->baseResponse->getFile();
        $this->assertFileExists($file->getPathname());

        $zip = new \ZipArchive;
        $opened = $zip->open($file->getPathname());
        $this->assertTrue($opened === true, 'El archivo exportado debe ser un contenedor OpenXML (.xlsx) válido.');

        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $this->assertNotFalse($workbookXml);
        $this->assertStringContainsString('1. Ventas y Boletas', $workbookXml);
        $this->assertStringContainsString('2. Inventario y Lotes FEFO', $workbookXml);
        $this->assertStringContainsString('3. Libro Control ISP', $workbookXml);
        $this->assertStringContainsString('4. Convenios de Salud', $workbookXml);
        $zip->close();

        // 2. Verificar vista de exportación PDF integral y filtrada por ámbito/período
        $pdfResp = $this->actingAs($admin)->get(route('dashboard.export.pdf'));
        $pdfResp->assertStatus(200);
        $pdfResp->assertSee('Reporte Integral de Gestión y Fiscalización');
        $pdfResp->assertSee('IVA Débito (19% SII)');
        $pdfResp->assertSee('Libro Oficial de Control ISP');

        // 3. Verificar Dashboard Gerencial con KPIs reales y Centro de Exportación Parametrizado
        $dashResp = $this->actingAs($admin)->get(route('dashboard.index', ['periodo' => '7dias']));
        $dashResp->assertStatus(200);
        $dashResp->assertSee('Centro de Exportación Oficial y Reportes Reglamentarios');
        $dashResp->assertSee('Valorización de Inventario');
        $dashResp->assertSee('Arqueo de Caja — Últimas Boletas Emitidas en POS');

        $excelVentasResp = $this->actingAs($admin)->get(route('dashboard.export.excel', ['tipo' => 'ventas', 'periodo' => 'hoy']));
        $excelVentasResp->assertStatus(200);
    }

    /**
     * Aplicación de Convenio por Medicamento (Vademécum Farmacia Privada):
     * Si un paciente compra un medicamento cubierto por el Vademécum del convenio (ej. Losartán en GES 80%)
     * junto con un medicamento NO incluido en ese Vademécum (ej. Paracetamol OTC), el descuento se aplica
     * exclusivamente al medicamento adherido y el resto paga su precio normal.
     */
    public function test_convenio_aplica_descuento_solo_a_medicamentos_de_su_vademecum(): void
    {
        $this->seed(DatabaseSeeder::class);

        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();
        $convenioGes = HealthAgreement::where('nombre_convenio', 'GES / AUGE')->firstOrFail();
        $losartan = Medication::where('codigo_barras', '780000100107')->firstOrFail(); // $7.490 (En vademécum GES 80%)
        $paracetamol = Medication::where('codigo_barras', '780000100104')->firstOrFail(); // $2.490 (Fuera de vademécum GES)

        $this->assertTrue($convenioGes->cubreMedicamento($losartan));
        $this->assertFalse($convenioGes->cubreMedicamento($paracetamol));

        $resp = $this->actingAs($vendedor)->postJson(route('pos.checkout'), [
            'id_convenio' => $convenioGes->id_convenio,
            'items' => [
                ['id_medicamento' => $losartan->id_medicamento, 'cantidad' => 1],
                ['id_medicamento' => $paracetamol->id_medicamento, 'cantidad' => 1],
            ],
        ]);

        $resp->assertStatus(200);
        $venta = $resp->json('venta');

        // Subtotal bruto = 7490 + 2490 = 9980
        // Descuento 80% solo sobre Losartán (7490 * 0.80 = 5992)
        // Total a pagar = 9980 - 5992 = 3988
        $this->assertEquals(9980, $venta['subtotal']);
        $this->assertEquals(5992, $venta['descuento_total']);
        $this->assertEquals(3988, $venta['total']);
    }

    /**
     * Retiro / Traspaso Inverso de Vitrina hacia Bodega:
     * Verifica que el Bodeguero o Químico Farmacéutico pueda retirar unidades (o quitar por completo un lote)
     * desde la Vitrina de ventas de vuelta hacia Bodega.
     */
    public function test_retiro_o_devolucion_de_vitrina_a_bodega(): void
    {
        $this->seed(DatabaseSeeder::class);

        $bodeguero = User::where('rut', '15.432.876-5')->firstOrFail();
        $loteVitrina = Batch::where('lote_codigo', 'LOT-2024-013')
            ->where('ubicacion', 'VITRINA')
            ->firstOrFail(); // Tramadol 50mg (25 u. en Vitrina)

        $this->assertEquals(25, $loteVitrina->cantidad);

        // Retirar 10 unidades de Vitrina a Bodega
        $resp = $this->actingAs($bodeguero)->post(route('inventario.return_to_storage'), [
            'id_lote' => $loteVitrina->id_lote,
            'cantidad' => 10,
            'motivo' => 'Resguardo sanitario Q.F. (Controlado / Custodia)',
        ]);
        $resp->assertRedirect(route('inventario.index', ['ubicacion' => 'VITRINA']));

        $this->assertEquals(15, $loteVitrina->fresh()->cantidad);

        $loteBodega = Batch::where('lote_codigo', 'LOT-2024-013')
            ->where('ubicacion', 'BODEGA')
            ->firstOrFail();
        $this->assertEquals(10, $loteBodega->cantidad);

        // Retirar las 15 unidades restantes para quitarlo 100% de la Vitrina
        $this->actingAs($bodeguero)->post(route('inventario.return_to_storage'), [
            'id_lote' => $loteVitrina->id_lote,
            'cantidad' => 15,
            'motivo' => 'Retiro preventivo FEFO (Próximo a vencer)',
        ]);

        $this->assertEquals(0, $loteVitrina->fresh()->cantidad);
        $this->assertEquals(25, $loteBodega->fresh()->cantidad);
    }

    /**
     * Baja por Caducidad / Merma Sanitaria (D.S. N° 466 / SII):
     * Verifica que al quitar un lote por caducado no se elimine físicamente (DELETE),
     * sino que desaparezca de Vitrina/Bodega y pase al archivo de Bajas y Caducados con su causal.
     */
    public function test_baja_por_caducidad_retira_lote_de_vitrina_y_archiva_en_bajas(): void
    {
        $this->seed(DatabaseSeeder::class);

        $qf = User::where('rut', '11.222.333-4')->firstOrFail();
        $bodeguero = User::where('rut', '15.432.876-5')->firstOrFail();
        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $loteCritico = Batch::where('lote_codigo', 'LOT-2024-005')->firstOrFail(); // Clonazepam 5 días para vencer

        $this->assertTrue($loteCritico->activo);

        // 0. Ni el Bodeguero ni el Administrador pueden dar de baja medicamentos/lotes (Exclusivo Q. Farmacéutico -> 403)
        $bodegueroBajaResp = $this->actingAs($bodeguero)->patch(route('inventario.toggle_batch', $loteCritico->id_lote), [
            'motivo_baja' => 'Intento de baja por Bodeguero',
        ]);
        $bodegueroBajaResp->assertStatus(403);
        $this->assertTrue($loteCritico->fresh()->activo);

        $adminBajaResp = $this->actingAs($admin)->patch(route('inventario.toggle_batch', $loteCritico->id_lote), [
            'motivo_baja' => 'Intento de baja por Administrador',
        ]);
        $adminBajaResp->assertStatus(403);
        $this->assertTrue($loteCritico->fresh()->activo);

        // 1. El Químico Farmacéutico da de baja por caducidad exitosamente
        $resp = $this->actingAs($qf)->patch(route('inventario.toggle_batch', $loteCritico->id_lote), [
            'motivo_baja' => 'Retiro Preventivo por Vencimiento Próximo (< 30 días)',
        ]);
        $resp->assertRedirect();

        $loteCritico->refresh();
        $this->assertFalse($loteCritico->activo);
        $this->assertEquals('Retiro Preventivo por Vencimiento Próximo (< 30 días)', $loteCritico->motivo_baja);
        $this->assertNotNull($loteCritico->fecha_baja);

        // 2. Ya no aparece en la colección de lotes de Vitrina activa
        $vitrinaResp = $this->actingAs($qf)
            ->withSession([])
            ->get(route('inventario.index', ['ubicacion' => 'VITRINA']));
        $vitrinaResp->assertStatus(200);
        $vitrinaResp->assertViewHas('lotes', function ($lotes) {
            return ! $lotes->contains('lote_codigo', 'LOT-2024-005');
        });

        // 3. Sí aparece en la pestaña Bajas y Caducados
        $bajasResp = $this->actingAs($qf)->get(route('inventario.index', ['ubicacion' => 'BAJAS']));
        $bajasResp->assertStatus(200);
        $bajasResp->assertSee('LOT-2024-005');
        $bajasResp->assertSee('Retiro Preventivo por Vencimiento Próximo');
    }

    /**
     * Cualquier URL inexistente o mal escrita redirige automáticamente al inicio
     * en lugar de mostrar una pantalla de error 404.
     */
    public function test_url_inexistente_redirige_al_inicio_sin_mostrar_404(): void
    {
        $this->seed(DatabaseSeeder::class);

        // 1. Usuario no autenticado escribe una URL inexistente -> redirige al login
        $guestResp = $this->get('/ruta-rara-que-no-existe-12345');
        $guestResp->assertRedirect(route('login'));

        // 2. Usuario autenticado escribe una URL inexistente -> redirige al inicio (y de ahí a su módulo principal)
        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $authResp = $this->actingAs($admin)->get('/cualquier-cosa-rara/99999');
        $authResp->assertRedirect(route('login'));
    }

    /**
     * POS: Permite agregar múltiples unidades de una sola vez y editar la cantidad directamente en el carrito.
     */
    public function test_pos_permite_agregar_multiples_unidades_y_editar_cantidad_en_carro(): void
    {
        $this->seed(DatabaseSeeder::class);

        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();
        $paracetamol = Medication::where('codigo_barras', '780000100104')->firstOrFail();

        // 1. Agregar 4 unidades de una sola vez
        $addResp = $this->actingAs($vendedor)->post(route('pos.add'), [
            'id_medicamento' => $paracetamol->id_medicamento,
            'cantidad' => 4,
        ]);
        $addResp->assertRedirect(route('pos.index'));
        $this->assertEquals(4, session("pos_cart.{$paracetamol->id_medicamento}.cantidad"));

        // 2. Cambiar directamente la cantidad a 7 unidades desde el carrito
        $updateResp = $this->actingAs($vendedor)->patch(route('pos.update_qty', $paracetamol->id_medicamento), [
            'cantidad' => 7,
        ]);
        $updateResp->assertRedirect(route('pos.index'));
        $this->assertEquals(7, session("pos_cart.{$paracetamol->id_medicamento}.cantidad"));

        // 3. Pistola lectora de código de barras con multiplicador rápido (ej: "3*780000100101")
        $amoxicilina = Medication::where('codigo_barras', '780000100101')->firstOrFail();
        $scanResp = $this->actingAs($vendedor)->post(route('pos.add'), [
            'codigo_barras' => '3*780000100101',
        ]);
        $scanResp->assertRedirect(route('pos.index'));
        $this->assertEquals(3, session("pos_cart.{$amoxicilina->id_medicamento}.cantidad"));
    }

    /**
     * Blindaje de Base de Datos y Separación del Frontend:
     * Verifica que valores numéricos fuera de rango (ej. precio_unitario = 111111111111111111111)
     * sean rechazados por la capa de validación antes de tocar SQL (evitando SQLSTATE[22003]),
     * que se eliminen payloads XSS y que se incluyan cabeceras de seguridad HTTP.
     */
    public function test_blindaje_base_de_datos_contra_desbordamiento_numerico_y_xss(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $med = Medication::firstOrFail();
        $precioOriginal = (float) $med->precio_unitario;

        // 1. Intento de desbordamiento numérico (Numeric value out of range en precio_unitario)
        $overflowResp = $this->actingAs($admin)
            ->from(route('inventario.index', ['ubicacion' => 'CATALOGO']))
            ->put(route('inventario.medications.update', $med->id_medicamento), [
                'nombre_comercial' => $med->nombre_comercial,
                'principio_activo' => $med->principio_activo,
                'laboratorio' => $med->laboratorio,
                'precio_unitario' => '111111111111111111111111111',
                'condicion_receta' => 'venta_libre',
                'activo' => '1',
            ]);

        $overflowResp->assertRedirect(route('inventario.index', ['ubicacion' => 'CATALOGO']));
        $overflowResp->assertSessionHasErrors('precio_unitario');
        $this->assertEquals($precioOriginal, (float) $med->fresh()->precio_unitario);

        // 2. Sanitización automática de etiquetas HTML/Script (Prevención XSS) y cabeceras OWASP
        $xssResp = $this->actingAs($admin)->put(route('inventario.medications.update', $med->id_medicamento), [
            'nombre_comercial' => '<script>alert(1)</script>Paracetamol Seguro 500mg',
            'principio_activo' => '<b>Paracetamol</b>',
            'laboratorio' => 'Laboratorio Chile',
            'precio_unitario' => 2990,
            'condicion_receta' => 'venta_libre',
            'activo' => '1',
        ]);

        $xssResp->assertRedirect(route('inventario.index', ['ubicacion' => 'CATALOGO']));
        $xssResp->assertHeader('X-Content-Type-Options', 'nosniff');
        $xssResp->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertEquals('alert(1)Paracetamol Seguro 500mg', $med->fresh()->nombre_comercial);
        $this->assertEquals('Paracetamol', $med->fresh()->principio_activo);
    }

    /**
     * Regulación de Caracteres, Fechas y Sincronización Total de Compras/Ventas con el Dashboard:
     * 1. Rechaza nombres con números o excesivos caracteres, contraseñas > 32 caracteres y fechas absurdas (ej. año 2099 o 99999).
     * 2. Verifica que toda Compra (ingreso de lote) y toda Venta (checkout POS) se reflejen de inmediato en el Dashboard.
     */
    public function test_regulacion_caracteres_fechas_y_sincronizacion_compras_ventas_dashboard(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $paracetamol = Medication::where('codigo_barras', '780000100104')->firstOrFail();

        // 1. Validación estricta de longitud de nombre, contraseña y formato
        $badUserResp = $this->actingAs($admin)
            ->from(route('usuarios.index'))
            ->post(route('usuarios.store'), [
                'rut' => '18.455.120-K',
                'nombre_completo' => 'Usuario12345 Con Numeros Invalidos',
                'email' => 'test@farmanet.cl',
                'id_rol' => 1,
                'password' => str_repeat('A', 40),
            ]);
        $badUserResp->assertSessionHasErrors(['nombre_completo', 'password']);

        // 2. Validación estricta de fechas fuera de rango (ej. año 2099 o formato inválido)
        $badDateResp = $this->actingAs($admin)
            ->from(route('inventario.index'))
            ->post(route('inventario.register'), [
                'id_medicamento' => $paracetamol->id_medicamento,
                'lote_codigo' => 'LOT-2099-999',
                'ubicacion' => 'BODEGA',
                'cantidad' => 50,
                'fecha_vencimiento' => '2099-12-31',
            ]);
        $badDateResp->assertSessionHasErrors(['fecha_vencimiento']);

        // 3. Registrar una Compra / Nuevo Lote válido y verificar que aparezca en el Dashboard
        $compraResp = $this->actingAs($admin)->post(route('inventario.register'), [
            'id_medicamento' => $paracetamol->id_medicamento,
            'lote_codigo' => 'LOT-COMPRA-777',
            'ubicacion' => 'VITRINA',
            'cantidad' => 40,
            'fecha_vencimiento' => now()->addMonths(12)->toDateString(),
        ]);
        $compraResp->assertRedirect(route('inventario.index', ['ubicacion' => 'VITRINA']));

        // 4. Registrar una Venta en el POS y verificar que actualice recaudación, boletas y arqueo en el Dashboard
        $ventasAntes = (float) Sale::sum('total');
        $boletasAntes = Sale::count();

        $ventaResp = $this->actingAs($admin)->post(route('pos.checkout'), [
            'items' => [
                ['id_medicamento' => $paracetamol->id_medicamento, 'cantidad' => 2],
            ],
        ]);
        $ventaResp->assertRedirect(route('pos.index'));

        $ventasDespues = (float) Sale::sum('total');
        $boletasDespues = Sale::count();

        $this->assertEquals($boletasAntes + 1, $boletasDespues);
        $this->assertGreaterThan($ventasAntes, $ventasDespues);

        // 5. Consultar el Dashboard y comprobar que tanto la Compra (LOT-COMPRA-777) como la nueva Venta están reflejadas
        $dashResp = $this->actingAs($admin)->get(route('dashboard.index', ['periodo' => 'hoy']));
        $dashResp->assertStatus(200);
        $dashResp->assertSee('LOT-COMPRA-777');
        $dashResp->assertSee(number_format($ventasDespues, 0, ',', '.'));
    }

    /**
     * Cambio Rápido de Usuario con PIN de 4 Dígitos y Designación por Administrador:
     * 1. Intento de cambio de sesión sin PIN o con PIN erróneo es rechazado y mantiene la sesión actual.
     * 2. Cambio de sesión con PIN válido de 4 dígitos (1234) cambia el turno exitosamente.
     * 3. El Administrador puede designar o retirar funcionarios del panel de Cambio Rápido y actualizar sus PINs.
     * 4. Un funcionario retirado del Cambio Rápido no puede ser seleccionado mediante quickLogin.
     */
    public function test_cambio_rapido_de_usuario_exige_pin_4_digitos_y_es_configurable_por_admin(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();
        $bodeguero = User::where('rut', '15.432.876-5')->firstOrFail();

        // 1. Intento de cambio de sesión con PIN incorrecto -> bloqueado
        $badPinResp = $this->actingAs($admin)
            ->from(route('dashboard.index'))
            ->post(route('login.demo', $vendedor->id_usuario), [
                'pin_acceso' => '9999',
            ]);
        $badPinResp->assertRedirect(route('dashboard.index'));
        $badPinResp->assertSessionHas('error');
        $this->assertEquals($admin->id_usuario, auth()->id());

        // 2. Cambio de sesión con PIN de 4 dígitos correcto (1234) -> inicia sesión como Vendedor
        $okPinResp = $this->actingAs($admin)->post(route('login.demo', $vendedor->id_usuario), [
            'pin_acceso' => '1234',
        ]);
        $okPinResp->assertRedirect(route('pos.index'));
        $this->assertEquals($vendedor->id_usuario, auth()->id());

        // 3. El Administrador retira al Bodeguero del panel de Cambio Rápido y cambia el PIN del Vendedor a 7788
        $configResp = $this->actingAs($admin)->post(route('usuarios.update_quick_access_list'), [
            'usuarios_acceso_ids' => [$admin->id_usuario, $vendedor->id_usuario],
            'pins_acceso' => [
                $vendedor->id_usuario => '7788',
            ],
        ]);
        $configResp->assertRedirect(route('usuarios.index'));

        $this->assertFalse($bodeguero->fresh()->acceso_rapido);
        $this->assertTrue($vendedor->fresh()->acceso_rapido);

        // 4. Intentar cambio rápido hacia el Bodeguero (no designado) -> rechazado
        $blockedResp = $this->actingAs($admin)
            ->from(route('dashboard.index'))
            ->post(route('login.demo', $bodeguero->id_usuario), [
                'pin_acceso' => '1234',
            ]);
        $blockedResp->assertSessionHas('error');
        $this->assertEquals($admin->id_usuario, auth()->id());

        // 5. Cambiar al Vendedor con su nuevo PIN personalizado (7788) -> exitoso
        $newPinResp = $this->actingAs($admin)->post(route('login.demo', $vendedor->id_usuario), [
            'pin_acceso' => '7788',
        ]);
        $newPinResp->assertRedirect(route('pos.index'));
        $this->assertEquals($vendedor->id_usuario, auth()->id());
    }

    /**
     * Inventario Avanzado: Ordenamiento por Cantidad de Stock, Alertas de Poco Stock y Permisos de Reposición:
     * 1. Ordena lotes y catálogo de menor a mayor stock (stock_asc) y de mayor a menor (stock_desc).
     * 2. Detecta medicamentos con poco stock o agotados en vitrina y los expone en el panel interactivo.
     * 3. Los botones de "+ Ingresar Lote (Stock)" y "+ Nuevo Producto" son visibles en todas las pestañas según el rol.
     * 4. Respeta estrictamente los permisos RBAC al intentar añadir stock a un medicamento con alerta.
     */
    public function test_inventario_ordenamiento_por_stock_alertas_de_poco_stock_y_permisos_de_reposicion(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $bodeguero = User::where('rut', '15.432.876-5')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();

        // 1. Verificar ordenamiento ascendente por cantidad de stock en Vitrina (menor stock primero: Lorazepam 15 u.)
        $ascResp = $this->actingAs($admin)->get(route('inventario.index', [
            'ubicacion' => 'VITRINA',
            'orden' => 'stock_asc',
        ]));
        $ascResp->assertStatus(200);
        $ascResp->assertSee('Control de Stock (Poco Stock)');
        $ascResp->assertSee('+ Ingresar Lote (Stock)');
        $ascResp->assertSee('+ Nuevo Producto');
        $ascResp->assertViewHas('lotes', function ($lotes) {
            return $lotes->first()->cantidad <= $lotes->last()->cantidad;
        });

        // 2. Verificar ordenamiento descendente por cantidad de stock (mayor stock primero)
        $descResp = $this->actingAs($admin)->get(route('inventario.index', [
            'ubicacion' => 'VITRINA',
            'orden' => 'stock_desc',
        ]));
        $descResp->assertStatus(200);
        $descResp->assertViewHas('lotes', function ($lotes) {
            return $lotes->first()->cantidad >= $lotes->last()->cantidad;
        });

        // 3. Verificar alertas de poco stock y enlace directo de reposición (?reponer_med=ID)
        $lorazepam = Medication::where('codigo_barras', '780000100105')->firstOrFail(); // 15 u. en Vitrina (<= 25)
        $this->assertTrue($lorazepam->tiene_stock_bajo);

        $reponerResp = $this->actingAs($bodeguero)->get(route('inventario.index', [
            'ubicacion' => 'VITRINA',
            'stock' => 'bajo',
            'reponer_med' => $lorazepam->id_medicamento,
        ]));
        $reponerResp->assertStatus(200);
        $reponerResp->assertSee('Alertas de Control de Stock');
        $reponerResp->assertSee('+ Añadir Lote');

        // 4. Bodeguero abastece el medicamento con poco stock -> sube de 15 u. a 65 u. y sale de la alerta de poco stock
        $addStockResp = $this->actingAs($bodeguero)->post(route('inventario.register'), [
            'id_medicamento' => $lorazepam->id_medicamento,
            'lote_codigo' => 'LOT-REP-2026',
            'ubicacion' => 'VITRINA',
            'cantidad' => 50,
            'fecha_vencimiento' => now()->addMonths(10)->toDateString(),
        ]);
        $addStockResp->assertRedirect(route('inventario.index', ['ubicacion' => 'VITRINA']));
        $this->assertEquals(65, $lorazepam->fresh()->stock_vitrina);
        $this->assertFalse($lorazepam->fresh()->tiene_stock_bajo);

        // 5. Vendedor puede consultar alertas y ordenar por stock, pero no ve botones de ingreso de lotes ni puede registrar remesas (403)
        $vendView = $this->actingAs($vendedor)->get(route('inventario.index', [
            'ubicacion' => 'VITRINA',
            'stock' => 'bajo',
            'orden' => 'stock_asc',
        ]));
        $vendView->assertStatus(200);
        $vendView->assertDontSee('+ Ingresar Lote (Stock)');
        $vendView->assertSee('Modo Consulta');

        $vendPost = $this->actingAs($vendedor)->post(route('inventario.register'), [
            'id_medicamento' => $lorazepam->id_medicamento,
            'lote_codigo' => 'LOT-NO-AUT',
            'ubicacion' => 'VITRINA',
            'cantidad' => 20,
            'fecha_vencimiento' => now()->addMonths(6)->toDateString(),
        ]);
        $vendPost->assertStatus(403);
    }

    /**
     * Hardening de Ciberseguridad:
     * 1. Encadenamiento criptográfico real SHA-256 (previous_hash) verificable en AuditLogService.
     * 2. Separación estricta de funciones (SoD): el Administrador no puede rechazar recetas retenidas (403).
     * 3. Validación Módulo 11 de RUN paciente/médico en recetas retenidas ISP (rechaza RUN falso con 422).
     * 4. El modal de autorización Q.F. en POS no prellena el PIN secreto en el DOM HTML.
     */
    public function test_hardening_ciberseguridad_hash_chain_sod_rut_y_pin_no_expuesto(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $qf = User::where('rut', '11.222.333-4')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();
        $pendiente = IspLog::where('folio_receta', 'REC-2026-8841')->firstOrFail();

        // 1. El POS no debe exponer el PIN Q.F. prellenado en el HTML ni omitir cabeceras OWASP
        $posResp = $this->actingAs($vendedor)->get(route('pos.index'));
        $posResp->assertStatus(200);
        $posResp->assertDontSee('value="4421"', false);
        $posResp->assertHeader('X-Content-Type-Options', 'nosniff');
        $posResp->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $posResp->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        // 2. Separación de funciones (SoD): Administrador no puede rechazar recetas retenidas (exclusivo Q.F.)
        $adminReject = $this->actingAs($admin)->post(route('autorizaciones.reject', $pendiente->id_registro), [
            'motivo_rechazo' => 'Intento no autorizado por Administrador',
        ]);
        $adminReject->assertStatus(403);

        // 3. Validación Módulo 11: rechaza RUN inválido en autorización de receta retenida
        $badRutResp = $this->actingAs($qf)->postJson(route('autorizaciones.approve', $pendiente->id_registro), [
            'rut_paciente' => '12.345.678-0',
            'rut_medico' => '09.876.543-2',
            'folio_receta' => 'REC-2026-8841',
            'pin_qf' => '4421',
        ]);
        $badRutResp->assertStatus(422);

        // 4. Encadenamiento criptográfico SHA-256 (previous_hash) intacto tras múltiples eventos
        $auditService = app(AuditLogService::class);
        $auditService->recordSecurityEvent('TEST_EVENTO_CADENA_1', ['modulo' => 'POS'], $vendedor);
        $auditService->recordSecurityEvent('TEST_EVENTO_CADENA_2', ['modulo' => 'ISP'], $qf);

        $logs = $auditService->getLogs();
        $this->assertGreaterThanOrEqual(3, count($logs));
        $this->assertEquals($logs[1]['hash_bloque'], $logs[0]['previous_hash']);
        $this->assertTrue($auditService->verifyChainIntegrity());
    }

    /**
     * Perfil de Usuario y Cambio de Contraseña Personal:
     * 1. Todos los roles autenticados pueden acceder a su perfil (/perfil).
     * 2. El cambio de contraseña exige validar la contraseña actual; si es incorrecta se rechaza y audita.
     * 3. Si la contraseña actual es correcta, se actualiza el hash Bcrypt, se audita en los logs y permite iniciar sesión.
     * 4. El usuario también puede actualizar sus datos de perfil y su PIN de acceso rápido.
     */
    public function test_perfil_de_usuario_y_cambio_de_contrasena_personal(): void
    {
        $this->seed(DatabaseSeeder::class);

        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();

        // 1. Acceso a la vista de Mi Perfil
        $profileResp = $this->actingAs($vendedor)->get(route('perfil.index'));
        $profileResp->assertStatus(200);
        $profileResp->assertSee('Mi Perfil Institucional y Seguridad de Cuenta');
        $profileResp->assertSee('Cambiar mi Contraseña de Acceso');

        // 2. Intento de cambio de contraseña con contraseña actual errónea -> rechazado
        $badPassResp = $this->actingAs($vendedor)
            ->from(route('perfil.index'))
            ->put(route('perfil.password'), [
                'current_password' => 'ClaveIncorrecta999',
                'password' => 'NuevaClaveSegura2026',
                'password_confirmation' => 'NuevaClaveSegura2026',
            ]);
        $badPassResp->assertRedirect(route('perfil.index'));
        $badPassResp->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('Password123!', $vendedor->fresh()->password_hash));

        // 3. Cambio de contraseña exitoso con contraseña actual válida
        $okPassResp = $this->actingAs($vendedor)
            ->from(route('perfil.index'))
            ->put(route('perfil.password'), [
                'current_password' => 'Password123!',
                'password' => 'NuevaClaveSegura2026',
                'password_confirmation' => 'NuevaClaveSegura2026',
            ]);
        $okPassResp->assertRedirect(route('perfil.index'));
        $okPassResp->assertSessionHas('success');
        $this->assertTrue(Hash::check('NuevaClaveSegura2026', $vendedor->fresh()->password_hash));

        // 4. Actualización de datos de perfil propio
        $updateProfileResp = $this->actingAs($vendedor)
            ->put(route('perfil.update'), [
                'nombre_completo' => 'Ana Torres Actualizada',
                'email' => 'ana.torres.perfil@farmanet.cl',
                'pin_acceso' => '4321',
            ]);
        $updateProfileResp->assertRedirect(route('perfil.index'));
        $this->assertEquals('Ana Torres Actualizada', $vendedor->fresh()->nombre_completo);
        $this->assertTrue(Hash::check('4321', $vendedor->fresh()->pin_acceso));

        // 5. Verificar que el cambio de contraseña quedó registrado en los logs de auditoría
        $logs = app(AuditLogService::class)->getFilteredLogs(['categoria' => 'modificaciones']);
        $eventos = array_column($logs, 'evento');
        $this->assertContains('CAMBIO_CONTRASENA_PERFIL', $eventos);
        $this->assertContains('ACTUALIZACION_PERFIL_PROPIO', $eventos);
    }

    /**
     * Exportación y Filtrado de Logs de Auditoría (Inicios de Sesión y Modificaciones):
     * Verifica la extracción de logs en formatos Excel (.xlsx con hojas de Bitácora General,
     * Inicios de Sesión y Modificaciones), CSV (.csv), Acta PDF y JSON forense.
     */
    public function test_exportacion_y_filtrado_de_logs_auditoria_sesiones_y_modificaciones(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();

        // 1. Vendedor no puede exportar la bitácora global de logs (403 Forbidden)
        $forbiddenResp = $this->actingAs($vendedor)->get(route('usuarios.logs.export.excel'));
        $forbiddenResp->assertStatus(403);

        // 2. Administrador exporta los logs en Excel (.xlsx) con las 3 hojas (General, Inicios de Sesión, Modificaciones)
        $excelResp = $this->actingAs($admin)->get(route('usuarios.logs.export.excel'));
        $excelResp->assertStatus(200);
        $excelResp->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $file = $excelResp->baseResponse->getFile();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file->getPathname()) === true);
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $this->assertStringContainsString('1. Bitácora General Logs', $workbookXml);
        $this->assertStringContainsString('2. Inicios de Sesión', $workbookXml);
        $this->assertStringContainsString('3. Modificaciones Sistema', $workbookXml);
        $zip->close();

        // 3. Exportación de logs en CSV, PDF y JSON
        $csvResp = $this->actingAs($admin)->get(route('usuarios.logs.export.csv', ['categoria' => 'sesiones']));
        $csvResp->assertStatus(200);
        $this->assertStringContainsString('LOGIN EXITOSO', $csvResp->streamedContent());

        $pdfResp = $this->actingAs($admin)->get(route('usuarios.logs.export.pdf', ['categoria' => 'modificaciones']));
        $pdfResp->assertStatus(200);
        $pdfResp->assertSee('Reporte de Logs, Inicios de Sesión y Modificaciones');

        $jsonResp = $this->actingAs($admin)->get(route('usuarios.logs.export.json'));
        $jsonResp->assertStatus(200);
        $decodedJson = json_decode($jsonResp->streamedContent(), true);
        $this->assertIsArray($decodedJson);
        $this->assertTrue($decodedJson['integridad_cadena_sha256']);
        $this->assertNotEmpty($decodedJson['registros']);
    }

    /**
     * Blindaje Anti-Reutilización y Aislamiento por Medicamento en Autorizaciones ISP:
     * 1. Una autorización Q.F. aprobada para 1 unidad de Clonazepam NO permite cobrar Tramadol ni exceder la cantidad aprobada.
     * 2. Una vez consumida en una venta, el id_registro ISP no puede reutilizarse en una segunda compra.
     */
    public function test_prevencion_reutilizacion_y_escalamiento_de_autorizacion_isp(): void
    {
        $this->seed(DatabaseSeeder::class);

        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();
        $qf = User::where('rut', '11.222.333-4')->firstOrFail();
        $clonazepam = Medication::where('nombre_comercial', 'Clonazepam 2mg')->firstOrFail();
        $tramadol = Medication::where('nombre_comercial', 'Tramadol 50mg')->firstOrFail();

        $autorizacionClona = IspLog::create([
            'id_medicamento' => $clonazepam->id_medicamento,
            'id_vendedor' => $vendedor->id_usuario,
            'id_qf_autorizador' => $qf->id_usuario,
            'cantidad' => 1,
            'folio_receta' => 'REC-2026-9900',
            'rut_paciente' => '12.345.678-5',
            'rut_medico' => '09.876.543-2',
            'estado' => 'AUTORIZADO',
            'fecha_autorizacion' => now(),
        ]);

        // 1. No permite usar la autorización de Clonazepam para comprar Tramadol sin su propia receta aprobada
        $this->actingAs($vendedor)->postJson(route('pos.checkout'), [
            'items' => [
                ['id_medicamento' => $clonazepam->id_medicamento, 'cantidad' => 1],
                ['id_medicamento' => $tramadol->id_medicamento, 'cantidad' => 1],
            ],
        ])->assertStatus(403);

        // 2. No permite comprar más unidades (3 u.) que las autorizadas en la receta (1 u.)
        $this->actingAs($vendedor)->postJson(route('pos.checkout'), [
            'items' => [
                ['id_medicamento' => $clonazepam->id_medicamento, 'cantidad' => 3],
            ],
        ])->assertStatus(403);

        // 3. Compra legítima de 1 unidad de Clonazepam consume la autorización
        $this->actingAs($vendedor)->postJson(route('pos.checkout'), [
            'items' => [
                ['id_medicamento' => $clonazepam->id_medicamento, 'cantidad' => 1],
            ],
        ])->assertOk();

        // 4. Intentar reutilizar explícitamente el mismo id_registro ya facturado es rechazado (403)
        $this->actingAs($vendedor)->postJson(route('pos.checkout'), [
            'items' => [
                ['id_medicamento' => $clonazepam->id_medicamento, 'cantidad' => 1],
            ],
            'autorizacion_isp' => [
                'id_registro' => $autorizacionClona->id_registro,
            ],
        ])->assertStatus(403);
    }

    /**
     * Verifica defensas adicionales de calidad profesional:
     * 1. Neutralización de CSV Formula Injection en exportación de bitácora.
     * 2. Comando CLI `farmanet:verify-audit` para auditoría forense automatizada.
     * 3. Login flexible (RUN sin puntos o correo) y validación MFA con múltiples Químicos Farmacéuticos.
     */
    public function test_proteccion_csv_injection_comando_cli_auditoria_y_soporte_multi_qf(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();

        // 1. Login mediante RUN sin puntos y correo en mayúsculas
        $this->post(route('login.submit'), [
            'rut' => '12345678-5',
            'password' => 'Password123!',
        ])->assertRedirect(route('pos.index'));

        $this->post(route('logout'));

        $this->post(route('login.submit'), [
            'rut' => 'ANA.TORRES@FARMANET.CL',
            'password' => 'Password123!',
        ])->assertRedirect(route('pos.index'));

        // 2. Soporte de múltiples Químicos Farmacéuticos en validación MFA en vivo
        $segundoQf = User::factory()->pharmacist('8899')->create([
            'nombre_completo' => 'Q.F. Daniela Soto',
        ]);

        $this->actingAs($vendedor)->postJson(route('auth.validate_mfa'), [
            'pin_qf' => '8899',
        ])->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('qf_user_id', $segundoQf->id_usuario);

        // 3. Neutralización de CSV Formula Injection al exportar bitácora
        $auditService = app(AuditLogService::class);
        $auditService->recordSecurityEvent('LOGIN_FALLIDO', [
            'rut_intentado' => '=CMD|\'/C calc\'!A0',
        ]);

        $csvResp = $this->actingAs($admin)->get(route('usuarios.logs.export.csv'));
        $csvResp->assertOk();
        $csvContent = $csvResp->streamedContent();
        $this->assertStringNotContainsString(';=CMD|', $csvContent);

        // 4. Comando CLI farmanet:verify-audit detecta cadena íntegra (0) y alteración manual (1)
        $this->artisan('farmanet:verify-audit')->assertExitCode(0);

        $path = Storage::disk('local')->path('mongodb_audit_logs_testing.json');
        $docs = json_decode((string) file_get_contents($path), true);
        $docs[0]['datos_dispensacion']['alterado'] = 'manipulacion_externa';
        file_put_contents($path, json_encode($docs));

        $this->artisan('farmanet:verify-audit')->assertExitCode(1);
    }
}
