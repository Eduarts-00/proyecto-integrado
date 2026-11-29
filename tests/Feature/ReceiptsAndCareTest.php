<?php

namespace Tests\Feature;

use App\Models\HealthAgreement;
use App\Models\Medication;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class ReceiptsAndCareTest extends TestCase
{
    use RefreshDatabase;

    public function test_personal_care_checkout_creates_a_scannable_invoice_and_filtered_export(): void
    {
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
        $invalid = $payload;
        $invalid['receptor']['rut'] = '12.345.678-1';
        $this->postJson(route('pos.checkout'), $invalid)->assertUnprocessable()->assertJsonValidationErrors('receptor.rut');

        $result = $this->postJson(route('pos.checkout'), $payload)->assertOk()->assertJsonMissingPath('venta.receptor_documento');
        $sale = Sale::findOrFail($result->json('venta.id_venta'));
        $this->assertSame('FACTURA', $sale->tipo_documento);
        $this->assertSame(0.0, $sale->descuento_total);
        $this->assertSame($shampoo->nombre_comercial, $sale->detalles()->sole()->nombre_producto);
        $this->assertStringNotContainsString('Comercio de prueba', DB::table('ventas')->where('id_venta', $sale->getKey())->value('receptor_documento'));

        $this->get(route('comprobantes.show', ['venta' => $sale, 'papel' => 58]))
            ->assertOk()
            ->assertSee('Factura interna ' . $sale->folio_documento)
            ->assertSee('Código de barras ' . $sale->folio_documento)
            ->assertSee('Comercio de prueba')
            ->assertHeader('Cache-Control', 'no-store, private');

        $filters = ['folio' => $sale->folio_documento, 'documento' => 'FACTURA'];
        $this->get(route('comprobantes.index', $filters))->assertOk()->assertSee($sale->folio_documento);
        $export = $this->get(route('comprobantes.export', $filters))->assertOk();
        $file = $export->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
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
        $this->actingAs($pharmacist)->get(route('comprobantes.show', $sale))->assertRedirect(route('login'));
        $this->get(route('comprobantes.index', ['documento' => 'FACTURA']))->assertOk()->assertDontSee($sale->folio_documento);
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
}
