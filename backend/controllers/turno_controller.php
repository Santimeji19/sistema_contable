<?php

declare(strict_types=1);

class TurnoController
{
    public static function obtenerCatalogos(): void
    {
        exigirAutenticacion(['Cajero', 'Contadora', 'Administrador']);
        $pdo = ConexionBD::obtener();

        responderExito([
            'sedes' => TurnoModel::listarSedesActivas($pdo),
            'cajas' => TurnoModel::listarCajasActivas($pdo),
        ]);
    }

    public static function obtenerTurnoActivo(): void
    {
        $sesion = exigirAutenticacion(['Cajero']);
        $pdo = ConexionBD::obtener();

        $turno = TurnoModel::obtenerTurnoAbiertoPorUsuario($pdo, (int) $sesion['id_usuario']);
        responderExito($turno);
    }

    public static function abrirTurno(): void
    {
        $sesion = exigirAutenticacion(['Cajero']);
        $datos = leerCuerpoJson();

        $idCaja = (int) ($datos['id_caja'] ?? 0);
        $baseInicial = (float) ($datos['base_inicial'] ?? -1);
        $codigoLocal = isset($datos['codigo_transaccion_local']) ? trim((string) $datos['codigo_transaccion_local']) : null;

        if ($idCaja <= 0 || $baseInicial < 0) {
            responderError('Selecciona una caja válida e ingresa una base inicial mayor o igual a 0.', 400);
        }

        $pdo = ConexionBD::obtener();

        if (TurnoModel::obtenerTurnoAbiertoPorUsuario($pdo, (int) $sesion['id_usuario'])) {
            responderError('Ya tienes un turno abierto actualmente.', 409);
        }

        $caja = TurnoModel::obtenerCajaActiva($pdo, $idCaja);
        if (!$caja) {
            responderError('La caja seleccionada no existe o está inactiva.', 404);
        }

        $pdo->beginTransaction();
        try {
            $idTurno = TurnoModel::crearTurno(
                $pdo,
                $idCaja,
                (int) $sesion['id_usuario'],
                $baseInicial,
                $codigoLocal ?: null
            );

            NotificacionService::emitir(
                $pdo,
                'APERTURA_TURNO',
                'Apertura de turno',
                "{$sesion['nombre_completo']} abrió {$caja['nombre_caja']} ({$caja['nombre_sede']}) con base $" . number_format($baseInicial, 0, ',', '.'),
                'turnos_caja',
                $idTurno,
                (int) $sesion['id_usuario'],
                (int) $caja['id_sede'],
                ['Administrador', 'Contadora']
            );

            $pdo->commit();

            responderExito([
                'id_turno' => $idTurno,
                'id_usuario' => (int) $sesion['id_usuario'],
                'nombre_cajera' => $sesion['nombre_completo'],
                'id_sede' => (int) $caja['id_sede'],
                'nombre_sede' => $caja['nombre_sede'],
                'id_caja' => (int) $caja['id_caja'],
                'nombre_caja' => $caja['nombre_caja'],
                'base_inicial' => $baseInicial,
                'fecha_apertura' => date('c'),
                'estado' => 'abierto',
            ], 'Turno abierto correctamente.', 201);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function cerrarTurno(): void
    {
        $sesion = exigirAutenticacion(['Cajero']);
        $datos = leerCuerpoJson();
        $observacion = trim((string) ($datos['observacion_cierre'] ?? ''));

        $pdo = ConexionBD::obtener();
        $turno = TurnoModel::obtenerTurnoAbiertoPorUsuario($pdo, (int) $sesion['id_usuario']);

        if (!$turno) {
            responderError('No tienes un turno abierto para cerrar.', 404);
        }

        $pdo->beginTransaction();
        try {
            TurnoModel::marcarPendienteArqueo(
                $pdo,
                (int) $turno['id_turno'],
                $observacion !== '' ? $observacion : null
            );

            NotificacionService::emitir(
                $pdo,
                'CIERRE_TURNO',
                'Turno pendiente de arqueo',
                "{$sesion['nombre_completo']} cerró {$turno['nombre_caja']} ({$turno['nombre_sede']}). Pendiente de arqueo.",
                'turnos_caja',
                (int) $turno['id_turno'],
                (int) $sesion['id_usuario'],
                (int) $turno['id_sede'],
                ['Administrador', 'Contadora']
            );

            $pdo->commit();

            responderExito([
                'id_turno' => (int) $turno['id_turno'],
                'estado' => 'pendiente_arqueo',
                'fecha_cierre' => date('c'),
            ], 'Turno cerrado y enviado para arqueo.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}