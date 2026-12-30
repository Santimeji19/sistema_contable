<?php

declare(strict_types=1);

final class Validador
{
    /** Rechaza emojis, pictogramas y caracteres de control invisibles */
    public static function contieneEmojis(string $texto): bool
    {
        return preg_match('/[\p{Extended_Pictographic}\p{So}\x{200D}\x{FE0F}]/u', $texto) === 1;
    }

    /** Rechaza etiquetas HTML/JS y patrones comunes de inyección SQL */
    public static function contieneInyeccion(string $texto): bool
    {
        $patrones = [
            '/<\s*\/?\s*(script|iframe|img|svg|object|embed|style|link)/i',
            '/on\w+\s*=/i',
            '/\b(union\s+select|drop\s+table|delete\s+from|truncate\s+table|insert\s+into|alter\s+table|exec\s*\(|sleep\s*\()\b/i',
            '/(--|\/\*|\*\/)/',
        ];

        foreach ($patrones as $patron) {
            if (preg_match($patron, $texto) === 1) {
                return true;
            }
        }

        return false;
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

        if (self::contieneInyeccion($limpio)) {
            responderError("El campo {$campo} contiene texto o comandos no permitidos.", 400);
        }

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

    /** Valida que un monto sea numérico, positivo (o 0 si se permite) y no supere el tope permitido */
    public static function montoValido(
        mixed $valor,
        string $campo,
        float $minimo = 0.0,
        float $maximo = 50000000.0
    ): float {
        if (!is_numeric($valor)) {
            responderError("El campo {$campo} debe ser un número válido.", 400);
        }

        $monto = round((float) $valor, 2);

        if ($monto < $minimo) {
            responderError("El campo {$campo} no puede ser menor a $" . number_format($minimo, 0, ',', '.') . '.', 400);
        }

        if ($monto > $maximo) {
            responderError("El campo {$campo} supera el límite máximo permitido ($" . number_format($maximo, 0, ',', '.') . ').', 400);
        }

        return $monto;
    }
}