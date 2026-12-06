<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\HealthAgreement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ============================================================================
 * SERVICIO DE DOMINIO: CustomerLoyaltyService (Afiliación & Switch Previsional)
 * ============================================================================
 * Gestiona la identificación de clientes en Punto de Venta, la simulación del
 * Switch Previsional en línea (tipo IMed / Cajas / Isapres / Fonasa) y el alta
 * con consentimiento explícito (Ley 19.628 / Ley 21.719).
 */
class CustomerLoyaltyService
{
    public const CLUB_AGREEMENT_NAME = 'Club FarmaNet Preferente';

    public function __construct(private readonly AuditLogService $auditLogService) {}

    /**
     * Consulta un RUT chileno (Módulo 11) combinando:
     * 1. Base interna de afiliados de la farmacia (tabla 'clientes').
     * 2. Simulador determinístico de Switch Previsional externo (tipo IMed) para RUTs no inscritos.
     *
     * @return array<string, mixed>
     */
    public function lookupByRut(string $rawRut): array
    {
        if (! RutValidator::validate($rawRut)) {
            throw new RuntimeException('El RUT ingresado no es válido (verifique dígitos y dígito verificador Módulo 11).', 422);
        }

        $formattedRut = RutValidator::format($rawRut);

        $customer = Customer::with('convenio')->where('rut', $formattedRut)->first();

        if ($customer) {
            if (! $customer->activo) {
                return [
                    'rut' => $formattedRut,
                    'status' => 'inactivo',
                    'found_in_club' => true,
                    'message' => 'La ficha del cliente se encuentra deshabilitada en el sistema.',
                    'customer' => null,
                    'convenio' => null,
                ];
            }

            $convenio = ($customer->convenio && $customer->convenio->esta_vigente)
                ? $customer->convenio
                : null;

            return [
                'rut' => $formattedRut,
                'status' => 'afiliado',
                'found_in_club' => true,
                'fuente' => 'Base Club FarmaNet Pro',
                'message' => $convenio
                    ? "Cliente afiliado verificado. Convenio activo: {$convenio->nombre_convenio} (".number_format($convenio->porcentaje_descuento, 0).'%).'
                    : 'Cliente afiliado verificado (sin convenio con descuento porcentual activo).',
                'customer' => [
                    'id_cliente' => $customer->id_cliente,
                    'rut' => $customer->rut,
                    'nombre_completo' => $customer->nombre_completo,
                    'email' => $customer->email,
                    'telefono' => $customer->telefono,
                    'alianza_asociacion' => $customer->alianza_asociacion ?: 'Club FarmaNet',
                    'acepta_ofertas' => $customer->acepta_ofertas,
                ],
                'convenio' => $convenio ? [
                    'id_convenio' => $convenio->id_convenio,
                    'nombre_convenio' => $convenio->nombre_convenio,
                    'porcentaje_descuento' => (float) $convenio->porcentaje_descuento,
                    'aplica_todo_catalogo' => (bool) $convenio->aplica_todo_catalogo,
                ] : null,
            ];
        }

        return $this->simulateExternalSwitchLookup($formattedRut);
    }

    /**
     * Simula la consulta en línea a un Switch Previsional / Padrón de Alianzas (tipo IMed)
     * de manera determinística por RUT para demostraciones realistas en vivo.
     *
     * @return array<string, mixed>
     */
    public function simulateExternalSwitchLookup(string $formattedRut): array
    {
        $vigentes = HealthAgreement::vigentes()
            ->where('porcentaje_descuento', '>', 0)
            ->where('nombre_convenio', '!=', self::CLUB_AGREEMENT_NAME)
            ->orderBy('id_convenio')
            ->get();

        $hashSeed = abs((int) crc32($formattedRut));
        $txCode = 'IMED-'.strtoupper(substr(hash('sha256', 'FARMANET-SWITCH-'.$formattedRut), 0, 8));

        // 25% de los RUTs no inscritos figuran como Particular sin convenio externo (invitando a unirse al Club FarmaNet)
        if ($vigentes->isEmpty() || ($hashSeed % 4) === 0) {
            $clubConvenio = HealthAgreement::vigentes()
                ->where('nombre_convenio', self::CLUB_AGREEMENT_NAME)
                ->first();

            return [
                'rut' => $formattedRut,
                'status' => 'sin_convenio_externo',
                'found_in_club' => false,
                'fuente' => 'Switch Previsional IMed (Simulado)',
                'codigo_transaccion' => $txCode,
                'message' => $clubConvenio
                    ? "Sin convenio previsional externo para {$formattedRut}. Puede inscribirlo gratis en {$clubConvenio->nombre_convenio} (".number_format($clubConvenio->porcentaje_descuento, 0).'% dcto.) o continuar como Particular.'
                    : "No se registran convenios externos para {$formattedRut}. Puede inscribirlo en el Club de la farmacia.",
                'customer' => null,
                'convenio' => null,
                'convenio_club_sugerido' => $clubConvenio ? [
                    'id_convenio' => $clubConvenio->id_convenio,
                    'nombre_convenio' => $clubConvenio->nombre_convenio,
                    'porcentaje_descuento' => (float) $clubConvenio->porcentaje_descuento,
                ] : null,
            ];
        }

        /** @var HealthAgreement $matched */
        $matched = $vigentes->values()->get($hashSeed % $vigentes->count());
        $alianzaSugerida = str_starts_with($matched->nombre_convenio, 'Isapre')
            ? 'Padrón Isapre en Línea'
            : (str_starts_with($matched->nombre_convenio, 'Fonasa') ? 'Beneficiario Fonasa / Cenabast' : 'Alianza Salud Convenio');

        return [
            'rut' => $formattedRut,
            'status' => 'padron_externo',
            'found_in_club' => false,
            'fuente' => 'Switch Previsional IMed (Simulado)',
            'codigo_transaccion' => $txCode,
            'alianza_sugerida' => $alianzaSugerida,
            'message' => "Switch Previsional detectó cobertura activa: {$matched->nombre_convenio} (".number_format($matched->porcentaje_descuento, 0).'% bonificación). Puede aplicarlo directo a esta venta o vincular al cliente al Club FarmaNet.',
            'customer' => null,
            'convenio' => [
                'id_convenio' => $matched->id_convenio,
                'nombre_convenio' => $matched->nombre_convenio,
                'porcentaje_descuento' => (float) $matched->porcentaje_descuento,
                'aplica_todo_catalogo' => (bool) $matched->aplica_todo_catalogo,
            ],
        ];
    }

