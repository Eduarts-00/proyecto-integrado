<?php

namespace App\Services;

use App\Models\HealthAgreement;
use App\Models\Medication;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ============================================================================
 * SERVICIO DE INTEROPERABILIDAD: OfficialVademecumSyncService
 * ============================================================================
 * Sincroniza en tiempo real los petitorios/vademécums de convenios institucionales
 * (Fonasa / Ley Cenabast, GES / AUGE, Isapres y Cajas) consultando la API oficial
 * de Datos Abiertos del Gobierno de Chile (datos.gob.cl — MINSAL / ISP D.S. N° 500
 * de Equivalencia Terapéutica) y aplicando criterios normativos por institución.
 * Incluye respaldo normativo local automático si el entorno no tiene salida a Internet.
 */
class OfficialVademecumSyncService
{
    /**
     * Endpoint oficial CKAN v3 de Datos Abiertos del Estado de Chile:
     * Listado oficial de principios activos en exigencia de bioequivalencia (MINSAL / ISP Decreto N° 500).
     */
    public const DATOS_GOB_ENDPOINT = 'https://datos.gob.cl/api/3/action/datastore_search';

    public const MINSAL_BIOEQUIVALENTES_RESOURCE_ID = 'd7f63f55-14bd-4693-83f2-9008d6eecf9f';

    /**
     * Respaldo normativo oficial (MINSAL D.S. 500 / Ley Cenabast 21.198 / Canasta GES)
     * utilizado de forma transparente cuando el servidor opera sin acceso a Internet.
     *
     * @var array<int, string>
     */
    private const FALLBACK_OFFICIAL_ACTIVES = [
        'losartan', 'atorvastatina', 'metformina', 'omeprazol', 'amoxicilina',
        'azitromicina', 'ibuprofeno', 'paracetamol', 'clonazepam', 'lorazepam',
        'tramadol', 'enalapril', 'valsartan', 'amlodipino', 'rosuvastatina',
        'glibenclamida', 'esomeprazol', 'ketoprofeno', 'naproxeno', 'diclofenaco',
        'acido acetilsalicilico', 'levotiroxina', 'sertralina', 'fluoxetina',
        'salbutamol', 'budesonida', 'ciprofloxacino', 'cefadroxilo', 'loratadina',
        'cetirizina', 'prednisona', 'acido valproico', 'carbamazepina', 'furosemida',
    ];

    /**
     * Principios activos pertenecientes a canastas crónicas GES / AUGE (D.S. N° 22 MINSAL).
     *
     * @var array<int, string>
     */
    private const GES_CHRONIC_ACTIVES = [
        'losartan', 'enalapril', 'valsartan', 'amlodipino', 'furosemida', 'hidroclorotiazida',
        'atorvastatina', 'rosuvastatina', 'simvastatina', 'acido acetilsalicilico',
        'metformina', 'glibenclamida', 'sitagliptina', 'insulina',
        'omeprazol', 'esomeprazol', 'lansoprazol',
        'salbutamol', 'budesonida', 'ipratropio', 'fluticasona',
        'levotiroxina', 'sertralina', 'fluoxetina', 'escitalopram',
        'acido valproico', 'carbamazepina', 'lamotrigina', 'levetiracetam',
    ];

    public function __construct(private readonly AuditLogService $auditLogService) {}

