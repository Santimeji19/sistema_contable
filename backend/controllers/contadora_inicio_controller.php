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
        $entrada = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];

        $idRemesa = (int) ($entrada['id_remesa_efectivo'] ?? 0);
        $idTurnoCaja = (int) ($entrada['id_turno_caja'] ?? 0);
        $montoRecibido = isset($entrada['monto_recibido']) ? (float) $entrada['monto_recibido'] : -1;
        $nota = trim((string) ($entrada['observacion_auditoria'] ?? ''));

        if (($idRemesa <= 0 && $idTurnoCaja <= 0) || $montoRecibido < 0) {
            responderError('Datos inválidos para aprobar el arqueo.', 400);
        }

        try {
            $resultado = ContadoraInicioModel::aprobarArqueo(
                $idRemesa,
                $idTurnoCaja,
                $montoRecibido,
                $nota,
                (int) ($usuario['id_usuario'] ?? $usuario['sub'] ?? 0)
            );
            responderExito($resultado, 'Arqueo aprobado correctamente.');
        } catch (RuntimeException $e) {
            responderError($e->getMessage(), 422);
        }
    }

    public static function registrarAbonoCxp(): void
    {
        $usuario = self::autenticarContadora();
        $entrada = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];

        $idFactura = (int) ($entrada['id_factura_proveedor'] ?? 0);
        $montoAbonar = (float) ($entrada['monto_abonar'] ?? 0);
        $medioPago = trim((string) ($entrada['medio_pago'] ?? ''));
        $observacion = trim((string) ($entrada['observacion'] ?? ''));

        if ($idFactura <= 0 || $montoAbonar <= 0 || $medioPago === '') {
            responderError('Debes indicar la factura, un monto mayor a 0 y el medio de pago.', 400);
        }

        try {
            $resultado = ContadoraInicioModel::registrarAbonoCxp(
                $idFactura,
                $montoAbonar,
                $medioPago,
                $observacion,
                (int) ($usuario['id_usuario'] ?? $usuario['sub'] ?? 0)
            );
            responderExito($resultado, 'Abono registrado correctamente.');
        } catch (RuntimeException $e) {
            responderError($e->getMessage(), 422);
        }
    }
}