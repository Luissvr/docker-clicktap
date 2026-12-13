<?php

namespace App\Support\Contabilidad;

/**
 * RUT chileno: normaliza a «12345678-9», valida el dígito verificador (módulo 11) y formatea con puntos.
 */
final class ValidadorRut
{
    public static function normalizar(?string $rut): string
    {
        $limpio = strtoupper((string) preg_replace('/[^0-9kK]/', '', (string) $rut));

        if (strlen($limpio) < 2) {
            return $limpio;
        }

        return ltrim(substr($limpio, 0, -1), '0').'-'.substr($limpio, -1);
    }

    public static function digitoVerificador(string $cuerpo): string
    {
        $suma = 0;
        $factor = 2;

        foreach (array_reverse(str_split(preg_replace('/\D/', '', $cuerpo))) as $digito) {
            $suma += (int) $digito * $factor;
            $factor = $factor === 7 ? 2 : $factor + 1;
        }

        $resto = 11 - ($suma % 11);

        return match ($resto) {
            11 => '0',
            10 => 'K',
            default => (string) $resto,
        };
    }

    public static function esValido(?string $rut): bool
    {
        $normalizado = self::normalizar($rut);

        if (! preg_match('/^(\d{1,8})-([\dK])$/', $normalizado, $partes)) {
            return false;
        }

        return self::digitoVerificador($partes[1]) === $partes[2];
    }

    public static function formatear(string $rut): string
    {
        $normalizado = self::normalizar($rut);

        if (! str_contains($normalizado, '-')) {
            return $normalizado;
        }

        [$cuerpo, $digito] = explode('-', $normalizado);

        return number_format((int) $cuerpo, 0, ',', '.').'-'.$digito;
    }
}
