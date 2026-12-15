<?php

declare(strict_types=1);

function base64UrlCodificar(string $datos): string
{
    return rtrim(strtr(base64_encode($datos), '+/', '-_'), '=');
}

function base64UrlDecodificar(string $datos): string
{
    $residuo = strlen($datos) % 4;
    if ($residuo > 0) {
        $datos .= str_repeat('=', 4 - $residuo);
    }
    return base64_decode(strtr($datos, '-_', '+/')) ?: '';
}

function generarTokenJwt(array $payload): string
{
    $secreto = env('JWT_SECRET');
    if (!$secreto) {
        throw new RuntimeException('Falta configurar JWT_SECRET.');
    }

    $ahora = time();
    $expiracion = (int) env('JWT_EXPIRACION_SEGUNDOS', '43200');

    $cabecera = base64UrlCodificar(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $cuerpo = base64UrlCodificar(json_encode([
        ...$payload,
        'iat' => $ahora,
        'exp' => $ahora + $expiracion,
    ]));

    $firma = base64UrlCodificar(hash_hmac('sha256', "{$cabecera}.{$cuerpo}", $secreto, true));
    return "{$cabecera}.{$cuerpo}.{$firma}";
}

function verificarTokenJwt(string $token): ?array
{
    $secreto = env('JWT_SECRET');
    if (!$secreto) {
        return null;
    }

    $partes = explode('.', $token);
    if (count($partes) !== 3) {
        return null;
    }

    [$cabecera, $cuerpo, $firmaRecibida] = $partes;
    $firmaEsperada = base64UrlCodificar(hash_hmac('sha256', "{$cabecera}.{$cuerpo}", $secreto, true));

    if (!hash_equals($firmaEsperada, $firmaRecibida)) {
        return null;
    }

    $payload = json_decode(base64UrlDecodificar($cuerpo), true);
    if (!is_array($payload) || !isset($payload['exp']) || $payload['exp'] < time()) {
        return null;
    }

    return $payload;
}