    /**
     * Sincroniza todos los convenios institucionales activos (o uno específico) contra el registro oficial.
     * Nunca sobrescribe el programa propio de afiliación comercial de la farmacia (es_afiliacion_farmacia = true).
     *
     * @return array{
     *     modo: string,
     *     fuente: string,
     *     principios_oficiales_count: int,
     *     convenios_actualizados: int,
     *     detalle_convenios: array<int, array{nombre: string, medicamentos_adheridos: int}>
     * }
     */
    public function syncOfficialAgreements(?int $onlyConvenioId = null, ?User $actor = null): array
    {
        $feed = $this->fetchOfficialActiveIngredients();
        $officialSet = $feed['normalized_actives'];

        $medications = Medication::where('activo', true)
            ->where('es_medicamento', true)
            ->orderBy('id_medicamento')
            ->get();

        $conveniosQuery = HealthAgreement::query()
            ->where('es_afiliacion_farmacia', false)
            ->where('porcentaje_descuento', '>', 0);

        if ($onlyConvenioId !== null) {
            $conveniosQuery->where('id_convenio', $onlyConvenioId);
        }

        $convenios = $conveniosQuery->get();
        $syncedAt = now();
        $detalleConvenios = [];

        DB::transaction(function () use ($convenios, $medications, $officialSet, $feed, $syncedAt, &$detalleConvenios) {
            foreach ($convenios as $convenio) {
                $syncPayload = $this->buildVademecumForAgreement($convenio, $medications, $officialSet);

                $convenio->update([
                    'aplica_todo_catalogo' => false,
                    'fuente_datos' => $feed['fuente_corta'],
                    'ultima_sincronizacion_at' => $syncedAt,
                ]);

                $convenio->medicamentos()->sync($syncPayload);

                $detalleConvenios[] = [
                    'nombre' => $convenio->nombre_convenio,
                    'medicamentos_adheridos' => count($syncPayload),
                ];
            }
        });

        $this->auditLogService->recordSecurityEvent('SINCRONIZACION_OFICIAL_CONVENIOS', [
            'modo' => $feed['modo'],
            'fuente' => $feed['fuente_corta'],
            'principios_oficiales' => count($officialSet),
            'convenios_actualizados' => count($detalleConvenios),
        ], $actor);

        return [
            'modo' => $feed['modo'],
            'fuente' => $feed['fuente_descripcion'],
            'principios_oficiales_count' => count($officialSet),
            'convenios_actualizados' => count($detalleConvenios),
            'detalle_convenios' => $detalleConvenios,
        ];
    }

    /**
     * Consulta en tiempo real la API CKAN de datos.gob.cl (MINSAL / ISP Decreto N° 500).
     *
     * @return array{modo: string, fuente_corta: string, fuente_descripcion: string, normalized_actives: array<int, string>}
     */
    private function fetchOfficialActiveIngredients(): array
    {
        try {
            $response = Http::timeout(6)
                ->acceptJson()
                ->get(self::DATOS_GOB_ENDPOINT, [
                    'resource_id' => self::MINSAL_BIOEQUIVALENTES_RESOURCE_ID,
                    'limit' => 300,
                ]);

            if ($response->successful() && (bool) $response->json('success') === true) {
                $records = $response->json('result.records', []);
                $extracted = [];

                if (is_array($records)) {
                    foreach ($records as $row) {
                        if (! is_array($row)) {
                            continue;
                        }
                        $rawName = (string) ($row['Principios activos en exigencia']
                            ?? $row['principio_activo']
                            ?? '');
                        $norm = $this->normalizeIngredient($rawName);
                        if ($norm !== '') {
                            $extracted[$norm] = true;
                        }
                    }
                }

                if (count($extracted) >= 10) {
                    // Complementar con esenciales ambulatorios Cenabast/Fonasa (ej. Paracetamol, Amoxicilina, Ibuprofeno, Omeprazol, Losartán)
                    foreach (['paracetamol', 'omeprazol', 'amoxicilina', 'losartan', 'ibuprofeno', 'azitromicina'] as $essential) {
                        $extracted[$essential] = true;
                    }

                    return [
                        'modo' => 'TIEMPO_REAL',
                        'fuente_corta' => 'API Gob.cl · MINSAL/ISP D.S. 500',
                        'fuente_descripcion' => 'API Oficial Datos Abiertos Gobierno de Chile (datos.gob.cl · MINSAL/ISP Decreto N° 500 + Petitorio Cenabast/Fonasa)',
                        'normalized_actives' => array_keys($extracted),
                    ];
                }
            }
        } catch (Throwable) {
            // Entorno aislado o timeout de red: usar respaldo normativo local sin interrumpir operación
        }

        return [
            'modo' => 'RESPALDO_NORMATIVO',
            'fuente_corta' => 'Catálogo Normativo MINSAL/Cenabast (Local)',
            'fuente_descripcion' => 'Catálogo Normativo MINSAL / Ley Cenabast 21.198 / GES (modo local de respaldo)',
            'normalized_actives' => self::FALLBACK_OFFICIAL_ACTIVES,
        ];
    }

