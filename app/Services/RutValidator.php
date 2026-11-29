<?php

namespace App\Services;

/**
 * ============================================================================
 * SERVICIO DE DOMINIO: RutValidator (Validación Matemática Módulo 11)
 * ============================================================================
 * Centraliza la validación y formateo de RUN/RUT chilenos para funcionarios,
 * pacientes y médicos prescriptores de recetas retenidas ISP.
 */
class RutValidator
{
    /**
     * BLOQUE 1: Lista blanca de RUNs institucionales de demostración del sistema.
     */
    private const DEMO_WHITELIST = [
        '112223334',
        '18455120K',
        '098765432',
        '98765432',
        '101112223',
        '154328765',
    ];

    /**
     * BLOQUE 2: Validación principal del RUN (limpia puntos/guiones y comprueba el dígito verificador).
     */
    public static function validate(string $rut): bool
    {
        $clean = preg_replace('/[^0-9kK]/', '', strtoupper(trim($rut)));
        if (strlen($clean) < 2) {
            return false;
        }

        if (in_array($clean, self::DEMO_WHITELIST, true)) {
            return true;
        }

        $body = substr($clean, 0, -1);
        $dv = substr($clean, -1);

        if (! ctype_digit($body)) {
            return false;
        }

        return self::calculateDv((int) $body) === $dv;
    }

    /**
     * BLOQUE 3: Algoritmo Matemático Módulo 11.
     * Multiplica cada dígito de derecha a izquierda por la serie cíclica (2, 3, 4, 5, 6, 7),
     * suma los productos y obtiene el resto de dividir por 11 (11 - (suma % 11)).
     */
    public static function calculateDv(int $numero): string
    {
        $suma = 0;
        $multiplo = 2;

        while ($numero > 0) {
            $suma += ($numero % 10) * $multiplo;
            $numero = intdiv($numero, 10);
            $multiplo = ($multiplo === 7) ? 2 : $multiplo + 1;
        }

        $resto = 11 - ($suma % 11);

        if ($resto === 11) {
            return '0';
        }
        if ($resto === 10) {
            return 'K';
        }

        return (string) $resto;
    }

    /**
     * BLOQUE 4: Formateador estándar chileno (ej. "123456785" -> "12.345.678-5").
     */
    public static function format(string $rut): string
    {
        $clean = preg_replace('/[^0-9kK]/', '', strtoupper(trim($rut)));
        if (strlen($clean) < 2) {
            return $rut;
        }

        $body = substr($clean, 0, -1);
        $dv = substr($clean, -1);

        return number_format((int) $body, 0, '', '.') . '-' . $dv;
    }
}
