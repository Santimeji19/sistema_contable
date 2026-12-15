<?php

declare(strict_types=1);

function exigirAutenticacion(array $rolesPermitidos = []): array
{
    $encabezado = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';

    if (!preg_match('/^Bearer\s+(.+)$/i', $encabezado, $coincidencias)) {
        responderError('Token de autorización requerido.', 401);
    }

    $payload = verificarTokenJwt(trim($coincidencias[1]));
    if ($payload === null) {
        responderError('Sesión inválida o expirada.', 401);
    }

    if ($rolesPermitidos !== [] && !in_array($payload['rol'] ?? '', $rolesPermitidos, true)) {
        responderError('No tienes permisos para realizar esta acción.', 403);
    }

    return $payload;
}