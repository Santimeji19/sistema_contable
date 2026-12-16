<?php

declare(strict_types=1);

class TurnoModel
{
    public static function listarSedesActivas(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT id_sede, nombre_sede FROM sedes WHERE sede_activa = 1 ORDER BY id_sede'
        )->fetchAll();
    }

    public static function listarCajasActivas(PDO $pdo): array
    {
        return $pdo->query(
            'SELECT id_caja, id_sede, nombre_caja FROM cajas WHERE caja_activa = 1 ORDER BY id_caja'
        )->fetchAll();
    }

    public static function obtenerCajaActiva(PDO $pdo, int $idCaja): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT c.id_caja, c.nombre_caja, s.id_sede, s.nombre_sede
             FROM cajas c
             INNER JOIN sedes s ON s.id_sede = c.id_sede
             WHERE c.id_caja = :id_caja AND c.caja_activa = 1
             LIMIT 1'
        );
        $stmt->execute([':id_caja' => $idCaja]);
        $fila = $stmt->fetch();

        return $fila ?: null;
    }

    public static function obtenerTurnoAbiertoPorUsuario(PDO $pdo, int $idUsuario): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT t.id_turno_caja AS id_turno, t.id_caja, t.id_usuario_apertura AS id_usuario,
                    t.monto_base_inicial AS base_inicial, t.fecha_hora_apertura AS fecha_apertura,
                    t.estado_turno AS estado, c.nombre_caja, s.id_sede, s.nombre_sede,
                    u.nombre_completo AS nombre_cajera
             FROM turnos_caja t
             INNER JOIN cajas c ON c.id_caja = t.id_caja
             INNER JOIN sedes s ON s.id_sede = c.id_sede
             INNER JOIN usuarios u ON u.id_usuario = t.id_usuario_apertura
             WHERE t.id_usuario_apertura = :id_usuario AND t.estado_turno = 'abierto'
             ORDER BY t.id_turno_caja DESC
             LIMIT 1"
        );
        $stmt->execute([':id_usuario' => $idUsuario]);
        $fila = $stmt->fetch();

        return $fila ?: null;
    }

    public static function crearTurno(
        PDO $pdo,
        int $idCaja,
        int $idUsuario,
        float $baseInicial,
        ?string $codigoLocal
    ): int {
        $transaccionPropia = !$pdo->inTransaction();
        if ($transaccionPropia) {
            $pdo->beginTransaction();
        }

        try {
            if ($codigoLocal !== null && $codigoLocal !== '') {
                $stmtCodigo = $pdo->prepare(
                    'SELECT id_turno_caja
                     FROM turnos_caja
                     WHERE codigo_transaccion_local = :codigo_local
                     LIMIT 1'
                );
                $stmtCodigo->execute([':codigo_local' => $codigoLocal]);
                $existentePorCodigo = $stmtCodigo->fetchColumn();

                if ($existentePorCodigo !== false) {
                    if ($transaccionPropia) {
                        $pdo->commit();
                    }
                    return (int) $existentePorCodigo;
                }
            }

            $stmtUsuario = $pdo->prepare(
                "SELECT id_turno_caja
                 FROM turnos_caja
                 WHERE id_usuario_apertura = :id_usuario AND estado_turno = 'abierto'
                 ORDER BY id_turno_caja DESC
                 LIMIT 1
                 FOR UPDATE"
            );
            $stmtUsuario->execute([':id_usuario' => $idUsuario]);
            $turnoUsuario = $stmtUsuario->fetchColumn();

            if ($turnoUsuario !== false) {
                if ($transaccionPropia) {
                    $pdo->commit();
                }
                return (int) $turnoUsuario;
            }

            $stmtCaja = $pdo->prepare(
                "SELECT id_turno_caja
                 FROM turnos_caja
                 WHERE id_caja = :id_caja AND estado_turno = 'abierto'
                 LIMIT 1
                 FOR UPDATE"
            );
            $stmtCaja->execute([':id_caja' => $idCaja]);
            if ($stmtCaja->fetchColumn() !== false) {
                throw new RuntimeException('Esta caja ya tiene un turno abierto actualmente.');
            }

            $stmt = $pdo->prepare(
                "INSERT INTO turnos_caja
                 (id_caja, id_usuario_apertura, codigo_transaccion_local, monto_base_inicial, estado_turno)
                 VALUES (:id_caja, :id_usuario, :codigo_local, :base_inicial, 'abierto')"
            );
            $stmt->execute([
                ':id_caja' => $idCaja,
                ':id_usuario' => $idUsuario,
                ':codigo_local' => $codigoLocal,
                ':base_inicial' => $baseInicial,
            ]);

            $idNuevo = (int) $pdo->lastInsertId();

            if ($transaccionPropia) {
                $pdo->commit();
            }

            return $idNuevo;
        } catch (Throwable $e) {
            if ($transaccionPropia && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function obtenerResumenMovimientosTurno(PDO $pdo, int $idTurno): array
    {
        $stmt = $pdo->prepare(
            "SELECT
                COUNT(id_movimiento_turno) AS total_movimientos,
                COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'TRANSFERENCIA' THEN monto_movimiento ELSE 0 END), 0) AS total_transferencias,
                COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'EFECTIVO' THEN monto_movimiento ELSE 0 END), 0) AS total_efectivo,
                COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'SALIDA' THEN monto_movimiento ELSE 0 END), 0) AS total_salidas
             FROM movimientos_turno_caja
             WHERE id_turno_caja = :id_turno
               AND estado_registro = 'activo'"
        );
        $stmt->execute([':id_turno' => $idTurno]);
        $fila = $stmt->fetch() ?: [];

        return [
            'total_movimientos' => (int) ($fila['total_movimientos'] ?? 0),
            'transferencias' => (float) ($fila['total_transferencias'] ?? 0),
            'efectivo' => (float) ($fila['total_efectivo'] ?? 0),
            'salidas' => (float) ($fila['total_salidas'] ?? 0),
        ];
    }

    public static function obtenerUltimoEfectivoFinalPorCaja(PDO $pdo, int $idCaja): ?array
    {
        $sql = "SELECT
                    t.id_turno_caja AS id_turno,
                    t.fecha_hora_cierre AS fecha_cierre,
                    t.estado_turno AS estado,
                    t.monto_base_inicial AS base_inicial,
                    COALESCE(mov.total_efectivo, 0) AS ingresos_efectivo,
                    COALESCE(mov.total_salidas, 0) AS salidas_efectivo,
                    (t.monto_base_inicial + COALESCE(mov.total_efectivo, 0) - COALESCE(mov.total_salidas, 0)) AS efectivo_esperado,
                    r.monto_declarado AS efectivo_declarado,
                    r.monto_recibido AS efectivo_contado,
                    r.monto_diferencia_remesa AS diferencia,
                    COALESCE(
                        r.monto_recibido,
                        r.monto_declarado,
                        (t.monto_base_inicial + COALESCE(mov.total_efectivo, 0) - COALESCE(mov.total_salidas, 0))
                    ) AS efectivo_final_caja
                FROM turnos_caja t
                LEFT JOIN (
                    SELECT
                        id_turno_caja,
                        COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'EFECTIVO' THEN monto_movimiento ELSE 0 END), 0) AS total_efectivo,
                        COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'SALIDA' THEN monto_movimiento ELSE 0 END), 0) AS total_salidas
                    FROM movimientos_turno_caja
                    WHERE UPPER(estado_registro) = 'ACTIVO'
                    GROUP BY id_turno_caja
                ) mov ON mov.id_turno_caja = t.id_turno_caja
                LEFT JOIN remesas_efectivo_caja r
                    ON r.id_turno_caja = t.id_turno_caja
                   AND UPPER(r.estado_registro) = 'ACTIVO'
                WHERE t.id_caja = :id_caja
                  AND t.estado_turno IN ('pendiente_arqueo', 'cerrado')
                ORDER BY COALESCE(t.fecha_hora_cierre, t.fecha_hora_apertura) DESC, t.id_turno_caja DESC
                LIMIT 1";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id_caja' => $idCaja]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        return $fila ?: null;
    }

    public static function marcarPendienteArqueo(
        PDO $pdo,
        int $idTurno,
        ?string $observacion,
        ?float $efectivoDeclarado = null
    ): bool {
        $transaccionPropia = !$pdo->inTransaction();
        if ($transaccionPropia) {
            $pdo->beginTransaction();
        }

        try {
            $stmtTurno = $pdo->prepare(
                "SELECT id_turno_caja, id_usuario_apertura, monto_base_inicial
                 FROM turnos_caja
                 WHERE id_turno_caja = :id_turno
                   AND estado_turno = 'abierto'
                 FOR UPDATE"
            );
            $stmtTurno->execute([':id_turno' => $idTurno]);
            $turno = $stmtTurno->fetch(PDO::FETCH_ASSOC);

            if (!$turno) {
                if ($transaccionPropia) {
                    $pdo->rollBack();
                }
                return false;
            }

            $resumen = self::obtenerResumenMovimientosTurno($pdo, $idTurno);
            $efectivoEsperado = round(
                (float) $turno['monto_base_inicial']
                + (float) $resumen['efectivo']
                - (float) $resumen['salidas'],
                2
            );
            $montoDeclaradoFinal = $efectivoDeclarado !== null
                ? round($efectivoDeclarado, 2)
                : $efectivoEsperado;

            $stmtUpd = $pdo->prepare(
                "UPDATE turnos_caja
                 SET estado_turno = 'pendiente_arqueo',
                     fecha_hora_cierre = NOW(),
                     observacion_cierre = :observacion
                 WHERE id_turno_caja = :id_turno
                   AND estado_turno = 'abierto'"
            );
            $stmtUpd->execute([
                ':observacion' => $observacion,
                ':id_turno' => $idTurno,
            ]);

            // Registrar la remesa de efectivo si aún no existe para este turno
            $stmtExiste = $pdo->prepare(
                "SELECT id_remesa_efectivo
                 FROM remesas_efectivo_caja
                 WHERE id_turno_caja = :id_turno
                   AND UPPER(estado_registro) = 'ACTIVO'
                 LIMIT 1"
            );
            $stmtExiste->execute([':id_turno' => $idTurno]);

            if ($stmtExiste->fetchColumn() === false) {
                $numeroSobre = 'REM-' . str_pad((string) $idTurno, 4, '0', STR_PAD_LEFT);
                $stmtRemesa = $pdo->prepare(
                    "INSERT INTO remesas_efectivo_caja (
                        id_turno_caja,
                        id_usuario_entrega,
                        numero_sobre,
                        monto_declarado,
                        observacion_entrega,
                        fecha_hora_declaracion,
                        estado_verificacion,
                        estado_registro
                    ) VALUES (
                        :id_turno,
                        :id_usuario,
                        :numero_sobre,
                        :monto_declarado,
                        :observacion,
                        NOW(),
                        'PENDIENTE',
                        'ACTIVO'
                    )"
                );
                $stmtRemesa->execute([
                    ':id_turno' => $idTurno,
                    ':id_usuario' => (int) $turno['id_usuario_apertura'],
                    ':numero_sobre' => $numeroSobre,
                    ':monto_declarado' => $montoDeclaradoFinal,
                    ':observacion' => $observacion !== '' ? $observacion : null,
                ]);
            }

            if ($transaccionPropia) {
                $pdo->commit();
            }

            return true;
        } catch (Throwable $e) {
            if ($transaccionPropia && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function listarHistorialCierres(PDO $pdo, ?int $idUsuario = null, int $limite = 30): array
    {
        $filtroUsuario = $idUsuario !== null ? 'AND t.id_usuario_apertura = :id_usuario' : '';
        $limiteSeguro = max(1, min(100, $limite));

        $sql = "SELECT
                    t.id_turno_caja AS id_turno,
                    t.id_caja,
                    c.nombre_caja,
                    s.id_sede,
                    s.nombre_sede,
                    t.id_usuario_apertura AS id_usuario,
                    u.nombre_completo AS nombre_cajera,
                    t.monto_base_inicial AS base_inicial,
                    t.fecha_hora_apertura AS fecha_apertura,
                    t.fecha_hora_cierre AS fecha_cierre,
                    t.observacion_cierre,
                    t.estado_turno AS estado,
                    COALESCE(mov.total_movimientos, 0) AS total_movimientos,
                    COALESCE(mov.total_transferencias, 0) AS total_transferencias,
                    COALESCE(mov.total_efectivo, 0) AS total_efectivo,
                    COALESCE(mov.total_salidas, 0) AS total_salidas,
                    (t.monto_base_inicial + COALESCE(mov.total_efectivo, 0) - COALESCE(mov.total_salidas, 0)) AS efectivo_esperado,
                    r.monto_declarado AS efectivo_declarado,
                    r.monto_recibido AS efectivo_contado,
                    r.monto_diferencia_remesa AS diferencia,
                    COALESCE(
                        r.monto_recibido,
                        r.monto_declarado,
                        (t.monto_base_inicial + COALESCE(mov.total_efectivo, 0) - COALESCE(mov.total_salidas, 0))
                    ) AS efectivo_final_caja,
                    COALESCE(r.estado_verificacion, 'PENDIENTE') AS estado_verificacion
                FROM turnos_caja t
                INNER JOIN cajas c ON c.id_caja = t.id_caja
                INNER JOIN sedes s ON s.id_sede = c.id_sede
                INNER JOIN usuarios u ON u.id_usuario = t.id_usuario_apertura
                LEFT JOIN (
                    SELECT
                        id_turno_caja,
                        COUNT(id_movimiento_turno) AS total_movimientos,
                        COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'TRANSFERENCIA' THEN monto_movimiento ELSE 0 END), 0) AS total_transferencias,
                        COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'EFECTIVO' THEN monto_movimiento ELSE 0 END), 0) AS total_efectivo,
                        COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'SALIDA' THEN monto_movimiento ELSE 0 END), 0) AS total_salidas
                    FROM movimientos_turno_caja
                    WHERE UPPER(estado_registro) = 'ACTIVO'
                    GROUP BY id_turno_caja
                ) mov ON mov.id_turno_caja = t.id_turno_caja
                LEFT JOIN remesas_efectivo_caja r
                    ON r.id_turno_caja = t.id_turno_caja
                   AND UPPER(r.estado_registro) = 'ACTIVO'
                WHERE t.estado_turno IN ('pendiente_arqueo', 'cerrado')
                  {$filtroUsuario}
                ORDER BY COALESCE(t.fecha_hora_cierre, t.fecha_hora_apertura) DESC
                LIMIT {$limiteSeguro}";

        $stmt = $pdo->prepare($sql);
        if ($idUsuario !== null) {
            $stmt->bindValue(':id_usuario', $idUsuario, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchAll();
    }
}