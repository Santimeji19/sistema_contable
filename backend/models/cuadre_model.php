<?php

declare(strict_types=1);

final class CuadresModel
{
    public static function listarTurnosParaCuadre(int $limite = 100): array
    {
        $pdo = ConexionBD::obtener();
        $limiteSeguro = max(1, min(200, $limite));

        $sql = "
            SELECT
                t.id_turno_caja,
                t.id_caja,
                c.id_sede,
                c.nombre_caja,
                s.nombre_sede,
                t.id_usuario_apertura,
                u.nombre_completo AS cajero,
                t.fecha_hora_apertura,
                t.fecha_hora_cierre,
                DATE_FORMAT(t.fecha_hora_apertura, '%Y-%m-%d') AS fecha_apertura_iso,
                DATE_FORMAT(t.fecha_hora_cierre, '%Y-%m-%d') AS fecha_cierre_iso,
                DATE_FORMAT(t.fecha_hora_apertura, '%d/%m/%Y') AS fecha_apertura_corta,
                DATE_FORMAT(t.fecha_hora_cierre, '%d/%m/%Y') AS fecha_cierre_corta,
                t.monto_base_inicial AS base_inicial,
                COALESCE(t.monto_base_entregada, t.monto_base_inicial) AS base_entregada,
                COALESCE(mov.total_efectivo, 0) AS ingresos_efectivo,
                COALESCE(mov.total_salidas, 0) AS salidas,
                COALESCE(mov.total_transferencias, 0) AS transferencias,
                COALESCE(cxc.total_cxc, 0) AS fiados_cxc,
                (t.monto_base_inicial + COALESCE(mov.total_efectivo, 0) - COALESCE(mov.total_salidas, 0)) AS efectivo_esperado,
                r.id_remesa_efectivo,
                COALESCE(r.estado_verificacion, 'PENDIENTE') AS estado_remesa,
                COALESCE(
                    t.monto_efectivo_fisico,
                    r.monto_recibido,
                    r.monto_declarado,
                    (t.monto_base_inicial + COALESCE(mov.total_efectivo, 0) - COALESCE(mov.total_salidas, 0))
                ) AS remesa_verificada,
                t.monto_venta_bruta_pos AS venta_bruta_pos,
                t.monto_diferencia AS diferencia_liquidacion,
                t.estado_turno,
                CASE
                    WHEN t.monto_venta_bruta_pos IS NULL THEN 'PENDIENTE'
                    WHEN COALESCE(t.monto_diferencia, 0) = 0 THEN 'CUADRADA'
                    ELSE 'DESCUADRE'
                END AS estado_liquidacion
            FROM turnos_caja t
            INNER JOIN cajas c ON c.id_caja = t.id_caja
            INNER JOIN sedes s ON s.id_sede = c.id_sede
            INNER JOIN usuarios u ON u.id_usuario = t.id_usuario_apertura
            LEFT JOIN (
                SELECT
                    id_turno_caja,
                    COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'EFECTIVO' THEN monto_movimiento ELSE 0 END), 0) AS total_efectivo,
                    COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'SALIDA' THEN monto_movimiento ELSE 0 END), 0) AS total_salidas,
                    COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'TRANSFERENCIA' THEN monto_movimiento ELSE 0 END), 0) AS total_transferencias
                FROM movimientos_turno_caja
                WHERE UPPER(estado_registro) = 'ACTIVO'
                GROUP BY id_turno_caja
            ) mov ON mov.id_turno_caja = t.id_turno_caja
            LEFT JOIN (
                SELECT
                    id_turno_caja,
                    COALESCE(SUM(monto_operacion), 0) AS total_cxc
                FROM operaciones_cartera_clientes
                WHERE UPPER(estado_registro) = 'ACTIVO'
                  AND UPPER(tipo_operacion) NOT IN ('ABONO', 'PAGO', 'ABONO_CXC')
                GROUP BY id_turno_caja
            ) cxc ON cxc.id_turno_caja = t.id_turno_caja
            LEFT JOIN remesas_efectivo_caja r
                ON r.id_turno_caja = t.id_turno_caja
               AND UPPER(r.estado_registro) = 'ACTIVO'
            WHERE t.estado_turno IN ('pendiente_arqueo', 'cerrado')
            ORDER BY
                CASE WHEN t.monto_venta_bruta_pos IS NULL THEN 0 ELSE 1 END ASC,
                COALESCE(t.fecha_hora_cierre, t.fecha_hora_apertura) DESC
            LIMIT {$limiteSeguro}
        ";

        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function obtenerDetalleMovimientos(int $idTurnoCaja): array
    {
        $pdo = ConexionBD::obtener();

        $stmtMov = $pdo->prepare("
            SELECT
                UPPER(tipo_movimiento) AS tipo_movimiento,
                COALESCE(NULLIF(observacion, ''), NULLIF(beneficiario, ''), categoria_movimiento) AS detalle,
                monto_movimiento,
                fecha_hora_registro AS fecha_hora
            FROM movimientos_turno_caja
            WHERE id_turno_caja = :id_turno
              AND UPPER(estado_registro) = 'ACTIVO'
            ORDER BY fecha_hora_registro DESC
        ");
        $stmtMov->execute([':id_turno' => $idTurnoCaja]);
        $movimientos = $stmtMov->fetchAll(PDO::FETCH_ASSOC);

        return ['movimientos' => $movimientos];
    }

    public static function liquidarTurno(
        int $idTurnoCaja,
        int $idRemesa,
        float $ventaBrutaPos,
        int $idUsuarioAuditor
    ): array {
        $pdo = ConexionBD::obtener();
        $pdo->beginTransaction();

        try {
            $stmtTurno = $pdo->prepare("
                SELECT id_turno_caja, monto_base_inicial, estado_turno
                FROM turnos_caja
                WHERE id_turno_caja = :id_turno
                FOR UPDATE
            ");
            $stmtTurno->execute([':id_turno' => $idTurnoCaja]);
            $turno = $stmtTurno->fetch(PDO::FETCH_ASSOC);

            if (!$turno) {
                throw new RuntimeException('El turno indicado no existe.');
            }

            // Movimientos reales de caja (solo activos)
            $stmtMov = $pdo->prepare("
                SELECT
                    COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'EFECTIVO' THEN monto_movimiento ELSE 0 END), 0) AS total_efectivo,
                    COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'SALIDA' THEN monto_movimiento ELSE 0 END), 0) AS total_salidas,
                    COALESCE(SUM(CASE WHEN UPPER(tipo_movimiento) = 'TRANSFERENCIA' THEN monto_movimiento ELSE 0 END), 0) AS total_transferencias
                FROM movimientos_turno_caja
                WHERE id_turno_caja = :id_turno
                  AND UPPER(estado_registro) = 'ACTIVO'
            ");
            $stmtMov->execute([':id_turno' => $idTurnoCaja]);
            $mov = $stmtMov->fetch(PDO::FETCH_ASSOC) ?: [];

            // Fiados CXC del turno
            $stmtCxc = $pdo->prepare("
                SELECT COALESCE(SUM(monto_operacion), 0) AS total_cxc
                FROM operaciones_cartera_clientes
                WHERE id_turno_caja = :id_turno
                  AND UPPER(estado_registro) = 'ACTIVO'
                  AND UPPER(tipo_operacion) NOT IN ('ABONO', 'PAGO', 'ABONO_CXC')
            ");
            $stmtCxc->execute([':id_turno' => $idTurnoCaja]);
            $totalCxc = (float) ($stmtCxc->fetchColumn() ?: 0);

            // Remesa verificada si existe
            $remesaMonto = null;
            if ($idRemesa > 0) {
                $stmtRem = $pdo->prepare("
                    SELECT COALESCE(monto_recibido, monto_declarado)
                    FROM remesas_efectivo_caja
                    WHERE id_remesa_efectivo = :id_remesa
                      AND UPPER(estado_registro) = 'ACTIVO'
                    LIMIT 1
                ");
                $stmtRem->execute([':id_remesa' => $idRemesa]);
                $val = $stmtRem->fetchColumn();
                if ($val !== false && $val !== null) {
                    $remesaMonto = (float) $val;
                }
            }

            $baseInicial = (float) $turno['monto_base_inicial'];
            $ingresosEfectivo = (float) ($mov['total_efectivo'] ?? 0);
            $salidas = (float) ($mov['total_salidas'] ?? 0);
            $transferencias = (float) ($mov['total_transferencias'] ?? 0);

            $efectivoTeorico = round($baseInicial + $ingresosEfectivo - $salidas, 2);
            $efectivoFisico = $remesaMonto !== null ? round($remesaMonto, 2) : $efectivoTeorico;

            // Cruce operativo contra Venta Bruta POS
            $totalOperativo = round($efectivoFisico + $transferencias + $totalCxc + $salidas, 2);
            $diferencia = round($totalOperativo - $ventaBrutaPos, 2);

            $upd = $pdo->prepare("
                UPDATE turnos_caja
                SET monto_venta_bruta_pos = :venta_pos,
                    monto_base_entregada = :base_entregada,
                    monto_efectivo_teorico = :efectivo_teorico,
                    monto_efectivo_fisico = :efectivo_fisico,
                    monto_diferencia = :diferencia,
                    estado_turno = 'cerrado',
                    id_usuario_arqueo = :id_auditor
                WHERE id_turno_caja = :id_turno
            ");
            $upd->execute([
                ':venta_pos' => $ventaBrutaPos,
                ':base_entregada' => $baseInicial,
                ':efectivo_teorico' => $efectivoTeorico,
                ':efectivo_fisico' => $efectivoFisico,
                ':diferencia' => $diferencia,
                ':id_auditor' => $idUsuarioAuditor,
                ':id_turno' => $idTurnoCaja,
            ]);

            $pdo->commit();

            return [
                'id_turno_caja' => $idTurnoCaja,
                'monto_venta_bruta_pos' => $ventaBrutaPos,
                'monto_efectivo_teorico' => $efectivoTeorico,
                'monto_efectivo_fisico' => $efectivoFisico,
                'monto_diferencia' => $diferencia,
                'estado_liquidacion' => $diferencia == 0.0 ? 'CUADRADA' : 'DESCUADRE',
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}