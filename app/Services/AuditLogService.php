<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * ============================================================================
 * SERVICIO DE AUDITORÍA FORENSE: AuditLogService (Persistencia Documental NoSQL)
 * ============================================================================
 * Gestiona la bitácora inmutable de eventos del sistema (inicios de sesión,
 * cambios de turno por PIN, modificaciones de inventario/usuarios y firmas ISP).
 * Implementa encadenamiento criptográfico SHA-256 donde cada registro incluye
 * el sello del bloque anterior ('previous_hash').
 */
class AuditLogService
{
    /* ------------------------------------------------------------------------
     * BLOQUE 1: Configuración del Archivo Documental JSON (Producción vs Pruebas)
     * ------------------------------------------------------------------------ */
    private const COLLECTION_PATH = 'mongodb_audit_logs.json';

    private const TESTING_COLLECTION_PATH = 'mongodb_audit_logs_testing.json';

    private function getDiskName(): string
    {
        return app()->environment('testing')
            ? 'local'
            : (string) config('filesystems.audit_disk', 'local');
    }

    private function getCollectionPath(): string
    {
        return app()->environment('testing')
            ? self::TESTING_COLLECTION_PATH
            : self::COLLECTION_PATH;
    }

    /* ------------------------------------------------------------------------
     * BLOQUE 2: Registro Inmutable de Autorización de Receta Retenida ISP
     * Sella criptográficamente con SHA-256 la firma del Químico Farmacéutico.
     * ------------------------------------------------------------------------ */
    public function recordIspAuthorization(
        User $qfUser,
        array $datosDispensacion,
        ?string $ipOrigen = null,
        ?string $userAgent = null,
        string $terminalId = 'POS-BOX-01'
    ): array {
        $timestamp = now()->timezone(config('app.timezone', 'America/Santiago'))->toIso8601String();
        $ip = $ipOrigen ?? request()?->ip() ?? '192.168.10.15';
        $ua = $userAgent ?? request()?->userAgent() ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) FarmaNetPOS/2.4.1';

