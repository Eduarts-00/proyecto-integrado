<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 * SEMILLERO DE PRODUCTOS DE CUIDADO PERSONAL: PersonalCareSeeder
 * ============================================================================
 * Incorpora productos de higiene, dermocosmética y cuidado personal (es_medicamento = false)
 * con sus respectivos lotes iniciales en Vitrina y Bodega.
 */
class PersonalCareSeeder extends Seeder
{
    // BLOQUE 1: Catálogo de productos de cuidado personal con código EAN-13
    public const PRODUCTS = [
        '2000000000015' => ['Shampoo Familand Manzanilla 750 ml', 'Manzanilla', 'Familand', 'Shampoo', 2490],
        '2000000000022' => ['Shampoo Familand Bio Coco 750 ml', 'Leche de coco', 'Familand', 'Shampoo', 2590],
        '2000000000039' => ['Shampoo Ballerina Largo Increíble 750 ml', 'Durazno y jojoba', 'Ballerina', 'Shampoo', 2490],
        '2000000000046' => ['Acondicionador Ballerina Largo Increíble 750 ml', 'Durazno y jojoba', 'Ballerina', 'Acondicionador', 2490],
        '2000000000053' => ['Acondicionador Ballerina Detox Carbón 750 ml', 'Carbón y menta', 'Ballerina', 'Acondicionador', 2690],
        '2000000000060' => ["Shampoo infantil Simond’s Neutro 400 ml", 'Shampoo infantil', 'Simond’s', 'Cuidado infantil', 4490],
        '2000000000077' => ["Jabón líquido Simond’s Avena 1 L", 'Avena', 'Simond’s', 'Higiene personal', 3290],
        '2000000000084' => ["Jabón líquido Simond’s Cremoso 1 L", 'Glicerina', 'Simond’s', 'Higiene personal', 3690],
        '2000000000091' => ['Crema de manos Pielarmina Pantenol 70 g', 'Pantenol', 'Pielarmina', 'Cuidado corporal', 1990],
        '2000000000107' => ['Crema de manos Pielarmina Castaña 80 g', 'Castaña', 'Pielarmina', 'Cuidado corporal', 2790],
        '2000000000114' => ['Agua micelar Petrizzio Aloe Vera 200 ml', 'Aloe vera', 'Petrizzio', 'Cuidado facial', 3990],
        '2000000000121' => ['Máscara Petrizzio Explosive Lash Long & Define', 'Máscara de pestañas', 'Petrizzio', 'Maquillaje', 4990],
        '2000000000138' => ["Protector solar Simond’s FPS 50 190 ml", 'Protector solar', 'Simond’s', 'Protección solar', 5490],
        '2000000000145' => ['Shampoo Familand Bio Detox Moringa 750 ml', 'Moringa', 'Familand', 'Shampoo', 2590],
        '2000000000152' => ['Shampoo Familand Arándano Therapy 750 ml', 'Arándano', 'Familand', 'Shampoo', 2590],
        '2000000000169' => ['Shampoo Familand Manzana y Papaya 750 ml', 'Manzana y papaya', 'Familand', 'Shampoo', 2590],
        '2000000000176' => ['Acondicionador Familand Manzana y Papaya 750 ml', 'Manzana y papaya', 'Familand', 'Acondicionador', 2790],
        '2000000000183' => ['Shampoo Babyland Kids Boom Frutal 410 ml', 'Boom Frutal', 'Babyland', 'Cuidado infantil', 2990],
        '2000000000190' => ['Gel de baño Simond’s DermoCream Avena 400 ml', 'Avena', 'Simond’s', 'Higiene personal', 4990],
        '2000000000206' => ['Loción de manos Pielarmina Caracol 160 ml', 'Caracol', 'Pielarmina', 'Cuidado corporal', 2990],
        '2000000000213' => ['Agua micelar bifásica Petrizzio 400 ml', 'Bifásica', 'Petrizzio', 'Cuidado facial', 5990],
        '2000000000220' => ['Delineador líquido Petrizzio Perfect Line Negro', 'Negro resistente al agua', 'Petrizzio', 'Maquillaje', 4490],
        '2000000000237' => ['Protector solar Simond’s Baby FPS 50+ Crema 200 ml', 'Crema FPS 50+', 'Simond’s', 'Protección solar', 7990],
        '2000000000244' => ['Crema de manos Pielarmina Clinical Urea 10% 70 g', 'Urea 10%', 'Pielarmina', 'Cuidado corporal', 2990],
        '2000000000251' => ['Acondicionador Familand Bio Granada Uva 750 ml', 'Granada y uva', 'Familand', 'Acondicionador', 2790],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::PRODUCTS as $barcode => [$name, $variant, $brand, $category, $price]) {
                if (DB::table('medicamentos')->where('codigo_barras', (string) $barcode)->exists()) {
                    continue;
                }

                $id = DB::table('medicamentos')->insertGetId([
                    'codigo_barras' => (string) $barcode,
                    'nombre_comercial' => $name,
                    'principio_activo' => $variant,
                    'laboratorio' => $brand,
                    'categoria' => $category,
                    'precio_unitario' => $price,
                    'es_medicamento' => false,
                    'stock_minimo' => 15,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $lotes = [];
                foreach (['VITRINA' => 24, 'BODEGA' => 48] as $ubicacion => $cantidad) {
                    $lotes[] = [
                        'id_medicamento' => $id,
                        'lote_codigo' => 'CUI-' . substr((string) $barcode, -5, 4) . '-' . $ubicacion[0],
                        'ubicacion' => $ubicacion,
                        'cantidad' => $cantidad,
                        'fecha_ingreso' => today()->toDateString(),
                        'fecha_vencimiento' => today()->addYears(2)->toDateString(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                DB::table('inventario_lotes')->insert($lotes);
            }
        });
    }
}
