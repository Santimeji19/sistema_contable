<?php

declare(strict_types=1);

final class CuadresController
{
    private static function autenticarContadora(): array
    {
        return exigirAutenticacion(['Contadora', 'Administrador']);
    }

    public static function listar(): void
    {
        self::autenticarContadora();
        $turnos = CuadresModel::listarTurnosParaCuadre(100);
        responderExito($turnos, 'Turnos cargados para cuadre.');
    }

    public static function detalleTurno(): void
    {
        self::autenticarContadora();
        $idTurno = (int) ($_GET['id_turno_caja'] ?? 0);
        if ($idTurno <= 0) {
            responderError('Debes indicar el turno a consultar.', 400);
        }

        $detalle = CuadresModel::obtenerDetalleMovimientos($idTurno);
        responderExito($detalle, 'Detalle de movimientos cargado.');
    }

    public static function liquidar(): void
    {
        $usuario = self::autenticarContadora();
        $idUsuario = (int) ($usuario['id_usuario'] ?? $usuario['sub'] ?? 0);
        if ($idUsuario <= 0) {
            responderError('No se pudo identificar al usuario auditor.', 401);
        }

        $entrada = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $idTurno = (int) ($entrada['id_turno_caja'] ?? 0);
        $idRemesa = (int) ($entrada['id_remesa_efectivo'] ?? 0);

        if ($idTurno <= 0) {
            responderError('Debes indicar el turno a liquidar.', 400);
        }

        $ventaPos = Validador::montoValido(
            $entrada['venta_bruta_pos'] ?? null,
            'Venta Bruta POS',
            1.0,
            50000000.0
        );

        try {
            $resultado = CuadresModel::liquidarTurno($idTurno, $idRemesa, $ventaPos, $idUsuario);
            responderExito($resultado, 'Turno liquidado correctamente.');
        } catch (RuntimeException $e) {
            responderError($e->getMessage(), 422);
        }
    }
}