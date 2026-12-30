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

    public static function listarHistorial(): void
    {
        $sesion = exigirAutenticacion(['Cajero', 'Contadora', 'Administrador']);
        $pdo = ConexionBD::obtener();

        $idUsuarioFiltro = ($sesion['rol'] === 'Cajero') ? (int) $sesion['id_usuario'] : null;
        $historial = TurnoModel::listarHistorialCierres($pdo, $idUsuarioFiltro, 30);

        responderExito($historial);
    }

    public static function abrirTurno(): void
    {
        $sesion = exigirAutenticacion(['Cajero']);
        $datos = leerCuerpoJson();

        $idCaja = (int) ($datos['id_caja'] ?? 0);
        if ($idCaja <= 0) {
            responderError('Selecciona una caja válida.', 400);
        }

        // Tope realista para la base inicial ($0 a $10.000.000 COP)
        $baseInicial = Validador::montoValido(
            $datos['base_inicial'] ?? null,
            'Base inicial',
            0.0,
            10000000.0
        );

        $codigoLocal = isset($datos['codigo_transaccion_local']) ? trim((string) $datos['codigo_transaccion_local']) : null;

        $pdo = ConexionBD::obtener();

        $caja = TurnoModel::obtenerCajaActiva($pdo, $idCaja);
        if (!$caja) {
            responderError('La caja seleccionada no existe o está inactiva.', 404);
        }

        $pdo->beginTransaction();
        try {
            $turnoExistente = TurnoModel::obtenerTurnoAbiertoPorUsuario($pdo, (int) $sesion['id_usuario']);
            if ($turnoExistente) {
                $pdo->rollBack();
                responderError('Ya tienes un turno abierto actualmente.', 409);
            }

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
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function cerrarTurno(): void
    {
        $sesion = exigirAutenticacion(['Cajero']);
        $datos = leerCuerpoJson();

        // Bloquea emojis, etiquetas HTML e inyección SQL en la observación de cierre
        $observacion = Validador::textoSeguro(
            (string) ($datos['observacion_cierre'] ?? ''),
            'Observación de cierre',
            255,
            false
        );

        // Si el frontend envía el efectivo físico declarado en el sobre, validarlo con tope
        $efectivoDeclarado = null;
        if (array_key_exists('efectivo_declarado', $datos) && $datos['efectivo_declarado'] !== null && $datos['efectivo_declarado'] !== '') {
            $efectivoDeclarado = Validador::montoValido(
                $datos['efectivo_declarado'],
                'Efectivo declarado',
                0.0,
                50000000.0
            );
        }

        $pdo = ConexionBD::obtener();

        $pdo->beginTransaction();
        try {
            $turno = TurnoModel::obtenerTurnoAbiertoPorUsuario($pdo, (int) $sesion['id_usuario']);
            if (!$turno) {
                $pdo->rollBack();
                responderError('No tienes un turno abierto para cerrar.', 404);
            }

            $idTurno = (int) $turno['id_turno'];
            $resumen = TurnoModel::obtenerResumenMovimientosTurno($pdo, $idTurno);
            $efectivoEsperado = round(
                (float) $turno['base_inicial']
                + (float) $resumen['efectivo']
                - (float) $resumen['salidas'],
                2
            );

            $actualizado = TurnoModel::marcarPendienteArqueo(
                $pdo,
                $idTurno,
                $observacion !== '' ? $observacion : null,
                $efectivoDeclarado
            );

            if (!$actualizado) {
                $pdo->rollBack();
                responderError('Este turno ya fue cerrado anteriormente.', 409);
            }

            NotificacionService::emitir(
                $pdo,
                'CIERRE_TURNO',
                'Turno pendiente de arqueo',
                "{$sesion['nombre_completo']} cerró {$turno['nombre_caja']} ({$turno['nombre_sede']}). Movimientos: {$resumen['total_movimientos']}. Efectivo esperado: $" . number_format($efectivoEsperado, 0, ',', '.'),
                'turnos_caja',
                $idTurno,
                (int) $sesion['id_usuario'],
                (int) $turno['id_sede'],
                ['Administrador', 'Contadora']
            );

            $pdo->commit();

            responderExito([
                'id_turno' => $idTurno,
                'estado' => 'pendiente_arqueo',
                'fecha_cierre' => date('c'),
                'efectivo_esperado' => $efectivoEsperado,
                'resumen' => $resumen,
            ], 'Turno cerrado y enviado para arqueo.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}