        return $this->withExclusiveLock(function () use ($qfUser, $datosDispensacion, $timestamp, $ip, $ua, $terminalId) {
            $existing = $this->readRawDocuments();
            $previousHash = $this->getLastHash($existing);

            $dispensacionNormalizada = [
                'folio_receta' => $datosDispensacion['folio_receta'] ?? '',
                'rut_paciente' => $datosDispensacion['rut_paciente'] ?? '',
                'rut_medico' => $datosDispensacion['rut_medico'] ?? '',
                'medicamento' => $datosDispensacion['medicamento'] ?? '',
                'lote_codigo' => $datosDispensacion['lote_codigo'] ?? '',
            ];

            $hashBloque = $this->computeBlockHash([
                'evento' => 'AUTORIZACION_RECETA_ISP',
                'marca_tiempo' => $timestamp,
                'rut_actor' => $qfUser->rut,
                'datos_dispensacion' => $dispensacionNormalizada,
                'ip_origen' => $ip,
                'previous_hash' => $previousHash,
            ]);

            $document = [
                '_id' => bin2hex(random_bytes(12)),
                'evento' => 'AUTORIZACION_RECETA_ISP',
                'marca_tiempo' => $timestamp,
                'usuario_qf' => [
                    'id_usuario' => $qfUser->id_usuario,
                    'rut' => $qfUser->rut,
                    'nombre' => $qfUser->nombre_completo,
                ],
                'datos_dispensacion' => $dispensacionNormalizada,
                'contexto_red' => [
                    'ip_origen' => $ip,
                    'user_agent' => $ua,
                    'terminal_id' => $terminalId,
                ],
                'previous_hash' => $previousHash,
                'hash_bloque' => $hashBloque,
            ];

            $this->appendDocument($document, $existing);

            return $document;
        });
    }

    /* ------------------------------------------------------------------------
     * BLOQUE 3: Registro General de Eventos de Seguridad, Sesiones y Modificaciones
     * Guarda quién ejecutó la acción, cuándo, desde qué IP y calcula el hash encadenado.
     * ------------------------------------------------------------------------ */
    public function recordSecurityEvent(string $evento, array $detalles = [], ?User $user = null): array
    {
        $timestamp = now()->timezone(config('app.timezone', 'America/Santiago'))->toIso8601String();
        $ip = request()?->ip() ?? '192.168.10.15';
        $ua = request()?->userAgent() ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) FarmaNetPOS/2.4.1';

        return $this->withExclusiveLock(function () use ($evento, $detalles, $user, $timestamp, $ip, $ua) {
            $existing = $this->readRawDocuments();
            $previousHash = $this->getLastHash($existing);

            $hashBloque = $this->computeBlockHash([
                'evento' => $evento,
                'marca_tiempo' => $timestamp,
                'rut_actor' => $user?->rut ?? 'N/A',
                'datos_dispensacion' => $detalles,
                'ip_origen' => $ip,
                'previous_hash' => $previousHash,
            ]);

            $document = [
                '_id' => bin2hex(random_bytes(12)),
                'evento' => $evento,
                'marca_tiempo' => $timestamp,
                'usuario_qf' => [
                    'id_usuario' => $user?->id_usuario ?? 0,
                    'rut' => $user?->rut ?? 'N/A',
                    'nombre' => $user?->nombre_completo ?? 'No autenticado',
                ],
                'datos_dispensacion' => $detalles,
                'contexto_red' => [
                    'ip_origen' => $ip,
                    'user_agent' => $ua,
                    'terminal_id' => 'POS-BOX-01',
                ],
                'previous_hash' => $previousHash,
                'hash_bloque' => $hashBloque,
            ];

            $this->appendDocument($document, $existing);

            return $document;
        });
    }

    /* ------------------------------------------------------------------------
     * BLOQUE 4: Verificación Criptográfica SHA-256 de la Cadena de Bloques
     * Recorre todos los registros desde el bloque GENESIS comprobando que ningún
     * dato haya sido alterado o eliminado manualmente fuera del sistema.
     * ------------------------------------------------------------------------ */
    public function verifyChainIntegrity(): bool
    {
        return $this->getIntegrityReport()['is_valid'];
    }

    /**
     * Analiza bloque por bloque la bitácora para detectar exactamente qué registro fue alterado
     * o si se eliminó algún evento de la secuencia.
     *
     * @return array{
     *     is_valid: bool,
     *     compromised_ids: array<int, string>,
     *     compromised_count: int,
     *     first_failure_detail: ?string
     * }
     */
    public function getIntegrityReport(): array
    {
        $documents = $this->readRawDocuments();
        $expectedPrev = 'GENESIS';
        $compromisedIds = [];
        $firstFailureDetail = null;

        foreach ($documents as $idx => $doc) {
            if (! is_array($doc)) {
                $compromisedIds[] = 'unknown_'.$idx;
                $firstFailureDetail ??= 'Formato de registro corrupto en la posición #'.($idx + 1);

                continue;
            }

            $docId = (string) ($doc['_id'] ?? ('idx_'.$idx));
            $chainBroken = ($doc['previous_hash'] ?? null) !== $expectedPrev;

            $recalculated = $this->computeBlockHash([
                'evento' => $doc['evento'] ?? '',
                'marca_tiempo' => $doc['marca_tiempo'] ?? '',
                'rut_actor' => $doc['usuario_qf']['rut'] ?? 'N/A',
                'datos_dispensacion' => $doc['datos_dispensacion'] ?? [],
                'ip_origen' => $doc['contexto_red']['ip_origen'] ?? '',
                'previous_hash' => $doc['previous_hash'] ?? '',
            ]);

            $hashMismatch = ! hash_equals($recalculated, (string) ($doc['hash_bloque'] ?? ''));

            if ($chainBroken || $hashMismatch) {
                $compromisedIds[] = $docId;
                if ($firstFailureDetail === null) {
                    $eventoStr = $this->getEventTitle((string) ($doc['evento'] ?? 'EVENTO'));
                    $usuarioStr = (string) ($doc['usuario_qf']['nombre'] ?? 'Desconocido');
                    $motivo = $hashMismatch
                        ? 'los datos del registro fueron modificados manualmente'
                        : 'se eliminó o alteró un registro previo de la secuencia';
                    $firstFailureDetail = "Registro '{$eventoStr}' ({$usuarioStr}): {$motivo}.";
                }
            }

            $expectedPrev = (string) ($doc['hash_bloque'] ?? '');
        }

        return [
            'is_valid' => empty($compromisedIds),
            'compromised_ids' => $compromisedIds,
            'compromised_count' => count($compromisedIds),
            'first_failure_detail' => $firstFailureDetail,
        ];
    }

    /* ------------------------------------------------------------------------
     * BLOQUE 5: Consulta, Filtrado Multicriterio y Clasificación de Logs
     * Permite filtrar por ámbito (sesiones, modificaciones, seguridad), usuario y fechas.
     * ------------------------------------------------------------------------ */
    public function getLogs(): array
    {
        return array_reverse($this->readRawDocuments());
    }

    /**
     * Filtra los registros de auditoría según categoría (sesiones, modificaciones, seguridad),
     * funcionario (RUN o nombre), búsqueda libre y rango de fechas.
     *
     * @param  array{categoria?: string, usuario?: string, q?: string, fecha_desde?: string, fecha_hasta?: string}  $filters
     */
    public function getFilteredLogs(array $filters = []): array
    {
        $logs = $this->getLogs();

        $categoria = strtolower(trim((string) ($filters['categoria'] ?? 'todos')));
        $usuario = trim((string) ($filters['usuario'] ?? ''));
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $fechaDesde = trim((string) ($filters['fecha_desde'] ?? ''));
        $fechaHasta = trim((string) ($filters['fecha_hasta'] ?? ''));

        $tz = config('app.timezone', 'America/Santiago');

        return array_values(array_filter($logs, function (array $doc) use ($categoria, $usuario, $search, $fechaDesde, $fechaHasta, $tz) {
            $evento = (string) ($doc['evento'] ?? '');

            if ($categoria !== '' && $categoria !== 'todos' && ! $this->matchesCategory($evento, $categoria)) {
                return false;
            }

            if ($usuario !== '') {
                $rutDoc = (string) ($doc['usuario_qf']['rut'] ?? '');
                $idDoc = (string) ($doc['usuario_qf']['id_usuario'] ?? '');
                $nombreDoc = (string) ($doc['usuario_qf']['nombre'] ?? '');

                if (
                    strcasecmp($rutDoc, $usuario) !== 0
                    && $idDoc !== $usuario
                    && mb_stripos($nombreDoc, $usuario) === false
                ) {
                    return false;
                }
            }

            if ($fechaDesde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaDesde)) {
                $docDate = isset($doc['marca_tiempo'])
                    ? Carbon::parse($doc['marca_tiempo'])->timezone($tz)->toDateString()
                    : '';
                if ($docDate === '' || $docDate < $fechaDesde) {
                    return false;
                }
            }

            if ($fechaHasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaHasta)) {
                $docDate = isset($doc['marca_tiempo'])
                    ? Carbon::parse($doc['marca_tiempo'])->timezone($tz)->toDateString()
                    : '';
                if ($docDate === '' || $docDate > $fechaHasta) {
                    return false;
                }
            }

            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $evento,
                    str_replace('_', ' ', $evento),
                    $doc['usuario_qf']['nombre'] ?? '',
                    $doc['usuario_qf']['rut'] ?? '',
                    $this->formatEventDetails($doc),
                    $doc['contexto_red']['ip_origen'] ?? '',
                ]));

                if (mb_strpos($haystack, $search) === false) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * Determina si un código de evento pertenece a la categoría solicitada.
     */
    public function matchesCategory(string $evento, string $categoria): bool
    {
        $eventoUpper = strtoupper($evento);

        $eventosSesion = [
            'LOGIN_EXITOSO',
            'LOGIN_FALLIDO',
            'CAMBIO_SESION_TURNO_PIN',
            'CAMBIO_SESION_PIN_INVALIDO',
            'CIERRE_SESION',
        ];

        $eventosSeguridad = [
            'LOGIN_FALLIDO',
            'CAMBIO_SESION_PIN_INVALIDO',
            'MFA_PIN_QF_FALLIDO',
            'FIRMA_QF_PIN_INVALIDO',
            'ACCESO_NO_AUTORIZADO_RBAC_403',
            'CAMBIO_CONTRASENA_FALLIDO',
            'CAMBIO_PIN_QF_FALLIDO',
            'BLOQUEO_SOD_MODIFICACION_PIN_QF',
            'BLOQUEO_IDOR_PERFIL_AJENO',
            'BLOQUEO_IDOR_COMPROBANTE_AJENO',
            'BLOQUEO_IDOR_MANIPULACION_URL',
            'BLOQUEO_EXCEPCION_INTEGRIDAD_BD',
            'INTENTO_RECUPERACION_CUENTA_INVALIDA',
            'RESTABLECIMIENTO_CLAVE_TOKEN_INVALIDO',
            'RECUPERACION_CLAVE_BLOQUEADA_INTENTOS',
        ];

        return match (strtolower($categoria)) {
            'sesiones' => in_array($eventoUpper, $eventosSesion, true),
            'seguridad' => in_array($eventoUpper, $eventosSeguridad, true),
            'modificaciones' => ! in_array($eventoUpper, $eventosSesion, true) && ! in_array($eventoUpper, $eventosSeguridad, true),
            default => true,
        };
    }

    /**
     * Retorna la etiqueta legible de la categoría del evento para vistas y reportes exportables.
     */
    public function getCategoryLabel(string $evento): string
    {
        $eventoUpper = strtoupper($evento);

        if (in_array($eventoUpper, ['LOGIN_EXITOSO', 'CAMBIO_SESION_TURNO_PIN', 'CIERRE_SESION'], true)) {
            return 'Sesión y Acceso';
        }

        if (in_array($eventoUpper, [
            'LOGIN_FALLIDO',
            'CAMBIO_SESION_PIN_INVALIDO',
            'MFA_PIN_QF_FALLIDO',
            'FIRMA_QF_PIN_INVALIDO',
            'ACCESO_NO_AUTORIZADO_RBAC_403',
            'CAMBIO_CONTRASENA_FALLIDO',
            'CAMBIO_PIN_QF_FALLIDO',
            'BLOQUEO_SOD_MODIFICACION_PIN_QF',
            'BLOQUEO_IDOR_PERFIL_AJENO',
            'BLOQUEO_IDOR_COMPROBANTE_AJENO',
            'BLOQUEO_IDOR_MANIPULACION_URL',
            'BLOQUEO_EXCEPCION_INTEGRIDAD_BD',
            'INTENTO_RECUPERACION_CUENTA_INVALIDA',
            'RESTABLECIMIENTO_CLAVE_TOKEN_INVALIDO',
            'RECUPERACION_CLAVE_BLOQUEADA_INTENTOS',
        ], true)) {
            return 'Seguridad';
        }

        return 'Modificación';
    }

    /**
     * Traduce el código técnico del evento a una descripción formal de farmacia privada.
     */
    public function getEventTitle(string $evento): string
    {
        $eventoUpper = strtoupper($evento);

        return match ($eventoUpper) {
            'LOGIN_EXITOSO' => 'Inicio de sesión en terminal',
            'LOGIN_FALLIDO' => 'Intento fallido de inicio de sesión',
            'CAMBIO_SESION_TURNO_PIN' => 'Cambio de operador con PIN',
            'CAMBIO_SESION_PIN_INVALIDO' => 'PIN inválido en cambio de operador',
            'CIERRE_SESION' => 'Cierre de sesión',
            'CAMBIO_CONTRASENA_PERFIL' => 'Cambio de contraseña personal',
            'CAMBIO_CONTRASENA_FALLIDO' => 'Intento fallido de cambio de contraseña',
            'SOLICITUD_RECUPERACION_CLAVE' => 'Solicitud de enlace de recuperación de contraseña',
            'INTENTO_RECUPERACION_CUENTA_INVALIDA' => 'Intento de recuperación en cuenta inexistente o inactiva',
            'RESTABLECIMIENTO_CLAVE_EXITOSO' => 'Restablecimiento exitoso de contraseña por correo',
            'RESTABLECIMIENTO_CLAVE_TOKEN_INVALIDO' => 'Bloqueo por enlace de recuperación inválido o expirado',
            'RESTABLECIMIENTO_CLAVE_POR_ADMIN' => 'Restablecimiento administrativo a clave temporal',
            'RECUPERACION_CLAVE_BLOQUEADA_INTENTOS' => 'Código OTP anulado tras máximo de intentos fallidos',
            'SOLICITUD_DESBLOQUEO_ADMIN' => 'Solicitud formal de restablecimiento enviada a Administración',
            'ACTUALIZACION_PERFIL_PROPIO' => 'Actualización de credenciales personales',
            'ACTUALIZACION_PIN_FIRMA_QF' => 'Actualización de PIN sanitario Q.F.',
            'CAMBIO_PIN_QF_FALLIDO' => 'Intento fallido de cambio de PIN Q.F.',
            'BLOQUEO_SOD_MODIFICACION_PIN_QF' => 'Bloqueo SoD: intento de alterar PIN Q.F.',
            'ACTIVACION_PRIMER_INGRESO_CLAVE' => 'Activación de contraseña en primer ingreso',
            'BLOQUEO_IDOR_PERFIL_AJENO' => 'Bloqueo Anti-IDOR: intento de ver perfil ajeno por URL',
            'BLOQUEO_IDOR_COMPROBANTE_AJENO' => 'Bloqueo Anti-IDOR: intento de ver comprobante ajeno por URL',
            'BLOQUEO_IDOR_MANIPULACION_URL' => 'Bloqueo Anti-IDOR: manipulación de ID en URL',
            'AUTORIZACION_RECETA_ISP' => 'Autorización de receta retenida ISP',
            'RECHAZO_RECETA_ISP' => 'Rechazo sanitario de receta retenida',
            'FIRMA_QF_PIN_INVALIDO' => 'PIN Q.F. inválido en firma sanitaria',
            'MFA_PIN_QF_FALLIDO' => 'Validación PIN Q.F. rechazada',
            'INGRESO_REMESA_LOTE' => 'Recepción e ingreso de lote a stock',
            'TRASPASO_BODEGA_A_VITRINA' => 'Traspaso FEFO de Bodega a Vitrina',
            'RETIRO_VITRINA_A_BODEGA' => 'Retiro de stock de Vitrina a Bodega',
            'BAJA_SANITARIA_POR_CADUCIDAD' => 'Baja sanitaria de lote (D.S. 466)',
            'HABILITACION_LOTE_INVENTARIO' => 'Rehabilitación sanitaria de lote',
            'ADQUISICION_NUEVO_MEDICAMENTO' => 'Alta de medicamento en catálogo',
            'ACTUALIZACION_MEDICAMENTO_CATALOGO' => 'Modificación de ficha de medicamento',
            'ACTUALIZACION_IMAGEN_PRODUCTO' => 'Actualización de fotografía de producto',
            'CAMBIO_RESTRICCION_RECETA_ISP' => 'Cambio de condición de receta ISP',
            'CREACION_CONVENIO_SALUD' => 'Alta de convenio de salud',
            'ACTUALIZACION_CONVENIO_SALUD' => 'Modificación de convenio de salud',
            'HABILITACION_CONVENIO_SALUD' => 'Habilitación de convenio de salud',
            'DESHABILITACION_CONVENIO_SALUD' => 'Suspensión de convenio de salud',
            'SINCRONIZACION_OFICIAL_CONVENIOS' => 'Sincronización oficial en línea de convenios de salud',
            'CREACION_USUARIO_RBAC' => 'Registro de nuevo funcionario',
            'ACTUALIZACION_DATOS_PERSONAL' => 'Modificación de ficha de funcionario',
            'MODIFICACION_PRIVILEGIOS_RBAC' => 'Cambio de cargo / rol asignado',
            'REACTIVACION_PERSONAL_FARMACIA' => 'Habilitación de cuenta de personal',
            'BAJA_PERSONAL_FARMACIA' => 'Baja de cuenta de personal',
            'CONFIGURACION_ACCESO_RAPIDO_TERMINAL' => 'Asignación en panel de cambio rápido',
            'ACTUALIZACION_PANEL_CAMBIO_USUARIO' => 'Actualización de nómina y PINs de turno',
            'ACTUALIZACION_PROMOCION_BELLEZA' => 'Actualización de promoción 2x1 en belleza',
            'INSCRIPCION_CLIENTE_FIDELIZACION' => 'Inscripción de cliente en Club FarmaNet',
            'ACTUALIZACION_CLIENTE_FIDELIZACION' => 'Actualización de ficha y consentimiento de cliente',
            'ESTADO_CLIENTE_FIDELIZACION' => 'Cambio de estado de afiliación de cliente',
            'ENVIO_CAMPANA_OFERTAS_CLUB' => 'Despacho de campaña promocional a suscriptores Opt-in',
            'COMPROBANTE_ENVIADO_CORREO' => 'Envío de comprobante por correo electrónico',
            'RECERTIFICACION_BITACORA_AUDITORIA' => 'Recertificación SHA-256 de bitácora forense',
            'BLOQUEO_EXCEPCION_INTEGRIDAD_BD' => 'Bloqueo por validación de integridad en BD',
            'ACCESO_NO_AUTORIZADO_RBAC_403' => 'Acceso denegado por política RBAC',
            default => ucfirst(strtolower(str_replace('_', ' ', $eventoUpper))),
        };
    }

    /**
     * Formatea los detalles del documento de auditoría en texto claro para tablas, Excel, CSV y PDF.
     */
    public function formatEventDetails(array $doc): string
    {
        $detalles = $doc['datos_dispensacion'] ?? [];
        if (! is_array($detalles) || empty($detalles)) {
            return 'Registro estándar del sistema';
        }

        $evento = strtoupper((string) ($doc['evento'] ?? ''));

        if ($evento === 'AUTORIZACION_RECETA_ISP') {
            $partes = [];
            if (! empty($detalles['folio_receta'])) {
                $partes[] = 'Folio: '.$detalles['folio_receta'];
            }
            if (! empty($detalles['medicamento'])) {
                $partes[] = 'Med: '.$detalles['medicamento'];
            }
            if (! empty($detalles['lote_codigo'])) {
                $partes[] = 'Lote: '.$detalles['lote_codigo'];
            }
            if (! empty($detalles['rut_paciente'])) {
                $partes[] = 'Paciente: '.$detalles['rut_paciente'];
            }

            return implode(' | ', $partes);
        }

        $etiquetas = [
            'rol' => 'Rol',
            'usuario' => 'Usuario',
            'rut' => 'RUN',
            'rut_intentado' => 'RUN intentado',
            'usuario_destino' => 'Usuario destino',
            'rut_destino' => 'RUN destino',
            'rol_destino' => 'Rol destino',
            'usuario_afectado' => 'RUN afectado',
            'nuevo_usuario_rut' => 'Nuevo RUN',
            'nombre' => 'Nombre',
            'email' => 'Correo',
            'rol_anterior' => 'Rol anterior',
            'rol_nuevo' => 'Rol nuevo',
            'nuevo_estado' => 'Estado',
            'activo' => 'Activo',
            'acceso_rapido' => 'Acceso rápido',
            'designado_en_acceso_rapido' => 'Acceso rápido',
            'total_designados' => 'Total designados',
            'nombre_convenio' => 'Convenio',
            'porcentaje_descuento' => '% Descuento',
            'nombre_comercial' => 'Medicamento',
            'medicamento' => 'Medicamento',
            'lote_codigo' => 'Lote',
            'ubicacion' => 'Ubicación',
            'ubicacion_origen' => 'Ubicación',
            'cantidad' => 'Cantidad',
            'cantidad_inicial' => 'Cant. inicial',
            'cantidad_retirada' => 'Cant. retirada',
            'cantidad_traspasada' => 'Cant. traspasada',
            'motivo' => 'Motivo',
            'motivo_baja' => 'Motivo baja',
            'folio_receta' => 'Folio receta',
            'detalle' => 'Detalle',
            'cambio_password' => 'Cambio contraseña',
            'ruta' => 'Ruta',
            'roles_requeridos' => 'Roles req.',
        ];

        $partes = [];
        foreach ($detalles as $key => $val) {
            if (is_array($val)) {
                $valStr = implode(', ', array_map('strval', $val));
            } elseif (is_bool($val)) {
                $valStr = $val ? 'Sí' : 'No';
            } elseif ($val === null || $val === '') {
                continue;
            } else {
                $valStr = (string) $val;
            }

            $label = $etiquetas[$key] ?? ucfirst(str_replace('_', ' ', (string) $key));
            $partes[] = "{$label}: {$valStr}";
        }

        return ! empty($partes) ? implode(' | ', $partes) : 'Operación registrada';
    }

    public function clearLogs(): void
    {
        $this->withExclusiveLock(function (): void {
            Storage::disk($this->getDiskName())->put($this->getCollectionPath(), json_encode([], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        });
    }

    /**
     * Recalcula y normaliza los sellos SHA-256 (previous_hash y hash_bloque) de toda la bitácora actual.
     * Útil para migrar registros antiguos sin previous_hash o para recertificar la bitácora tras una auditoría.
     */
    public function resealChain(?User $adminUser = null): int
    {
        $count = $this->withExclusiveLock(function (): int {
            $documents = $this->readRawDocuments();
            $expectedPrev = 'GENESIS';
            $normalized = [];

            foreach ($documents as $doc) {
                if (! is_array($doc)) {
                    continue;
                }

                $doc['previous_hash'] = $expectedPrev;
                $doc['hash_bloque'] = $this->computeBlockHash([
                    'evento' => $doc['evento'] ?? '',
                    'marca_tiempo' => $doc['marca_tiempo'] ?? '',
                    'rut_actor' => $doc['usuario_qf']['rut'] ?? 'N/A',
                    'datos_dispensacion' => $doc['datos_dispensacion'] ?? [],
                    'ip_origen' => $doc['contexto_red']['ip_origen'] ?? '',
                    'previous_hash' => $expectedPrev,
                ]);

                $expectedPrev = $doc['hash_bloque'];
                $normalized[] = $doc;
            }

            Storage::disk($this->getDiskName())->put(
                $this->getCollectionPath(),
                json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );

            return count($normalized);
        });

        if ($adminUser) {
            $this->recordSecurityEvent('RECERTIFICACION_BITACORA_AUDITORIA', [
                'registros_normalizados' => $count,
                'detalle' => 'Cadena criptográfica SHA-256 verificada y resellada por Administración',
            ], $adminUser);
        }

        return $count;
    }

    /**
     * Ejecuta una operación de escritura documental bajo cerrojo exclusivo (LOCK_EX)
     * para impedir condiciones de carrera sobre el encadenamiento SHA-256.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withExclusiveLock(callable $callback): mixed
    {
        $diskName = $this->getDiskName();
        if (config("filesystems.disks.{$diskName}.driver") !== 'local') {
            return $callback();
        }

        $lockPath = Storage::disk($diskName)->path($this->getCollectionPath().'.lock');
        $dir = dirname($lockPath);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $handle = @fopen($lockPath, 'c+');
        if ($handle === false) {
            return $callback();
        }

        try {
            flock($handle, LOCK_EX);

            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function readRawDocuments(): array
    {
        $disk = Storage::disk($this->getDiskName());
        $path = $this->getCollectionPath();
        if (! $disk->exists($path)) {
            return [];
        }

        $raw = $disk->get($path);
        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function getLastHash(array $documents): string
    {
        if (empty($documents)) {
            return 'GENESIS';
        }

        $last = end($documents);

        return is_array($last) && ! empty($last['hash_bloque'])
            ? (string) $last['hash_bloque']
            : 'GENESIS';
    }

    private function computeBlockHash(array $payload): string
    {
        return hash('sha256', (string) json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    private function appendDocument(array $document, ?array $existing = null): void
    {
        $path = $this->getCollectionPath();
        $docs = $existing ?? $this->readRawDocuments();
        $docs[] = $document;

        Storage::disk($this->getDiskName())->put(
            $path,
            json_encode($docs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }
}
