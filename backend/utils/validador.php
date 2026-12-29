<?php

declare(strict_types=1);

final class Validador
{
    /** Rechaza emojis, pictogramas y caracteres de control invisibles */
    public static function contieneEmojis(string $texto): bool
    {
        return preg_match('/[\p{Extended_Pictographic}\p{So}\x{200D}\x{FE0F}]/u', $texto) === 1;
    }

    /** Valida textos generales (nombres, observaciones, notas de auditoría) */
    public static function textoSeguro(string $texto, string $campo, int $max = 255, bool $requerido = false): string
    {
        $limpio = trim(preg_replace('/\s+/u', ' ', $texto) ?? '');

        if ($requerido && $limpio === '') {
            responderError("El campo {$campo} es obligatorio.", 400);
        }

        if ($limpio === '') {
            return '';
        }

        if (mb_strlen($limpio) > $max) {
            responderError("El campo {$campo} supera los {$max} caracteres.", 400);
        }

        if (self::contieneEmojis($limpio)) {
            responderError("El campo {$campo} no permite emojis ni símbolos especiales.", 400);
        }

        // Exige al menos una letra o número (bloquea entradas como "0|0" solo con separadores raros o "|")
        if (preg_match('/[|<>{}`~^]/u', $limpio) === 1 || preg_match('/[\p{L}\p{N}]/u', $limpio) !== 1) {
            responderError("El campo {$campo} contiene caracteres no permitidos.", 400);
        }

        return $limpio;
    }

    /** Valida referencias, números de factura, guías o soportes */
    public static function referenciaSegura(string $texto, string $campo, int $max = 60, bool $requerido = true): string
    {
        $limpio = trim($texto);

        if ($requerido && $limpio === '') {
            responderError("El campo {$campo} es obligatorio.", 400);
        }

        if ($limpio === '') {
            return '';
        }

        if (mb_strlen($limpio) > $max || preg_match('/^[A-Za-z0-9\-\/.\s]+$/', $limpio) !== 1) {
            responderError("El campo {$campo} solo permite letras, números, guiones (-), puntos (.) y barras (/).", 400);
        }

        return $limpio;
    }
}