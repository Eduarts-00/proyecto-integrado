<?php

namespace Tests\Feature;

use App\Mail\CustomerOfferMail;
use App\Mail\PasswordResetMail;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\HealthAgreement;
use App\Models\IspLog;
use App\Models\Medication;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\OfficialVademecumSyncService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * ============================================================================
 * PRUEBAS FUNCIONALES: RUT en Carrito POS, Descuentos de Afiliación y Sincronización Oficial
 * ============================================================================
 */
class CustomerLoyaltyAndPosFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Verifica el flujo limpio del Punto de Venta:
     * 1. Con el campo RUT vacío, la venta va sin convenio (particular), pero los productos
     *    afiliados a la farmacia aparecen marcados como ⭐ Afiliado y muestran el ahorro potencial.
     * 2. Al ingresar un RUT afiliado (o inscribir al cliente desde el carrito), se aplica el
     *    descuento de afiliado/convenio y prellena su correo en el comprobante.
     * 3. Al vaciar el campo RUT, vuelve de inmediato a tarifa particular sin convenio.
     */
    public function test_pos_cart_rut_field_defaults_to_no_agreement_shows_affiliated_discounts_and_verifies_rut(): void
    {
        $this->seed();

        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();
        $paracetamol = Medication::where('codigo_barras', '780000100104')->firstOrFail(); // $2.490 (20% dcto. Afiliado)
        $carolina = Customer::where('rut', '17.456.820-0')->firstOrFail();

        // 1. Agregar 2 cajas de Paracetamol con RUT vacío -> sin ventanas intrusivas, marca ⭐ Afiliado y muestra ahorro potencial ($996)
        $this->actingAs($vendedor)
            ->post(route('pos.add'), ['id_medicamento' => $paracetamol->id_medicamento, 'cantidad' => 2])
            ->assertRedirect(route('pos.index'));

        $this->actingAs($vendedor)
            ->get(route('pos.index'))
            ->assertOk()
            ->assertSee('id="pos-cart-rut-input"', false)
            ->assertSee('Afiliado -20%')
            ->assertSee('Descuento Afiliado disponible')
            ->assertSee('$996');

        // 2. Ingresar RUT inválido (Módulo 11) -> rechazado con mensaje de error sin aplicar descuento
        $this->actingAs($vendedor)
            ->post(route('pos.rut'), ['rut' => '12.345.678-0'])
            ->assertRedirect(route('pos.index'))
            ->assertSessionHas('error');

        // 3. Ingresar RUT afiliado (Carolina Méndez) -> verifica y aplica el 20% de descuento de afiliación
        $this->actingAs($vendedor)
            ->post(route('pos.rut'), ['rut' => '17456820-0'])
            ->assertRedirect(route('pos.index'))
            ->assertSessionHas('success');

        $this->assertSame($carolina->id_cliente, session('pos_cliente_id'));

        // 4. Dejar el campo RUT vacío -> vuelve instantáneamente a Sin Convenio
        $this->actingAs($vendedor)
            ->post(route('pos.rut'), ['rut' => ''])
            ->assertRedirect(route('pos.index'));

        $this->assertNull(session('pos_cliente_id'));
        $this->assertNull(session('pos_convenio_id'));

        // 5. Volver a verificar a Carolina y cobrar la boleta -> aplica descuento ($996) y vincula comprobante
        $this->actingAs($vendedor)->post(route('pos.rut'), ['rut' => $carolina->rut]);

        $checkout = $this->actingAs($vendedor)
            ->postJson(route('pos.checkout'))
            ->assertOk();

        $venta = Sale::findOrFail($checkout->json('venta.id_venta'));
        $this->assertSame($carolina->id_cliente, $venta->id_cliente);
        $this->assertEquals(996, $venta->descuento_total);
        $this->assertEquals((2 * 2490) - 996, $venta->total);

        $this->actingAs($vendedor)
            ->get($venta->urlComprobante())
            ->assertOk()
            ->assertSee('Carolina Méndez Rojas')
            ->assertSee('value="carolina.mendez@cliente.test"', false);
    }

    /**
     * Verifica que el Administrador pueda agregar/quitar productos con descuento de afiliación
     * y sincronizar en tiempo real los convenios institucionales con la API oficial datos.gob.cl (MINSAL/ISP).
     */
    public function test_admin_can_add_remove_affiliated_products_and_sync_official_convenios_in_real_time(): void
    {
        $this->seed();

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();
        $club = HealthAgreement::afiliacionFarmacia();
        $this->assertNotNull($club);

        $losartan = Medication::where('codigo_barras', '780000100107')->firstOrFail();
        $shampoo = Medication::where('codigo_barras', '2000000000015')->firstOrFail();
        $paracetamol = Medication::where('codigo_barras', '780000100104')->firstOrFail();

        // 1. Vendedor no puede modificar productos con descuento ni sincronizar convenios oficiales (403)
        $this->actingAs($vendedor)
            ->post(route('convenios.sync_official'))
            ->assertStatus(403);

        // 2. Administrador configura exactamente qué productos tienen descuento de afiliación (quitando Paracetamol y dejando Losartán al 25% + Shampoo al 15%)
        $this->actingAs($admin)
            ->put(route('convenios.update', $club->id_convenio), [
                'nombre_convenio' => $club->nombre_convenio,
                'porcentaje_descuento' => 15,
                'aplica_todo_catalogo' => '0',
                'medicamentos_ids' => [$losartan->id_medicamento, $shampoo->id_medicamento],
                'porcentajes_especificos' => [
                    $losartan->id_medicamento => 25,
                ],
                'activo' => '1',
            ])
            ->assertRedirect(route('convenios.index'));

        $clubActualizado = HealthAgreement::afiliacionFarmacia();
        $this->assertFalse($clubActualizado->cubreMedicamento($paracetamol));
        $this->assertSame(25.0, $clubActualizado->obtenerPorcentajeParaMedicamento($losartan));
        $this->assertSame(15.0, $clubActualizado->obtenerPorcentajeParaMedicamento($shampoo));

        // 3. Sincronización en tiempo real contra datos.gob.cl (MINSAL/ISP Decreto N° 500) actualiza convenios institucionales sin pisar la selección propia del Club
        $fakeRecords = array_map(fn (string $p) => ['Principios activos en exigencia' => $p], [
            'Losartán', 'Atorvastatina', 'Metformina', 'Omeprazol', 'Amoxicilina',
            'Azitromicina', 'Ibuprofeno', 'Paracetamol', 'Clonazepam', 'Lorazepam',
            'Enalapril', 'Valsartán',
        ]);

        Http::fake([
            OfficialVademecumSyncService::DATOS_GOB_ENDPOINT.'*' => Http::response([
                'success' => true,
                'result' => ['records' => $fakeRecords],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->post(route('convenios.sync_official'))
            ->assertRedirect(route('convenios.index'))
            ->assertSessionHas('success');

        $fonasaB = HealthAgreement::where('nombre_convenio', 'Fonasa B')->firstOrFail();
        $ges = HealthAgreement::where('nombre_convenio', 'GES / AUGE')->firstOrFail();

        $this->assertNotNull($fonasaB->ultima_sincronizacion_at);
        $this->assertStringContainsString('API Gob.cl', (string) $fonasaB->fuente_datos);
        $this->assertTrue($ges->cubreMedicamento($losartan));
        $this->assertFalse($ges->cubreMedicamento($paracetamol));

        // La configuración comercial del Club FarmaNet permanece intacta
        $this->assertSame(25.0, HealthAgreement::afiliacionFarmacia()->obtenerPorcentajeParaMedicamento($losartan));

        $eventos = array_column(app(AuditLogService::class)->getLogs(), 'evento');
        $this->assertContains('SINCRONIZACION_OFICIAL_CONVENIOS', $eventos);
    }

    /**
     * Verifica el cumplimiento de Protección de Datos (Opt-in Ley 19.628 / Ley 21.719), inscripción en POS y RBAC en Clientes.
     */
    public function test_customer_module_enforces_rbac_and_sends_offers_only_to_opt_in_subscribers(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();
        $bodeguero = User::where('rut', '15.432.876-5')->firstOrFail();
        $rodrigoSinOptIn = Customer::where('rut', '14.782.361-4')->firstOrFail();

        // 1. Bodeguero bloqueado por mínimo privilegio RBAC
        $this->actingAs($bodeguero)->get(route('clientes.index'))->assertStatus(403);

        // 2. Vendedor puede afiliar un cliente directamente desde el carrito POS con consentimiento Opt-in
        $this->actingAs($vendedor)
            ->post(route('pos.enroll'), [
                'rut' => '9.876.543-2',
                'nombre_completo' => 'Tomás Arancibia Soto',
                'email' => 'tomas.arancibia@cliente.test',
                'acepta_ofertas' => '1',
            ])
            ->assertRedirect(route('pos.index'));

        $tomas = Customer::where('rut', '9.876.543-2')->firstOrFail();
        $this->assertTrue($tomas->acepta_ofertas);
        $this->assertNotNull($tomas->fecha_consentimiento);
        $this->assertSame($tomas->id_cliente, session('pos_cliente_id'));

        // 3. Vendedor bloqueado para enviar campañas o suspender clientes (403)
        $this->actingAs($vendedor)
            ->post(route('clientes.offers.send'), [
                'titulo_oferta' => 'Intento no autorizado',
                'detalle_oferta' => 'Descripción de prueba bloqueada por RBAC',
            ])
            ->assertStatus(403);

        $this->actingAs($vendedor)
            ->patch(route('clientes.toggle_status', $tomas->id_cliente))
            ->assertStatus(403);

        // 4. Administrador despacha campaña de ofertas -> llega SOLO a clientes con Opt-in activo
        $this->actingAs($admin)
            ->post(route('clientes.offers.send'), [
                'titulo_oferta' => 'Especial Invierno Club FarmaNet',
                'detalle_oferta' => 'Obtén 2x1 en dermocosmética y descuento preferente presentando tu RUT en caja.',
                'vigencia_texto' => 'Válido hasta el domingo',
            ])
            ->assertRedirect(route('clientes.index'))
            ->assertSessionHas('success');

        Mail::assertSent(CustomerOfferMail::class, fn (CustomerOfferMail $mail) => $mail->hasTo('tomas.arancibia@cliente.test'));
        Mail::assertSent(CustomerOfferMail::class, fn (CustomerOfferMail $mail) => $mail->hasTo('carolina.mendez@cliente.test'));
        Mail::assertNotSent(CustomerOfferMail::class, fn (CustomerOfferMail $mail) => $mail->hasTo((string) $rodrigoSinOptIn->email));
    }

    /**
     * Verifica integralmente que no se puedan duplicar nombres de convenios, productos del catálogo,
     * códigos de lote por ubicación, correos/RUTs de clientes, correos de funcionarios ni folios de receta ISP.
     */
    public function test_system_prevents_duplicate_records_across_agreements_catalog_batches_customers_users_and_isp(): void
    {
        $this->seed();

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $qf = User::where('rut', '11.222.333-4')->firstOrFail();
        $bodeguero = User::where('rut', '15.432.876-5')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();

        // 1. Convenios: bloquea crear "fonasa a" o renombrar otro convenio a "Fonasa B" (insensible a mayúsculas y espacios extra)
        $conveniosAntes = HealthAgreement::count();
        $this->actingAs($admin)
            ->from(route('convenios.index'))
            ->post(route('convenios.store'), [
                'nombre_convenio' => '  fonasa   a ',
                'porcentaje_descuento' => 35,
            ])
            ->assertRedirect(route('convenios.index'))
            ->assertSessionHasErrors('nombre_convenio');
        $this->assertSame($conveniosAntes, HealthAgreement::count());

        $cruzBlanca = HealthAgreement::where('nombre_convenio', 'Isapre Cruz Blanca')->firstOrFail();
        $this->actingAs($admin)
            ->from(route('convenios.index'))
            ->put(route('convenios.update', $cruzBlanca->id_convenio), [
                'nombre_convenio' => 'FONASA B',
                'porcentaje_descuento' => 30,
                'activo' => '1',
            ])
            ->assertRedirect(route('convenios.index'))
            ->assertSessionHasErrors('nombre_convenio');
        $this->assertSame('Isapre Cruz Blanca', $cruzBlanca->fresh()->nombre_convenio);

        // 2. Catálogo de Productos: bloquea crear otro producto con el mismo nombre comercial aunque tenga otro EAN
        $medsAntes = Medication::count();
        $this->actingAs($qf)
            ->from(route('inventario.index', ['ubicacion' => 'CATALOGO']))
            ->post(route('inventario.medications.store'), [
                'codigo_barras' => '780999888777',
                'nombre_comercial' => '  paracetamol   500mg ',
                'principio_activo' => 'Paracetamol',
                'laboratorio' => 'Mintlab',
                'precio_unitario' => 2990,
                'condicion_receta' => 'venta_libre',
            ])
            ->assertRedirect(route('inventario.index', ['ubicacion' => 'CATALOGO']))
            ->assertSessionHasErrors('nombre_comercial');
        $this->assertSame($medsAntes, Medication::count());

        // 3. Lotes / Remesas: bloquea registrar el mismo código de lote en la misma ubicación o asignarlo a otro producto
        $paracetamol = Medication::where('codigo_barras', '780000100104')->firstOrFail();
        $omeprazol = Medication::where('codigo_barras', '780000100102')->firstOrFail();
        $lotesAntes = Batch::count();

        $this->actingAs($bodeguero)
            ->from(route('inventario.index'))
            ->post(route('inventario.register'), [
                'id_medicamento' => $paracetamol->id_medicamento,
                'lote_codigo' => 'lot-2025-204',
                'ubicacion' => 'BODEGA',
                'cantidad' => 50,
                'fecha_vencimiento' => now()->addMonths(8)->toDateString(),
            ])
            ->assertRedirect(route('inventario.index'))
            ->assertSessionHas('error');

        $this->actingAs($bodeguero)
            ->from(route('inventario.index'))
            ->post(route('inventario.register'), [
                'id_medicamento' => $omeprazol->id_medicamento,
                'lote_codigo' => 'LOT-2025-204',
                'ubicacion' => 'VITRINA',
                'cantidad' => 25,
                'fecha_vencimiento' => now()->addMonths(8)->toDateString(),
            ])
            ->assertRedirect(route('inventario.index'))
            ->assertSessionHas('error');
        $this->assertSame($lotesAntes, Batch::count());

        // 4. Clientes: bloquea correo duplicado y evita sobrescribir un RUT ya afiliado desde el formulario de alta POS
        $clientesAntes = Customer::count();
        $this->actingAs($vendedor)
            ->from(route('clientes.index'))
            ->post(route('clientes.store'), [
                'rut' => '9.876.543-2',
                'nombre_completo' => 'Cliente Correo Repetido',
                'email' => 'CAROLINA.MENDEZ@CLIENTE.TEST',
            ])
            ->assertRedirect(route('clientes.index'))
            ->assertSessionHas('error');
        $this->assertSame($clientesAntes, Customer::count());

        $this->actingAs($vendedor)
            ->post(route('pos.enroll'), [
                'rut' => '17.456.820-0',
                'nombre_completo' => 'Intento Sobrescribir Nombre',
            ])
            ->assertRedirect(route('pos.index'))
            ->assertSessionHas('error');
        $this->assertSame('Carolina Méndez Rojas', Customer::where('rut', '17.456.820-0')->value('nombre_completo'));

        // 5. Usuarios: bloquea correo repetido incluso enviado en mayúsculas
        $rolVendedorId = Role::where('codigo_rol', 'vendedor')->value('id_rol');
        $this->actingAs($admin)
            ->from(route('usuarios.index'))
            ->post(route('usuarios.store'), [
                'rut' => '9.876.543-2',
                'nombre_completo' => 'Funcionario Correo Duplicado',
                'email' => 'ANA.TORRES@FARMANET.CL',
                'id_rol' => $rolVendedorId,
            ])
            ->assertRedirect(route('usuarios.index'))
            ->assertSessionHasErrors('email');

        // 6. Libro Control ISP: bloquea enviar dos veces el mismo folio de receta retenida a la bandeja Q.F.
        $clonazepam = Medication::where('nombre_comercial', 'Clonazepam 2mg')->firstOrFail();
        $ispAntes = IspLog::count();
        $this->actingAs($vendedor)
            ->from(route('pos.index'))
            ->post(route('pos.request_isp'), [
                'id_medicamento' => $clonazepam->id_medicamento,
                'rut_paciente' => '17.456.820-0',
                'rut_medico' => '9.876.543-2',
                'folio_receta' => 'rec-2026-8841',
            ])
            ->assertRedirect(route('pos.index'))
            ->assertSessionHas('error');
        $this->assertSame($ispAntes, IspLog::count());
    }

    /**
     * Verifica el Dashboard interactivo mejorado: filtros globales combinados, payload analítico
     * multidimensional, descarga binaria directa en PDF (.pdf) y exportación modular en Excel (.xlsx).
     */
    public function test_dashboard_supports_interactive_filters_direct_pdf_download_and_custom_excel_modules(): void
    {
        $this->seed();

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();

        // 1. Dashboard filtrado por Este Mes, vendedor y ventas con convenio entrega el JSON analítico interactivo
        $dashResponse = $this->actingAs($admin)
            ->get(route('dashboard.index', [
                'periodo' => 'mes',
                'id_usuario' => $vendedor->id_usuario,
                'convenio' => 'con_convenio',
            ]))
            ->assertOk()
            ->assertSee('id="dashboard-analytics-json"', false)
            ->assertSee('Crear Mi Propio Gráfico')
            ->assertSee('Este Mes')
            ->assertSee('PDF Directo (.pdf)')
            ->assertSee('Clientes Afiliados')
            ->assertDontSee('Plantilla Rápida');

        preg_match('/<script id="dashboard-analytics-json" type="application\/json">(.*?)<\/script>/s', $dashResponse->getContent(), $matches);
        $this->assertNotEmpty($matches[1] ?? '');
        $payload = json_decode($matches[1], true);
        $this->assertIsArray($payload);
        $this->assertArrayHasKey('7d', $payload['series']);
        $this->assertArrayHasKey('14d', $payload['series']);
        $this->assertArrayHasKey('30d', $payload['series']);
        $this->assertArrayHasKey('horas', $payload['series']);
        $this->assertArrayHasKey('productos', $payload['dimensions']);
        $this->assertArrayHasKey('categorias', $payload['dimensions']);
        $this->assertArrayHasKey('laboratorios', $payload['dimensions']);
        $this->assertArrayHasKey('vendedores', $payload['dimensions']);
        $this->assertArrayHasKey('convenios', $payload['dimensions']);
        $this->assertArrayHasKey('estado_fefo', $payload['dimensions']);
        $this->assertArrayHasKey('kpis', $payload);
        $this->assertArrayHasKey('producto_lider', $payload['kpis']);
        $this->assertArrayHasKey('nota_libre', $payload['kpis']);

        // 2. Descarga binaria directa en PDF (?descargar=1) con módulos seleccionados
        $pdfResponse = $this->actingAs($admin)
            ->get(route('dashboard.export.pdf', [
                'descargar' => 1,
                'periodo' => '30dias',
                'secciones' => ['ventas', 'clientes'],
            ]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());
        $this->assertStringContainsString('.pdf', (string) $pdfResponse->headers->get('Content-Disposition'));

        // 3. Exportación modular en Excel (.xlsx) incluye únicamente las hojas seleccionadas por el administrador
        $excelResponse = $this->actingAs($admin)
            ->get(route('dashboard.export.excel', [
                'periodo' => 'todo',
                'secciones' => ['ventas', 'clientes'],
            ]))
            ->assertOk();

        $filePath = $excelResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($filePath) === true);
        $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
        $zip->close();

        $this->assertStringContainsString('1. Ventas y Boletas', $workbookXml);
        $this->assertStringContainsString('6. Clientes Afiliados', $workbookXml);
        $this->assertStringNotContainsString('3. Libro Control ISP', $workbookXml);
    }

    /**
     * Verifica el Asistente de Recuperación de Acceso en 3 Pasos:
     * 1. Validación cruzada obligatoria de RUT + Correo Institucional activo.
     * 2. Verificación inmediata con PIN personal de 4 dígitos (bloqueando PINs erróneos).
     * 3. Verificación por código OTP de 6 dígitos / enlace cifrado Bcrypt de un solo uso.
     * 4. Solicitud formal a Administración con alerta en vivo y preservación de SoD.
     */
    public function test_forgot_password_flow_uses_hashed_single_use_tokens_and_admin_can_assign_temp_reset(): void
    {
        $this->seed();
        Mail::fake();

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();
        $qf = User::where('rut', '11.222.333-4')->firstOrFail();

        // 1. Login expone "¿Olvidaste tu contraseña?" y Paso 1 exige coincidencia exacta RUT + Correo
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('¿Olvidaste tu contraseña?');

        $this->from(route('password.request'))
            ->post(route('password.identify'), [
                'rut' => $vendedor->rut,
                'email' => 'otro.correo@farmanet.cl',
            ])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('rut');

        // Identificación válida avanza al Paso 2 del asistente (sin exponer recuperación por PIN de 4 dígitos)
        $this->post(route('password.identify'), [
            'rut' => '12345678-5',
            'email' => $vendedor->email,
        ])->assertRedirect(route('password.request'));

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Código al Correo')
            ->assertSee('Solicitar a Admin')
            ->assertDontSee('PIN Personal');

        // 2. Método A (Código OTP de 6 dígitos por correo + hashes Bcrypt en BD)
        $this->from(route('password.request'))
            ->post(route('password.email'))
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status');

        $capturedOtp = '';
        $capturedResetUrl = '';
        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($vendedor, &$capturedOtp, &$capturedResetUrl) {
            $capturedOtp = $mail->otpCode;
            $capturedResetUrl = $mail->resetUrl;

            return $mail->hasTo($vendedor->email);
        });
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $capturedOtp);

        $dbTokenRow = DB::table('password_reset_tokens')->where('email', strtolower($vendedor->email))->first();
        $this->assertNotNull($dbTokenRow);
        $this->assertStringNotContainsString($capturedOtp, $dbTokenRow->token);
        [$otpHash, $urlHash] = explode('|', $dbTokenRow->token);
        $this->assertTrue(Hash::check($capturedOtp, $otpHash));

        $plainToken = basename((string) parse_url($capturedResetUrl, PHP_URL_PATH));
        $this->assertTrue(Hash::check($plainToken, $urlHash));

        // Rechaza código OTP incorrecto y aprueba con el código real de 6 dígitos -> avanza al Paso 3
        $this->from(route('password.request'))
            ->post(route('password.verify_code'), ['codigo_otp' => ($capturedOtp === '000000' ? '111111' : '000000')])
            ->assertSessionHasErrors('codigo_otp');

        $this->post(route('password.verify_code'), ['codigo_otp' => $capturedOtp])
            ->assertRedirect(route('password.request'));

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Crea tu nueva contraseña');

        $this->post(route('password.update'), [
            'password' => 'ClavePorOtp2026',
            'password_confirmation' => 'ClavePorOtp2026',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => strtolower($vendedor->email)]);
        $this->assertTrue(Hash::check('ClavePorOtp2026', $vendedor->fresh()->password_hash));

        // 3. Método B (Solicitud formal al Administrador + notificación en vivo + preservación SoD del PIN Q.F.)
        $this->post(route('password.identify'), [
            'rut' => $qf->rut,
            'email' => $qf->email,
        ]);
        $this->from(route('password.request'))
            ->post(route('password.request_admin'), ['motivo_solicitud' => 'Olvido de clave y PIN en turno'])
            ->assertRedirect(route('password.request'));

        $this->assertNotNull($qf->fresh()->solicitud_clave_at);

        // El Administrador ve la notificación activa en la barra superior y en Usuarios
        $this->actingAs($admin)
            ->get(route('usuarios.index'))
            ->assertOk()
            ->assertSee('Solicitud(es) de Clave')
            ->assertSee('Aprobar y Habilitar Acceso');

        // Vendedor bloqueado por RBAC (403)
        $this->actingAs($vendedor)
            ->post(route('usuarios.reset_password', $qf->id_usuario))
            ->assertStatus(403);

        // Administrador aprueba solicitud: limpia el ticket, asigna clave temporal obligatoria y respeta el PIN sanitario Q.F.
        $pinQfOriginal = $qf->pin_qf;
        $this->actingAs($admin)
            ->post(route('usuarios.reset_password', $qf->id_usuario))
            ->assertRedirect(route('usuarios.index'))
            ->assertSessionHas('success');

        $qfActualizado = $qf->fresh();
        $this->assertNull($qfActualizado->solicitud_clave_at);
        $this->assertTrue($qfActualizado->requiere_cambio_clave);
        $this->assertSame($pinQfOriginal, $qfActualizado->pin_qf);
    }
}