    /**
     * Inscribe o actualiza un cliente vinculado a la farmacia resguardando trazabilidad
     * de consentimiento promocional (Opt-in Ley 19.628 / Ley 21.719).
     *
     * @param  array<string, mixed>  $data
     */
    public function enrollOrUpdate(array $data, ?User $actor = null, string $origen = 'POS'): Customer
    {
        $rawRut = (string) ($data['rut'] ?? '');
        if (! RutValidator::validate($rawRut)) {
            throw new RuntimeException('El RUT del cliente no es válido (Módulo 11).', 422);
        }

        $formattedRut = RutValidator::format($rawRut);
        $aceptaOfertas = (bool) ($data['acepta_ofertas'] ?? false);
        $email = ! empty($data['email']) ? strtolower(trim((string) $data['email'])) : null;
        $telefono = ! empty($data['telefono']) ? trim((string) $data['telefono']) : null;

        $idConvenio = ! empty($data['id_convenio']) ? (int) $data['id_convenio'] : null;
        if ($idConvenio === null) {
            $idConvenio = HealthAgreement::vigentes()
                ->where('nombre_convenio', self::CLUB_AGREEMENT_NAME)
                ->value('id_convenio');
        }

        return DB::transaction(function () use ($formattedRut, $data, $aceptaOfertas, $email, $telefono, $idConvenio, $actor, $origen) {
            $existing = Customer::where('rut', $formattedRut)->lockForUpdate()->first();
            $isNew = $existing === null;

            if ($email !== null && $email !== '') {
                $emailConflict = Customer::whereRaw('LOWER(email) = ?', [$email])
                    ->when($existing, fn ($q) => $q->where('id_cliente', '!=', $existing->id_cliente))
                    ->lockForUpdate()
                    ->exists();
                if ($emailConflict) {
                    throw new RuntimeException("El correo electrónico {$email} ya se encuentra asociado a otro cliente.", 422);
                }
            }

            $fechaConsentimiento = $existing?->fecha_consentimiento;
            if ($aceptaOfertas && ! $fechaConsentimiento) {
                $fechaConsentimiento = now();
            } elseif (! $aceptaOfertas) {
                $fechaConsentimiento = null;
            }

            $payload = [
                'nombre_completo' => trim((string) $data['nombre_completo']),
                'email' => $email,
                'telefono' => $telefono,
                'id_convenio' => $idConvenio,
                'alianza_asociacion' => ! empty($data['alianza_asociacion'])
                    ? trim((string) $data['alianza_asociacion'])
                    : ($existing?->alianza_asociacion ?? 'Club FarmaNet'),
                'acepta_ofertas' => $aceptaOfertas,
                'fecha_consentimiento' => $fechaConsentimiento,
                'activo' => isset($data['activo']) ? (bool) $data['activo'] : ($existing?->activo ?? true),
            ];

            if ($isNew) {
                $customer = Customer::create($payload + [
                    'rut' => $formattedRut,
                    'origen_registro' => $origen,
                ]);
            } else {
                $existing->update($payload);
                $customer = $existing->fresh();
            }

            $customer->load('convenio');

            $this->auditLogService->recordSecurityEvent(
                $isNew ? 'INSCRIPCION_CLIENTE_FIDELIZACION' : 'ACTUALIZACION_CLIENTE_FIDELIZACION',
                [
                    'rut_cliente' => $customer->rut,
                    'nombre' => $customer->nombre_completo,
                    'convenio' => $customer->convenio?->nombre_convenio ?? 'Sin convenio',
                    'acepta_ofertas' => $customer->acepta_ofertas,
                    'origen' => $origen,
                ],
                $actor
            );

            return $customer;
        });
    }
}
