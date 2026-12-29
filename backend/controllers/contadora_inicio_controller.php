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
        $montoRecibido = isset($entrada['monto_recibido']) ? (float) $entrada['monto_recibido'] : -1;

        if (($idRemesa <= 0 && $idTurnoCaja <= 0) || $montoRecibido < 0) {
            responderError('Datos inválidos para aprobar el arqueo.', 400);
        }

        // Bloquea emojis, caracteres raros e intentos de inyección en la nota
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
                round($montoRecibido, 2),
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
        $montoAbonar = (float) ($entrada['monto_abonar'] ?? 0);

        if ($idFactura <= 0 || $montoAbonar <= 0) {
            responderError('Debes indicar la factura y un monto mayor a 0.', 400);
        }

        // Valida medio de pago y observación contra emojis e inyección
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
                round($montoAbonar, 2),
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