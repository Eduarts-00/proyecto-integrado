<?php

namespace Tests\Feature;

use App\Mail\ReceiptMail;
use App\Models\Batch;
use App\Models\HealthAgreement;
use App\Models\Medication;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\AuditLogService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

/**
 * ============================================================================
 * PRUEBAS FUNCIONALES: Comprobantes (Boletas/Facturas), Cuidado Personal y HTTPS
 * ============================================================================
 */
class ReceiptsAndCareTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_issues_an_invoice_and_sends_the_administrative_copy(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 12:00:00', 'America/Santiago'));
        $this->seed();
        $seller = User::where('email', 'ana.torres@farmanet.cl')->firstOrFail();
        $shampoo = Medication::where('codigo_barras', '2000000000015')->firstOrFail();
        $agreement = HealthAgreement::where('nombre_convenio', 'Fonasa D')->firstOrFail();
        $agreement->update(['aplica_todo_catalogo' => true]);

        $productWithoutPhoto = new Medication(['codigo_barras' => 'SIN-FOTO-01']);
        $this->assertNull($productWithoutPhoto->imagen_catalogo);

        $this->actingAs($seller)->get(route('pos.index', ['tipo' => 'cuidado', 'categoria' => 'Shampoo']))
            ->assertOk()
            ->assertSee('Ampliar foto de Shampoo Familand Manzanilla 750 ml')
            ->assertSee('catalogo/fotos/2000000000015.webp')
            ->assertDontSee('Ampliar foto de Paracetamol 500mg');

        $this->post(route('pos.add'), ['codigo_barras' => $shampoo->codigo_barras, 'cantidad' => 2])->assertRedirect();

        Mail::fake();
        $administrator = 'archivo@example.test';
        config(['mail.default' => 'smtp', 'mail.invoice_recipient' => $administrator]);
        $this->get(route('pos.index'))->assertOk()->assertSee('Boleta interna')->assertSee('Factura interna');
        $this->postJson(route('pos.checkout'), ['tipo_documento' => 'FACTURA'])
            ->assertUnprocessable()->assertJsonValidationErrors('receptor');

        $payload = [
            'tipo_documento' => 'FACTURA',
            'id_convenio' => $agreement->id_convenio,
            'receptor' => [
                'rut' => '12.345.678-5',
                'razon_social' => 'Comercio de prueba',
                'giro' => 'Venta minorista',
                'direccion' => 'Calle Prueba 20',
                'comuna' => 'Santiago',
            ],
        ];
        $incorrecto = $payload;
        $incorrecto['receptor']['rut'] = '12.345.678-1';
        $this->postJson(route('pos.checkout'), $incorrecto)
            ->assertUnprocessable()->assertJsonValidationErrors('receptor.rut');
        Mail::assertNothingSent();

        $result = $this->postJson(route('pos.checkout'), $payload)
            ->assertOk()->assertJsonMissingPath('venta.receptor_documento');
        $sale = Sale::findOrFail($result->json('venta.id_venta'));
        $result->assertJsonPath('comprobante_url', $sale->urlComprobante())
            ->assertJsonPath('venta.estado_envio_factura', 'ENVIADA');
        $this->assertSame('FACTURA', $sale->tipo_documento);
        $this->assertSame('ENVIADA', $sale->estado_envio_factura);
        $this->assertSame(0.0, $sale->descuento_total);
        $this->assertSame($shampoo->nombre_comercial, $sale->detalles()->sole()->nombre_producto);
        Mail::assertSentCount(1);
        Mail::assertSent(ReceiptMail::class, fn (ReceiptMail $message) => $message->hasTo($administrator)
            && str_contains($message->render(), 'Estimada administración')
            && $message->attachments()[0]->as === $sale->folio_documento.'.pdf'
            && $message->attachments()[0]->mime === 'application/pdf'
        );
        $this->assertStringNotContainsString('Comercio de prueba', DB::table('ventas')->where('id_venta', $sale->getKey())->value('receptor_documento'));

        $this->get($sale->urlComprobante(58))
            ->assertOk()
            ->assertSee('Factura interna '.$sale->folio_documento)
            ->assertSee('Código de barras '.$sale->folio_documento)
            ->assertSee('Comercio de prueba')
            ->assertSee('Correo del cliente')
            ->assertSee('Factura enviada al correo del administrador.')
            ->assertHeader('Cache-Control', 'no-store, private');

        $filters = ['folio' => $sale->folio_documento, 'documento' => 'FACTURA'];
        $this->get(route('comprobantes.index', $filters))->assertOk()->assertSee($sale->folio_documento);
        $export = $this->get(route('comprobantes.export', $filters))->assertOk();
        $file = $export->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        try {
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('Comercio de prueba', $sheet);
            $this->assertStringContainsString($sale->folio_documento, $sheet);
        } finally {
            $zip->close();
            unlink($file);
        }

        $pharmacist = User::where('email', 'carlos.vega@farmanet.cl')->firstOrFail();
        $this->actingAs($pharmacist)->get($sale->urlComprobante())->assertRedirect(route('login'));
        $this->get(route('comprobantes.index', ['documento' => 'FACTURA']))->assertOk()->assertDontSee($sale->folio_documento);
    }

    public function test_checkout_sends_the_receipt_pdf_to_administration(): void
    {
        $this->seed();
        $seller = User::where('email', 'ana.torres@farmanet.cl')->firstOrFail();
        $product = Medication::where('codigo_barras', '2000000000015')->firstOrFail();
        $administrator = 'archivo@example.test';
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.invoice_recipient' => $administrator]);

        $response = $this->actingAs($seller)->postJson(route('pos.checkout'), [
            'items' => [['id_medicamento' => $product->getKey(), 'cantidad' => 1]],
        ])->assertOk()
            ->assertJsonPath('venta.tipo_documento', 'BOLETA')
            ->assertJsonPath('venta.estado_envio_factura', 'ENVIADA');

        $sale = Sale::findOrFail($response->json('venta.id_venta'));
        $this->assertSame('ENVIADA', $sale->estado_envio_factura);
        $this->get($sale->urlComprobante())->assertOk()
            ->assertSee('Boleta enviada al correo del administrador.')
            ->assertDontSee('Reintentar envío al administrador');

        Mail::assertSentCount(1);
        Mail::assertSent(ReceiptMail::class, fn (ReceiptMail $message) => $message->hasTo($administrator)
            && $message->envelope()->subject === "Copia de boleta interna {$sale->folio_documento} · FarmaNet Pro"
            && str_contains($message->render(), "Adjuntamos la boleta interna {$sale->folio_documento}")
            && $message->attachments()[0]->as === $sale->folio_documento.'.pdf'
            && $message->attachments()[0]->mime === 'application/pdf'
        );
    }

    #[DataProvider('administrativeCopyDocumentTypes')]
    public function test_administrative_copy_can_be_retried_without_charging_again_or_sending_duplicates(string $documentType): void
    {
        $this->seed();
        $seller = User::where('email', 'ana.torres@farmanet.cl')->firstOrFail();
        $other = User::where('email', 'carlos.vega@farmanet.cl')->firstOrFail();
        $product = Medication::where('codigo_barras', '2000000000015')->firstOrFail();
        $administrator = 'archivo@example.test';
        Mail::fake();
        config(['mail.default' => 'log', 'mail.invoice_recipient' => $administrator]);

        $response = $this->actingAs($seller)->postJson(route('pos.checkout'), [
            'tipo_documento' => $documentType,
            'items' => [['id_medicamento' => $product->getKey(), 'cantidad' => 1]],
            'receptor' => [
                'rut' => '12.345.678-5',
                'razon_social' => 'Comercio de prueba',
                'giro' => 'Venta minorista',
                'direccion' => 'Calle Prueba 20',
                'comuna' => 'Santiago',
            ],
        ])->assertOk()
            ->assertJsonPath('venta.tipo_documento', $documentType)
            ->assertJsonPath('venta.estado_envio_factura', 'PENDIENTE');
        $sale = Sale::findOrFail($response->json('venta.id_venta'));
        $this->assertSame('COMPLETADA', $sale->estado);
        $this->get($sale->urlComprobante())->assertOk()->assertSee('Reintentar envío al administrador');
        Mail::assertNothingSent();

        $retry = URL::signedRoute('comprobantes.factura.email', ['venta' => $sale, 'papel' => 58]);
        config(['mail.default' => 'smtp']);
        $this->actingAs($other)->postJson($retry)->assertNotFound();
        $this->actingAs($seller)->post(route('comprobantes.factura.email', $sale))->assertForbidden();
        $count = Sale::count();
        $this->post($retry, ['email' => 'otro@example.test'])->assertRedirect($sale->urlComprobante(58));
        $this->post($retry)->assertRedirect($sale->urlComprobante(58));
        $this->assertSame($count, Sale::count());
        $this->assertSame('ENVIADA', $sale->fresh()->estado_envio_factura);
        Mail::assertSent(ReceiptMail::class, fn (ReceiptMail $message) => $message->hasTo($administrator));
        Mail::assertSentCount(1);
    }

    public static function administrativeCopyDocumentTypes(): array
    {
        return ['boleta' => ['BOLETA'], 'factura' => ['FACTURA']];
    }

    public function test_beauty_promotion_applies_by_chilean_weekday_and_respects_stock_and_roles(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-28 14:00:00', 'America/Santiago'));
        $this->seed();
        $seller = User::where('email', 'ana.torres@farmanet.cl')->firstOrFail();
        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $shampoo = Medication::where('codigo_barras', '2000000000015')->firstOrFail();
        $medicine = Medication::where('codigo_barras', '780000100104')->firstOrFail();
        $originalLot = Batch::where('id_medicamento', $shampoo->getKey())->where('ubicacion', 'VITRINA')->sole();
        $originalLot->update(['cantidad' => 1]);
        $secondLot = $originalLot->replicate();
        $secondLot->lote_codigo = 'PROMO-QA';
        $secondLot->cantidad = 9;
        $secondLot->save();

        $this->actingAs($seller)->get(route('promociones.edit'))->assertForbidden();
        $this->get(route('pos.index', ['tipo' => 'cuidado']))->assertOk()->assertSee('Oferta de hoy · 2x1 en belleza');
        $this->post(route('pos.add'), ['codigo_barras' => $shampoo->codigo_barras, 'cantidad' => 3])->assertRedirect();
        $this->get(route('pos.index'))->assertOk()->assertSee('2x1 aplicado');

        $checkout = $this->postJson(route('pos.checkout'), ['items' => [
            ['id_medicamento' => $shampoo->getKey(), 'cantidad' => 1],
            ['id_medicamento' => $shampoo->getKey(), 'cantidad' => 2],
            ['id_medicamento' => $medicine->getKey(), 'cantidad' => 2],
        ]])->assertOk();

        $sale = Sale::findOrFail($checkout->json('venta.id_venta'));
        $this->assertSame($shampoo->precio_unitario, $sale->descuento_total);
        $this->assertSame(2 * ($shampoo->precio_unitario + $medicine->precio_unitario), $sale->total);
        $this->assertCount(2, $sale->detalles->where('id_medicamento', $shampoo->getKey()));
        $this->assertEquals($sale->total, $sale->detalles->sum('subtotal_linea'));
        $this->assertSame(7, (int) $shampoo->fresh()->stock_vitrina);

        $this->actingAs($admin)->put(route('promociones.update'), ['activa' => '1', 'dias' => ['1']])
            ->assertRedirect(route('promociones.edit'));
        $this->actingAs($seller)->get(route('pos.index'))->assertOk()->assertDontSee('Oferta de hoy');
        $this->postJson(route('pos.checkout'), ['items' => [
            ['id_medicamento' => $shampoo->getKey(), 'cantidad' => 2],
        ]])->assertOk()->assertJsonPath('venta.descuento_total', 0);
    }

    public function test_receipt_links_reject_changed_folios_even_for_administrators(): void
    {
        $this->seed();
        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        [$original, $other] = Sale::orderBy('id_venta')->take(2)->get();
        $originalUrl = $original->urlComprobante();
        $alteredUrl = str_replace(
            "/comprobantes/{$original->getKey()}?",
            "/comprobantes/{$other->getKey()}?",
            $originalUrl
        );

        $this->actingAs($admin);
        $this->get($originalUrl)->assertOk()->assertSee($original->folio_documento);
        $this->get($other->urlComprobante())->assertOk()->assertSee($other->folio_documento);
        $this->get(route('comprobantes.show', $other))->assertForbidden();
        $this->get($alteredUrl)->assertForbidden();
    }

    public function test_receipt_email_requires_a_valid_address_and_an_authorized_signed_request(): void
    {
        $this->seed();
        Mail::fake();
        $sale = Sale::firstOrFail();
        $seller = $sale->usuario;
        $other = User::where('email', 'carlos.vega@farmanet.cl')->firstOrFail();
        $recipient = 'cliente.prueba@gmail.com';
        $sendUrl = URL::signedRoute('comprobantes.email', ['venta' => $sale, 'papel' => 58]);

        config(['mail.default' => 'log']);
        $this->actingAs($seller)->get($sale->urlComprobante())->assertOk()
            ->assertSee('Correo del cliente')->assertSee('Enviar boleta')
            ->assertSee('El envío por correo requiere configurar un remitente.');
        $this->post($sendUrl, ['email' => $recipient])->assertSessionHas('receipt_email_error');
        Mail::assertNothingSent();

        config(['mail.default' => 'smtp']);
        $this->get($sale->urlComprobante(58))->assertOk()
            ->assertSee('Correo del cliente')->assertSee($sendUrl);
        $this->actingAs($other)->postJson($sendUrl, ['email' => $recipient])->assertNotFound();
        $this->actingAs($seller)->post(route('comprobantes.email', $sale), ['email' => $recipient])->assertForbidden();
        $this->post($sendUrl, ['email' => 'incorrecto'])
            ->assertRedirect($sale->urlComprobante(58))->assertSessionHasErrors('email', null, 'receiptEmail');
        Mail::assertNothingSent();

        $this->post($sendUrl, ['email' => $recipient])->assertRedirect($sale->urlComprobante(58))
            ->assertSessionHas('receipt_email_success');

        Mail::assertSent(ReceiptMail::class, fn (ReceiptMail $message) => $message->hasTo($recipient)
            && str_contains($message->render(), $sale->folio_documento)
            && str_contains($message->render(), 'Gracias por su preferencia.')
            && $message->attachments()[0]->as === $sale->folio_documento.'.pdf'
            && $message->attachments()[0]->mime === 'application/pdf'
        );

        $pdfUrl = URL::signedRoute('comprobantes.pdf', ['venta' => $sale]);
        $pdf = $this->get($pdfUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->actingAs($other)->getJson($pdfUrl)->assertNotFound();
    }

    public function test_configured_https_redirect_uses_the_application_host_and_trusts_only_the_configured_proxy(): void
    {
        config(['app.url' => 'https://farmanet.example', 'trustedproxy.proxies' => ['10.10.1.2']]);

        $this->withServerVariables(['REMOTE_ADDR' => '10.10.1.3'])
            ->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('http://otro.example/login?turno=1')
            ->assertStatus(308)
            ->assertRedirect('https://farmanet.example/login?turno=1');

        $this->post('http://otro.example/login', [])->assertBadRequest();

        $this->withServerVariables(['REMOTE_ADDR' => '10.10.1.2'])
            ->get('http://farmanet.example/up')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Verifica que exclusivamente el Administrador pueda subir o cambiar fotografías de productos del catálogo.
     */
    public function test_administrator_can_update_and_remove_catalog_product_image(): void
    {
        $this->seed();

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $vendedor = User::where('rut', '12.345.678-5')->firstOrFail();

        $testMed = Medication::create([
            'codigo_barras' => '9999000099991',
            'nombre_comercial' => 'Producto Test Fotografía',
            'principio_activo' => 'Test Activo',
            'laboratorio' => 'Mintlab',
            'categoria' => 'General',
            'precio_unitario' => 3500,
            'requiere_receta' => false,
            'tipo_controlado' => false,
            'activo' => true,
        ]);

        try {
            $fakeWebp = UploadedFile::fake()->create('foto-nueva.webp', 12, 'image/webp');

            // 1. Vendedor no puede cambiar fotografías (403 Forbidden)
            $this->actingAs($vendedor)
                ->post(route('inventario.medications.update_image', $testMed->id_medicamento), [
                    'imagen_producto' => $fakeWebp,
                ])
                ->assertStatus(403);

            // 2. Administrador sube nueva fotografía exitosamente
            $this->actingAs($admin)
                ->from(route('inventario.index', ['ubicacion' => 'CATALOGO']))
                ->post(route('inventario.medications.update_image', $testMed->id_medicamento), [
                    'imagen_producto' => $fakeWebp,
                ])
                ->assertRedirect(route('inventario.index', ['ubicacion' => 'CATALOGO']))
                ->assertSessionHas('success');

            $this->assertNotNull($testMed->fresh()->imagen_catalogo);
            $this->assertStringContainsString('catalogo/fotos/9999000099991.webp', $testMed->fresh()->imagen_catalogo);

            // 3. Administrador elimina la fotografía del producto
            $this->actingAs($admin)
                ->from(route('inventario.index', ['ubicacion' => 'CATALOGO']))
                ->post(route('inventario.medications.update_image', $testMed->id_medicamento), [
                    'eliminar_imagen' => '1',
                ])
                ->assertRedirect(route('inventario.index', ['ubicacion' => 'CATALOGO']));

            $this->assertNull($testMed->fresh()->imagen_catalogo);
        } finally {
            $testMed->removeCatalogImage();
        }
    }

    /**
     * Verifica la Segregación de Funciones (SoD) entre Administrador y Químico Farmacéutico:
     * 1. El Administrador no puede quitar la restricción de Receta Retenida ISP de un fármaco controlado (403).
     * 2. El Administrador no puede sobrescribir el PIN criptográfico activo del Químico Farmacéutico.
     * 3. Solo el Químico Farmacéutico puede actualizar su propio PIN sanitario desde Mi Perfil.
     * 4. El Administrador no puede degradar su propio rol en sesión.
     */
    public function test_separation_of_duties_prevents_admin_from_bypassing_sanitary_controls(): void
    {
        $this->seed();

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $qf = User::where('rut', '11.222.333-4')->firstOrFail();
        $clonazepam = Medication::where('nombre_comercial', 'Clonazepam 2mg')->firstOrFail();

        // 1. Administrador bloqueado al intentar cambiar Clonazepam de Receta Retenida a Venta Libre (403)
        $this->actingAs($admin)
            ->patch(route('inventario.medications.toggle_prescription', $clonazepam->id_medicamento))
            ->assertStatus(403);
        $this->assertTrue($clonazepam->fresh()->requiere_receta);

        // 2. Administrador bloqueado al intentar sobrescribir el PIN sanitario activo del Q.F.
        $this->actingAs($admin)
            ->from(route('usuarios.index'))
            ->put(route('usuarios.update', $qf->id_usuario), [
                'rut' => $qf->rut,
                'nombre_completo' => $qf->nombre_completo,
                'email' => $qf->email,
                'id_rol' => $qf->id_rol,
                'activo' => 1,
                'pin_qf' => '9999',
            ])
            ->assertRedirect(route('usuarios.index'))
            ->assertSessionHas('error');
        $this->assertTrue(Hash::check('4421', $qf->fresh()->pin_qf));

        // 3. El Químico Farmacéutico sí puede actualizar su propio PIN sanitario desde Mi Perfil validando su contraseña
        $this->actingAs($qf)
            ->from(route('perfil.index'))
            ->put(route('perfil.pin_qf'), [
                'current_password_qf' => 'Password123!',
                'pin_qf' => '5566',
                'pin_qf_confirmation' => '5566',
            ])
            ->assertRedirect(route('perfil.index'))
            ->assertSessionHas('success');
        $this->assertTrue(Hash::check('5566', $qf->fresh()->pin_qf));

        // 4. Administrador bloqueado al intentar quitarse su propio rol de Administrador
        $rolAdminOriginal = $admin->id_rol;
        $this->actingAs($admin)
            ->from(route('usuarios.index'))
            ->put(route('usuarios.update_role', $admin->id_usuario), [
                'id_rol' => 1,
                'activo' => 1,
            ])
            ->assertRedirect(route('usuarios.index'))
            ->assertSessionHas('error');
        $this->assertSame($rolAdminOriginal, $admin->fresh()->id_rol);
    }

    /**
     * Verifica que al crear un nuevo usuario se le asignen automáticamente las claves simples iniciales
     * (farmacia123 y PIN Q.F. 1234), que al ingresar por primera vez le aparezca el cartel obligatorio
     * de actualización y que exija entre 8 y 32 caracteres con al menos 1 mayúscula y 1 número.
     */
    public function test_new_user_receives_automatic_default_credentials_and_must_update_on_first_login(): void
    {
        $this->seed();

        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $rolQf = Role::where('codigo_rol', 'quimico_farmaceutico')->firstOrFail();

        // 1. Administrador crea un nuevo Químico Farmacéutico sin especificar claves manualmente
        $this->actingAs($admin)
            ->post(route('usuarios.store'), [
                'rut' => '16.234.890-6',
                'nombre_completo' => 'Camila Fuentes',
                'email' => 'camila.fuentes@farmanet.cl',
                'id_rol' => $rolQf->id_rol,
                'acceso_rapido' => 1,
            ])
            ->assertRedirect(route('usuarios.index'))
            ->assertSessionHas('success');

        $nuevoQf = User::where('email', 'camila.fuentes@farmanet.cl')->firstOrFail();
        $this->assertTrue(Hash::check('farmacia123', $nuevoQf->password_hash));
        $this->assertTrue(Hash::check('1234', $nuevoQf->pin_qf));
        $this->assertTrue(Hash::check('1234', $nuevoQf->pin_acceso));
        $this->assertTrue($nuevoQf->requiere_cambio_clave);
        $this->assertTrue($nuevoQf->tiene_pin_qf_temporal);

        // 2. Al ingresar por primera vez, ve el cartel obligatorio de actualización de credenciales
        $this->actingAs($nuevoQf)
            ->get(route('autorizaciones.index'))
            ->assertOk()
            ->assertSee('Primer Ingreso — Actualice sus Credenciales de Seguridad');

        // 3. Rechaza una contraseña sin mayúscula (solo minúsculas y números)
        $this->actingAs($nuevoQf)
            ->from(route('autorizaciones.index'))
            ->put(route('perfil.first_login_password'), [
                'password' => 'claveminuscula123',
                'password_confirmation' => 'claveminuscula123',
                'pin_qf' => '5678',
            ])
            ->assertRedirect(route('autorizaciones.index'))
            ->assertSessionHasErrors('password');

        // 4. Actualiza exitosamente con 8-32 caracteres, al menos 1 mayúscula y 1 número, y nuevo PIN Q.F.
        $this->actingAs($nuevoQf)
            ->from(route('autorizaciones.index'))
            ->put(route('perfil.first_login_password'), [
                'password' => 'FarmaSegura2026',
                'password_confirmation' => 'FarmaSegura2026',
                'pin_qf' => '5678',
                'pin_acceso' => '2580',
            ])
            ->assertRedirect(route('autorizaciones.index'))
            ->assertSessionHas('success');

        $nuevoQf->refresh();
        $this->assertFalse($nuevoQf->requiere_cambio_clave);
        $this->assertFalse($nuevoQf->tiene_pin_qf_temporal);
        $this->assertTrue(Hash::check('FarmaSegura2026', $nuevoQf->password_hash));
        $this->assertTrue(Hash::check('5678', $nuevoQf->pin_qf));

        // 5. Administrador agrega y quita medicamentos de un convenio y visualiza el botón "ver más"
        $fonasaA = HealthAgreement::where('nombre_convenio', 'Fonasa A')->firstOrFail();
        $medsIds = Medication::where('activo', true)->orderBy('id_medicamento')->take(9)->pluck('id_medicamento')->all();

        $this->actingAs($admin)
            ->put(route('convenios.update', $fonasaA->id_convenio), [
                'nombre_convenio' => 'Fonasa A',
                'porcentaje_descuento' => 50,
                'aplica_todo_catalogo' => 0,
                'medicamentos_ids' => $medsIds,
                'activo' => 1,
            ])
            ->assertRedirect(route('convenios.index'))
            ->assertSessionHas('success');

        $this->assertCount(9, $fonasaA->fresh()->medicamentos);

        $this->actingAs($admin)
            ->get(route('convenios.index'))
            ->assertOk()
            ->assertSee('ver más', false)
            ->assertSee('Ver listado y precios');
    }

    /**
     * Verifica la protección integral Anti-IDOR (Insecure Direct Object Reference — OWASP A01:2021):
     * Cualquier intento de saltar o alterar otro perfil manipulando segmentos de ruta (/perfil/2, /perfil/0,
     * /perfil/-2, /perfil/{rut}, /perfil/administrador, /usuarios/2, /login/demo/2), query strings
     * (?id_usuario=2, ?id_usuario[]=2, ?id=1abc, ?rut=..., ?email=..., ?rol=administrador) o inyectando
     * campos de identidad/rol en formularios PUT /perfil/* queda bloqueado, preserva intacta la sesión
     * original y sella el evento en la Bitácora Forense SHA-256.
     */
    public function test_anti_idor_url_tampering_blocks_access_to_other_user_profile_and_records_audit_log(): void
    {
        $this->seed();

        $usuario1 = User::where('rut', '12.345.678-5')->firstOrFail(); // Ana Torres (#1 - Vendedor)
        $usuario2 = User::where('rut', '11.222.333-4')->firstOrFail(); // Químico Carlos Vega (#2)
        $admin = User::where('rut', '10.111.222-3')->firstOrFail();    // María Salinas (#4 - Admin)

        // 1. Manipulación de segmentos de ruta numéricos, fuera de rango, negativos, por RUT, rol o subrutas
        foreach ([
            '/perfil/'.$usuario2->id_usuario,
            '/perfil/0',
            '/perfil/-2',
            '/perfil/'.$admin->rut,
            '/perfil/administrador',
            '/perfil/'.$usuario2->id_usuario.'/datos',
            '/perfiles/'.$usuario2->id_usuario,
            '/usuario/'.$usuario2->id_usuario,
            '/usuarios/'.$usuario2->id_usuario,
            '/login/demo/'.$admin->id_usuario,
        ] as $tamperedPath) {
            $this->actingAs($usuario1)
                ->get($tamperedPath)
                ->assertRedirect(route('perfil.index'))
                ->assertSessionHas('error');

            $this->assertSame($usuario1->id_usuario, auth()->id());
        }

        // 2. Manipulación de query string (incluyendo bypass de arreglo ?id_usuario[]=2, alfanumérico, RUT, email y rol)
        foreach ([
            '/perfil?id_usuario='.$usuario2->id_usuario,
            '/perfil?id_usuario[]='.$usuario2->id_usuario,
            '/perfil?id='.$usuario1->id_usuario.'abc',
            '/perfil?user='.$admin->id_usuario,
            '/perfil?rut='.urlencode($admin->rut),
            '/perfil?email='.urlencode($usuario2->email),
            '/perfil?rol=administrador',
        ] as $tamperedQueryUrl) {
            $this->actingAs($usuario1)
                ->get($tamperedQueryUrl)
                ->assertRedirect(route('perfil.index'))
                ->assertSessionHas('error');
        }

        // 3. Manipulación de métodos PUT e inyección de id_usuario ajeno o id_rol en formularios de Mi Perfil
        $nombreOriginalUsuario2 = $usuario2->nombre_completo;
        $rolOriginalUsuario1 = $usuario1->id_rol;

        $this->actingAs($usuario1)
            ->put('/perfil/'.$usuario2->id_usuario, [
                'nombre_completo' => 'Intento Suplantado',
                'email' => 'suplantado@farmanet.cl',
            ])
            ->assertRedirect(route('perfil.index'))
            ->assertSessionHas('error');

        $this->actingAs($usuario1)
            ->put(route('perfil.update'), [
                'id_usuario' => $usuario2->id_usuario,
                'nombre_completo' => 'Intento Suplantado',
                'email' => $usuario1->email,
            ])
            ->assertRedirect(route('perfil.index'))
            ->assertSessionHas('error');

        $this->actingAs($usuario1)
            ->put(route('perfil.update'), [
                'id_rol' => $admin->id_rol,
                'nombre_completo' => $usuario1->nombre_completo,
                'email' => $usuario1->email,
            ])
            ->assertRedirect(route('perfil.index'))
            ->assertSessionHas('error');

        $this->assertSame($nombreOriginalUsuario2, $usuario2->fresh()->nombre_completo);
        $this->assertSame($rolOriginalUsuario1, $usuario1->fresh()->id_rol);

        // 4. Normalización canónica: si escribe su propio ID (/perfil/1 o /perfil?id=1), limpia la URL a /perfil sin exponer IDs
        $this->actingAs($usuario1)
            ->get('/perfil/'.$usuario1->id_usuario)
            ->assertRedirect(route('perfil.index'));

        $this->actingAs($usuario1)
            ->get('/perfil?id='.$usuario1->id_usuario)
            ->assertRedirect(route('perfil.index'));

        // 5. Al cargar su perfil, sigue viendo únicamente sus propios datos (Ana Torres) y nunca los de terceros
        $this->actingAs($usuario1)
            ->get(route('perfil.index'))
            ->assertOk()
            ->assertSee('Ana Torres')
            ->assertDontSee('carlos.vega@farmanet.cl')
            ->assertDontSee('maria.salinas@farmanet.cl');

        // 6. Todos los intentos quedaron sellados en la Bitácora de Auditoría con integridad SHA-256 válida
        $auditService = app(AuditLogService::class);
        $logsSeguridad = $auditService->getFilteredLogs(['categoria' => 'seguridad']);
        $eventos = array_column($logsSeguridad, 'evento');
        $this->assertContains('BLOQUEO_IDOR_PERFIL_AJENO', $eventos);
        $this->assertTrue($auditService->getIntegrityReport()['is_valid']);
    }

    /**
     * Verifica la preparación Cloud-Native para AWS y la experiencia sin recarga en POS:
     * 1. Las acciones asíncronas del POS (X-Farmanet-Async) preservan los filtros activos del catálogo.
     * 2. El endpoint '/up' responde 200 OK sobre HTTP interno para el Health Check de AWS ALB aunque APP_URL sea https://.
     * 3. El almacenamiento del catálogo soporta discos en la nube (CATALOG_DISK=s3) e inyecta su origen en CSP img-src.
     */
    public function test_pos_async_filter_preservation_and_aws_alb_s3_readiness(): void
    {
        $this->seed();

        $seller = User::where('email', 'ana.torres@farmanet.cl')->firstOrFail();
        $admin = User::where('rut', '10.111.222-3')->firstOrFail();
        $shampoo = Medication::where('codigo_barras', '2000000000015')->firstOrFail();

        // 1. Petición asíncrona en POS conserva filtros activos (?tipo=cuidado&categoria=Shampoo) sin perder contexto
        $currentFilteredUrl = route('pos.index', ['tipo' => 'cuidado', 'categoria' => 'Shampoo']);
        $this->actingAs($seller)
            ->withHeaders([
                'X-Farmanet-Async' => '1',
                'X-Current-Url' => $currentFilteredUrl,
            ])
            ->post(route('pos.add'), [
                'id_medicamento' => $shampoo->id_medicamento,
                'cantidad' => 2,
            ])
            ->assertRedirect($currentFilteredUrl);

        $this->actingAs($seller)
            ->get($currentFilteredUrl)
            ->assertOk()
            ->assertSee('js/farmanet-ux.js', false)
            ->assertSee('id="pos-cart-column"', false);

        // 2. AWS ALB Health Check (/up) responde 200 OK sobre HTTP interno aunque APP_URL exija HTTPS
        config(['app.url' => 'https://farmanet.aws.example', 'trustedproxy.proxies' => '*']);
        $this->get('http://10.0.1.25/up')->assertOk();
        $this->get('http://10.0.1.25/login')->assertStatus(308);

        // 3. Almacenamiento en disco cloud (S3 simulado) y cabecera CSP compatible con S3
        Storage::fake('s3');
        config([
            'filesystems.catalog_disk' => 's3',
            'filesystems.disks.s3.bucket' => 'farmanet-catalogo-prod',
            'filesystems.disks.s3.region' => 'sa-east-1',
        ]);

        $cloudMed = Medication::create([
            'codigo_barras' => '9999000099992',
            'nombre_comercial' => 'Producto Cloud S3 Test',
            'principio_activo' => 'Activo Cloud',
            'laboratorio' => 'Saval',
            'categoria' => 'General',
            'precio_unitario' => 4200,
            'requiere_receta' => false,
            'tipo_controlado' => false,
            'activo' => true,
        ]);

        $fakeImg = UploadedFile::fake()->create('producto-s3.webp', 16, 'image/webp');
        $this->actingAs($admin)
            ->post('https://farmanet.aws.example/inventario/medicamentos/'.$cloudMed->id_medicamento.'/imagen', [
                'imagen_producto' => $fakeImg,
            ])
            ->assertSessionHas('success');

        Storage::disk('s3')->assertExists('catalogo/fotos/9999000099992.webp');
        $this->assertNotNull($cloudMed->fresh()->imagen_catalogo);

        $cspHeader = (string) $this->actingAs($seller)->get('https://farmanet.aws.example/pos')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://farmanet-catalogo-prod.s3.sa-east-1.amazonaws.com', $cspHeader);

        $cloudMed->removeCatalogImage();
        Storage::disk('s3')->assertMissing('catalogo/fotos/9999000099992.webp');
    }
}
