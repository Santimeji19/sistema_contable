<?php

declare(strict_types=1);

function configurarCabecerasApi(): void
{
    $origen = env('CORS_ORIGIN', '*');
    header("Access-Control-Allow-Origin: {$origen}");
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Content-Type: application/json; charset=utf-8');

    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function leerCuerpoJson(): array
{
    $crudo = file_get_contents('php://input');
    if ($crudo === false || trim($crudo) === '') {
        return [];
    }

    $datos = json_decode($crudo, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($datos)) {
        responderError('El cuerpo de la petición no es un JSON válido.', 400);
    }

    return $datos;
}

function responderExito(mixed $datos = null, string $mensaje = 'OK', int $codigoHttp = 200): never
{
    http_response_code($codigoHttp);
    echo json_encode([
        'ok' => true,
        'mensaje' => $mensaje,
        'datos' => $datos,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function responderError(string $mensaje, int $codigoHttp = 400, mixed $detalles = null): never
{
    http_response_code($codigoHttp);
    $respuesta = [
        'ok' => false,
        'mensaje' => $mensaje,
    ];

    if ($detalles !== null && env('APP_ENV') !== 'production') {
        $respuesta['detalles'] = $detalles;
    }

    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    exit;
}