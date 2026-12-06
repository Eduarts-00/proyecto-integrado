<?php

namespace Tests\Unit;

use App\Models\Batch;
use App\Models\HealthAgreement;
use App\Models\Medication;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\RutValidator;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DomainServicesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * CP-01: Ordenamiento de Lotes FEFO (Primero en Vencer, Primero en Salir).
     * Medicamento con 3 lotes: L1 (vence en 30d), L2 (vence en 10d), L3 (vence en 60d).
     * getFefoBatch() debe retornar L2 en primer lugar y descontar en orden FEFO.
     */
    public function test_cp01_ordenamiento_y_descuento_de_lotes_fefo(): void
    {
        $med = Medication::create([
            'codigo_barras' => '780000999001',
            'nombre_comercial' => 'Amoxicilina Test FEFO',
            'principio_activo' => 'Amoxicilina',
            'laboratorio' => 'Bagó',
            'precio_unitario' => 5000,
            'requiere_receta' => false,
            'tipo_controlado' => false,
        ]);

        $l1 = Batch::create([
            'id_medicamento' => $med->id_medicamento,
            'lote_codigo' => 'L1-NOV',
            'ubicacion' => 'VITRINA',
            'cantidad' => 10,
            'fecha_vencimiento' => now()->addDays(30)->toDateString(),
            'fecha_ingreso' => now()->toDateString(),
        ]);

        $l2 = Batch::create([
            'id_medicamento' => $med->id_medicamento,
            'lote_codigo' => 'L2-OCT',
            'ubicacion' => 'VITRINA',
            'cantidad' => 5,
            'fecha_vencimiento' => now()->addDays(10)->toDateString(),
            'fecha_ingreso' => now()->toDateString(),
        ]);

        $l3 = Batch::create([
            'id_medicamento' => $med->id_medicamento,
            'lote_codigo' => 'L3-DIC',
            'ubicacion' => 'VITRINA',
            'cantidad' => 15,
            'fecha_vencimiento' => now()->addDays(60)->toDateString(),
            'fecha_ingreso' => now()->toDateString(),
        ]);

        $inventoryService = app(InventoryService::class);
        $fefoBatch = $inventoryService->getFefoBatch($med->id_medicamento, 'VITRINA');

        $this->assertNotNull($fefoBatch);
        $this->assertEquals($l2->id_lote, $fefoBatch->id_lote);
        $this->assertEquals('L2-OCT', $fefoBatch->lote_codigo);

        $inventoryService->deductByFefo($med->id_medicamento, 2, 'VITRINA');
        $this->assertEquals(3, $l2->fresh()->cantidad);
        $this->assertEquals(10, $l1->fresh()->cantidad);
        $this->assertEquals(15, $l3->fresh()->cantidad);
    }

    /**
     * CP-02: Cálculo de Copago Convenio GES (80% de cobertura sobre $10.000).
     * Debe liquidar copago Total = $2.000 y descuento de $8.000 preservando IVA.
     */
    public function test_cp02_calculo_de_copago_convenio_ges(): void
    {
        $convenioGes = HealthAgreement::create([
            'nombre_convenio' => 'GES / AUGE',
            'porcentaje_descuento' => 80,
            'activo' => true,
        ]);

        $saleService = app(SaleService::class);
        $liquidacion = $saleService->calculateCopay(10000, $convenioGes);

        $this->assertEquals(10000, $liquidacion['subtotal']);
        $this->assertEquals(8000, $liquidacion['descuento_total']);
        $this->assertEquals(2000, $liquidacion['total']);
        $this->assertGreaterThan(0, $liquidacion['iva']);
    }

    /**
     * Validación Matemática RUN Módulo 11, formateo con puntos/guion y límite de longitud real (Capítulo 7.1).
     */
    public function test_validacion_matematica_rut_modulo_11(): void
    {
        $this->assertTrue(RutValidator::validate('12.345.678-5'));
        $this->assertTrue(RutValidator::validate('11.222.333-4'));
        $this->assertTrue(RutValidator::validate('9.876.543-2'));
        $this->assertFalse(RutValidator::validate('12.345.678-0'));

        // Rechaza RUTs con menos o más dígitos que un RUT chileno real (7 a 8 dígitos de cuerpo + 1 DV)
        $this->assertFalse(RutValidator::validate('1-9'));
        $this->assertFalse(RutValidator::validate('12.345-6'));
        $this->assertFalse(RutValidator::validate('123.456.789-5'));

        // Formatea automáticamente agregando puntos y guion y truncando al máximo de 9 caracteres limpios (12 con formato)
        $this->assertSame('12.345.678-5', RutValidator::format('123456785'));
        $this->assertSame('18.455.120-K', RutValidator::format('18455120k'));
    }

    /**
     * Garantiza que lotes vencidos (fecha_vencimiento <= hoy) jamás sumen como stock disponible.
     */
    public function test_lotes_vencidos_no_se_contabilizan_en_stock_disponible(): void
    {
        $med = Medication::create([
            'codigo_barras' => '780000999002',
            'nombre_comercial' => 'Ibuprofeno Control Caducidad',
            'principio_activo' => 'Ibuprofeno',
            'laboratorio' => 'Chile',
            'precio_unitario' => 3200,
            'requiere_receta' => false,
            'tipo_controlado' => false,
        ]);

        Batch::create([
            'id_medicamento' => $med->id_medicamento,
            'lote_codigo' => 'LOT-VIGENTE',
            'ubicacion' => 'VITRINA',
            'cantidad' => 12,
            'fecha_vencimiento' => now()->addDays(15)->toDateString(),
            'fecha_ingreso' => now()->subDays(10)->toDateString(),
            'activo' => true,
        ]);

        Batch::create([
            'id_medicamento' => $med->id_medicamento,
            'lote_codigo' => 'LOT-VENCIDO',
            'ubicacion' => 'VITRINA',
            'cantidad' => 30,
            'fecha_vencimiento' => now()->toDateString(),
            'fecha_ingreso' => now()->subMonths(6)->toDateString(),
            'activo' => true,
        ]);

        $this->assertSame(12, $med->stock_vitrina);
        $this->assertSame(12, $med->load('lotes')->stock_vitrina);
    }

    /**
     * Verifica que UserFactory construya usuarios compatibles con el esquema real y Módulo 11.
     */
    public function test_user_factory_genera_usuarios_validos_con_rut_modulo_11_y_estados_rbac(): void
    {
        $vendedor = User::factory()->create();
        $qf = User::factory()->pharmacist('6543')->create();
        $admin = User::factory()->administrator()->create();

        $this->assertTrue(RutValidator::validate($vendedor->rut));
        $this->assertSame('vendedor', $vendedor->role);
        $this->assertSame('quimico_farmaceutico', $qf->role);
        $this->assertSame('administrador', $admin->role);
    }
}
