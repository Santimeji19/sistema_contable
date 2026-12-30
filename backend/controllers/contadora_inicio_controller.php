<?php

declare(strict_types=1);

final class ContadoraInicioController
{
    private static function autenticarContadora(): array
    {
        return exigirAutenticacion(['Contadora', 'Administrador']);
    }

    public static function obtenerDashboard(): void
    {
        self::autenticarContadora();
        $datos = ContadoraInicioModel::obtenerDashboard();
        responderExito($datos, 'Dashboard de contadora cargado.');
    }

    public static function aprobarArqueo(): void
    {
        $usuario = self::autenticarContadora();
        $idUsuario = (int) ($usuario['id_usuario'] ?? $usuario['sub'] ?? 0);
        if ($idUsuario <= 0) {
            responderError('No se pudo identificar al usuario auditor.', 401);
        }

        $entrada = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];

        $idRemesa = (int) ($entrada['id_remesa_efectivo'] ?? 0);
        $idTurnoCaja = (int) ($entrada['id_turno_caja'] ?? 0);

        if ($idRemesa <= 0 && $idTurnoCaja <= 0) {
            responderError('Debes indicar la remesa o el turno a auditar.', 400);
        }

        $montoRecibido = Validador::montoValido(
            $entrada['monto_recibido'] ?? null,
            'Efectivo físico contado',
            0.0,
            50000000.0
        );

        $nota = Validador::textoSeguro(
            (string) ($entrada['observacion_auditoria'] ?? ''),
            'Nota de auditoría',
            255,
            false
        );

        try {
            $resultado = ContadoraInicioModel::aprobarArqueo(
                $idRemesa,
                $idTurnoCaja,
                $montoRecibido,
                $nota,
                $idUsuario
            );
            responderExito($resultado, 'Arqueo aprobado correctamente.');
        } catch (RuntimeException $e) {
            responderError($e->getMessage(), 422);
        }
    }

    public static function registrarAbonoCxp(): void
    {
        $usuario = self::autenticarContadora();
        $idUsuario = (int) ($usuario['id_usuario'] ?? $usuario['sub'] ?? 0);
        if ($idUsuario <= 0) {
            responderError('No se pudo identificar al usuario que registra el pago.', 401);
        }

        $entrada = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];

        $idFactura = (int) ($entrada['id_factura_proveedor'] ?? 0);
        if ($idFactura <= 0) {
            responderError('Debes indicar la factura a abonar.', 400);
        }

        $montoAbonar = Validador::montoValido(
            $entrada['monto_abonar'] ?? null,
            'Monto a abonar',
            1.0,
            50000000.0
        );

        $medioPago = Validador::textoSeguro(
            (string) ($entrada['medio_pago'] ?? ''),
            'Medio de pago',
            50,
            true
        );

        $observacion = Validador::textoSeguro(
            (string) ($entrada['observacion'] ?? ''),
            'Observación',
            255,
            false
        );

        try {
            $resultado = ContadoraInicioModel::registrarAbonoCxp(
                $idFactura,
                $montoAbonar,
                $medioPago,
                $observacion,
                $idUsuario
            );
            responderExito($resultado, 'Abono registrado correctamente.');
        } catch (RuntimeException $e) {
            responderError($e->getMessage(), 422);
        }
    }
}