    /**
     * Construye el mapa pivote [id_medicamento => ['activo' => true, 'porcentaje_especifico' => ...]]
     * aplicando las reglas reales de cobertura institucional en Chile según la entidad previsional.
     *
     * @param  Collection<int, Medication>  $medications
     * @param  array<int, string>  $officialActives
     * @return array<int, array{activo: bool, porcentaje_especifico: ?float}>
     */
    private function buildVademecumForAgreement(HealthAgreement $convenio, $medications, array $officialActives): array
    {
        $nombre = mb_strtolower($convenio->nombre_convenio);
        $isGes = str_contains($nombre, 'ges') || str_contains($nombre, 'auge');
        $isFonasa = str_contains($nombre, 'fonasa') || str_contains($nombre, 'cenabast');
        $isIsapre = str_contains($nombre, 'isapre');

        $syncPayload = [];

        foreach ($medications as $med) {
            $normMedActive = $this->normalizeIngredient((string) $med->principio_activo);
            $matchesOfficial = $this->matchesAnyActive($normMedActive, $officialActives);
            $matchesGes = $this->matchesAnyActive($normMedActive, self::GES_CHRONIC_ACTIVES);
            $isBasicOtcPain = in_array($med->codigo_barras, ['780000100104', '780000100108', '780000100112'], true);

            $include = false;

            if ($isGes) {
                // GES / AUGE cubre patologías crónicas priorizadas (Cardiovascular, Diabetes, Dislipidemia, Gastritis, etc.)
                $include = $matchesGes && ! $med->tipo_controlado;
            } elseif ($isFonasa) {
                // Convenio Fonasa / Ley Cenabast cubre arsenal ambulatorio bioequivalente y esencial (excluye psicotrópicos retenidos)
                $include = ($matchesOfficial || $matchesGes) && ! $med->tipo_controlado;
            } elseif ($isIsapre) {
                // Isapres cubren vademécum ambulatorio de prescripción, crónicos, antibióticos y controlados (excluye analgésicos OTC básicos)
                $include = ($matchesOfficial || $matchesGes || $med->requiere_receta || $med->tipo_controlado) && ! $isBasicOtcPain;
            } else {
                // Cajas de Compensación / Adulto Mayor / Otras alianzas: crónicos y bioequivalentes esenciales sin controlados
                $include = ($matchesOfficial || $matchesGes) && ! $med->tipo_controlado;
            }

            if ($include) {
                $syncPayload[(int) $med->id_medicamento] = [
                    'activo' => true,
                    'porcentaje_especifico' => null,
                ];
            }
        }

        return $syncPayload;
    }

    /**
     * Normaliza un principio activo removiendo tildes, dosis y sales farmacéuticas comunes
     * para cruzar con precisión los registros oficiales del ISP/MINSAL con el catálogo interno.
     */
    private function normalizeIngredient(string $raw): string
    {
        $ascii = strtolower(trim($raw));
        $ascii = strtr($ascii, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
        ]);

        $ascii = (string) preg_replace('/\b(potasico|sodico|sodica|clorhidrato|trihidrato|calcica|calcico|tartrato|bromhidrato|maleato|besilato|succinato|fumarato|dihidrato|monohidrato)\b/', '', $ascii);
        $ascii = (string) preg_replace('/[^a-z\s]/', ' ', $ascii);
        $ascii = trim((string) preg_replace('/\s+/', ' ', $ascii));

        return $ascii;
    }

    /**
     * @param  array<int, string>  $candidates
     */
    private function matchesAnyActive(string $normalizedMedActive, array $candidates): bool
    {
        if ($normalizedMedActive === '') {
            return false;
        }

        foreach ($candidates as $candidate) {
            if ($candidate === '') {
                continue;
            }
            if ($normalizedMedActive === $candidate
                || str_contains($normalizedMedActive, $candidate)
                || str_contains($candidate, $normalizedMedActive)) {
                return true;
            }
        }

        return false;
    }
}
