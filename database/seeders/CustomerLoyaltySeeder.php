<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\HealthAgreement;
use App\Models\Medication;
use App\Services\CustomerLoyaltyService;
use Illuminate\Database\Seeder;

/**
 * ============================================================================
 * SEMILLERO DE FIDELIZACIÓN Y PADRÓN DE CLIENTES: CustomerLoyaltySeeder
 * ============================================================================
 * Configura el programa de afiliación propia 'Club FarmaNet Preferente' con una
 * selección curada de productos con descuento para socios (administrable por el
 * Administrador), la alianza 'Adulto Mayor / Cajas' y clientes afiliados de prueba.
 */
class CustomerLoyaltySeeder extends Seeder
{
    public function run(): void
    {
        $inicioVigencia = now()->startOfYear()->toDateString();
        $finVigencia = now()->endOfYear()->addYear()->toDateString();

        $clubFarmaNet = HealthAgreement::updateOrCreate(
            ['nombre_convenio' => CustomerLoyaltyService::CLUB_AGREEMENT_NAME],
            [
                'porcentaje_descuento' => 15,
                'aplica_todo_catalogo' => false,
                'es_afiliacion_farmacia' => true,
                'fuente_datos' => 'Programa Propio Farmacia',
                'fecha_inicio' => $inicioVigencia,
                'fecha_fin' => $finVigencia,
                'activo' => true,
            ]
        );

        // Selección curada de productos con descuento por estar afiliado a la farmacia
        // (no cubre todo el catálogo para que se distingan claramente en el POS y el Admin pueda agregar/quitar)
        $codigosConDescuentoClub = [
            '780000100104' => 20.0, // Paracetamol 500mg -> 20% dcto. afiliado
            '780000100102' => 15.0, // Omeprazol 20mg -> 15% dcto. afiliado
            '780000100108' => 20.0, // Ibuprofeno 400mg -> 20% dcto. afiliado
            '780000100107' => 15.0, // Losartán 50mg -> 15% dcto. afiliado
            '780000100106' => 15.0, // Amoxicilina 500mg -> 15% dcto. afiliado
            '780000100112' => 20.0, // Paracetamol 1g -> 20% dcto. afiliado
            '780000100113' => 15.0, // Ibuprofeno 600mg -> 15% dcto. afiliado
            '2000000000015' => 15.0, // Shampoo Familand -> 15% dcto. afiliado
            '2000000000039' => 20.0, // Protector solar / cuidado personal si existe
        ];

        $medsClub = Medication::whereIn('codigo_barras', array_keys($codigosConDescuentoClub))->get();
        if ($medsClub->isNotEmpty() && $clubFarmaNet->medicamentos()->count() === 0) {
            $syncClub = [];
            foreach ($medsClub as $med) {
                $syncClub[$med->id_medicamento] = [
                    'activo' => true,
                    'porcentaje_especifico' => $codigosConDescuentoClub[$med->codigo_barras] ?? null,
                ];
            }
            $clubFarmaNet->medicamentos()->sync($syncClub);
        }

        $convenioAdultoMayor = HealthAgreement::updateOrCreate(
            ['nombre_convenio' => 'Alianza Adulto Mayor / Cajas'],
            [
                'porcentaje_descuento' => 25,
                'aplica_todo_catalogo' => false,
                'es_afiliacion_farmacia' => false,
                'fuente_datos' => 'Convenio Cajas de Compensación',
                'fecha_inicio' => $inicioVigencia,
                'fecha_fin' => $finVigencia,
                'activo' => true,
            ]
        );

        if ($convenioAdultoMayor->medicamentos()->count() === 0) {
            $medsCajas = Medication::where('es_medicamento', true)
                ->where('tipo_controlado', false)
                ->take(14)
                ->pluck('id_medicamento');
            $syncCajas = [];
            foreach ($medsCajas as $idMed) {
                $syncCajas[(int) $idMed] = ['activo' => true];
            }
            $convenioAdultoMayor->medicamentos()->sync($syncCajas);
        }

        $fonasaB = HealthAgreement::where('nombre_convenio', 'Fonasa B')->first();
        $cruzBlanca = HealthAgreement::where('nombre_convenio', 'Isapre Cruz Blanca')->first();
        $ges = HealthAgreement::where('nombre_convenio', 'GES / AUGE')->first();

        $demoCustomers = [
            [
                'rut' => '17.456.820-0',
                'nombre_completo' => 'Carolina Méndez Rojas',
                'email' => 'carolina.mendez@cliente.test',
                'telefono' => '+56 9 8412 3301',
                'id_convenio' => $clubFarmaNet->id_convenio,
                'alianza_asociacion' => 'Afiliada Club FarmaNet',
                'acepta_ofertas' => true,
                'fecha_consentimiento' => now()->subDays(25),
            ],
            [
                'rut' => '8.452.910-9',
                'nombre_completo' => 'Héctor Valenzuela Tapia',
                'email' => 'hector.valenzuela@cliente.test',
                'telefono' => '+56 9 7621 9044',
                'id_convenio' => $convenioAdultoMayor->id_convenio,
                'alianza_asociacion' => 'Caja Los Andes · Adulto Mayor',
                'acepta_ofertas' => true,
                'fecha_consentimiento' => now()->subDays(40),
            ],
            [
                'rut' => '19.342.615-8',
                'nombre_completo' => 'Valentina Contreras Díaz',
                'email' => 'valentina.contreras@cliente.test',
                'telefono' => '+56 9 9120 5518',
                'id_convenio' => $cruzBlanca?->id_convenio ?? $clubFarmaNet->id_convenio,
                'alianza_asociacion' => 'Isapre Cruz Blanca + Club FarmaNet',
                'acepta_ofertas' => true,
                'fecha_consentimiento' => now()->subDays(12),
            ],
            [
                'rut' => '14.782.361-4',
                'nombre_completo' => 'Rodrigo Sepúlveda Muñoz',
                'email' => 'rodrigo.sepulveda@cliente.test',
                'telefono' => '+56 9 6534 1180',
                'id_convenio' => $fonasaB?->id_convenio ?? $clubFarmaNet->id_convenio,
                'alianza_asociacion' => 'Beneficiario Fonasa Tramo B',
                'acepta_ofertas' => false,
                'fecha_consentimiento' => null,
            ],
            [
                'rut' => '21.540.398-K',
                'nombre_completo' => 'Javiera Morales Araya',
                'email' => 'javiera.morales@cliente.test',
                'telefono' => '+56 9 8874 2209',
                'id_convenio' => $ges?->id_convenio ?? $clubFarmaNet->id_convenio,
                'alianza_asociacion' => 'Programa Crónicos GES / AUGE',
                'acepta_ofertas' => true,
                'fecha_consentimiento' => now()->subDays(7),
            ],
            [
                'rut' => '13.690.427-2',
                'nombre_completo' => 'Patricio Bustamante Lagos',
                'email' => null,
                'telefono' => '+56 9 5410 7782',
                'id_convenio' => $clubFarmaNet->id_convenio,
                'alianza_asociacion' => 'Afiliado Club FarmaNet',
                'acepta_ofertas' => false,
                'fecha_consentimiento' => null,
            ],
        ];

        foreach ($demoCustomers as $row) {
            Customer::updateOrCreate(
                ['rut' => $row['rut']],
                $row + [
                    'origen_registro' => 'SEEDER',
                    'activo' => true,
                ]
            );
        }
    }
}
