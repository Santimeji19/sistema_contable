<?php

declare(strict_types=1);

final class ContadoraInicioModel
{
    public static function obtenerDashboard(): array
    {
        $pdo = ConexionBD::obtener();

        // 1. Turnos cerrados o pendientes con su cálculo real de efectivo (sin reiniciar por fecha)
        $sqlAuditorias = "
            SELECT
                r.id_remesa_efectivo,
                t.id_turno_caja,
                t.id_caja,
                c.id_sede,
                COALESCE(NULLIF(r.numero_sobre, ''), CONCAT('TUR-', LPAD(t.id_turno_caja, 4, '0'))) AS identificador,
                s.nombre_sede,
                c.nombre_caja,
                u.nombre_completo AS cajero,
                t.monto_base_inicial AS base_inicial,
                COALESCE(mov.total_efectivo, 0) AS ingresos_efectivo,
                COALESCE(mov.total_salidas, 0) AS salidas_efectivo,
                COALESCE(mov.total_transferencias, 0) AS transferencias,
                (t.monto_base_inicial + COALESCE(mov.total_efectivo, 0) - COALESCE(mov.total_salidas, 0)) AS efectivo_esperado,
                COALESCE(
                    r.monto_declarado,
                    (t.monto_base_inicial + COALESCE(mov.total_efectivo, 0) - COALESCE(mov.total_salidas, 0))
                ) AS monto_declarado,
                r.monto_recibido,
                r.monto_diferencia_remesa,
                COALESCE(r.estado_verificacion, 'PENDIENTE') AS estado_verificacion,
                r.observacion_auditoria,
                COALESCE(r.fecha_hora_declaracion, t.fecha_hora_cierre, t.fecha_hora_apertura) AS fecha_hora_declaracion,
                t.estado_turno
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
            LEFT JOIN remesas_efectivo_caja r
                ON r.id_turno_caja = t.id_turno_caja
               AND UPPER(r.estado_registro) = 'ACTIVO'
            WHERE t.estado_turno IN ('pendiente_arqueo', 'cerrado')
            ORDER BY
                CASE WHEN COALESCE(UPPER(r.estado_verificacion), 'PENDIENTE') = 'PENDIENTE' THEN 0 ELSE 1 END ASC,
                COALESCE(t.fecha_hora_cierre, t.fecha_hora_apertura) DESC
            LIMIT 20
        ";
        $auditorias = $pdo->query($sqlAuditorias)->fetchAll(PDO::FETCH_ASSOC);

        // 2. KPI Efectivo disponible en caja (pendientes de arqueo; si no hay pendientes, último cierre de cada caja)
        $pendientes = array_filter(
            $auditorias,
            static fn(array $a): bool => strtoupper((string) $a['estado_verificacion']) === 'PENDIENTE'
        );

        $totalEfectivoCaja = 0.0;
        $sedesConEfectivo = [];

        if ($pendientes !== []) {
            foreach ($pendientes as $p) {
                $totalEfectivoCaja += (float) $p['monto_declarado'];
                $sedesConEfectivo[(int) $p['id_sede']] = true;
            }
        } else {
            // Conserva el último cierre confirmado por cada caja (no vuelve a $0 a las 7:00 a.m.)
            $vistosPorCaja = [];
            foreach ($auditorias as $a) {
                $idCaja = (int) $a['id_caja'];
                if (isset($vistosPorCaja[$idCaja])) {
                    continue;
                }
                $vistosPorCaja[$idCaja] = true;
                $totalEfectivoCaja += (float) ($a['monto_recibido'] ?? $a['monto_declarado']);
                $sedesConEfectivo[(int) $a['id_sede']] = true;
            }
        }

        // 3. KPI Descuadres reportados
        $sqlDescuadres = "
            SELECT
                COALESCE(SUM(r.monto_diferencia_remesa), 0) AS total_descuadre,
                COUNT(*) AS turnos_con_diferencia
            FROM remesas_efectivo_caja r
            WHERE UPPER(r.estado_registro) = 'ACTIVO'
              AND r.monto_diferencia_remesa IS NOT NULL
              AND r.monto_diferencia_remesa <> 0
        ";
        $descuadres = $pdo->query($sqlDescuadres)->fetch(PDO::FETCH_ASSOC) ?: ['total_descuadre' => 0, 'turnos_con_diferencia' => 0];

        // 4. KPI Pagos pendientes (CXP)
        $sqlCxpKpi = "
            SELECT
                COALESCE(SUM(monto_bruto_facturado - monto_descuento_acumulado - monto_abonado_acumulado), 0) AS total_pendiente,
                COUNT(*) AS cantidad_facturas
            FROM facturas_proveedores
            WHERE UPPER(estado_registro) = 'ACTIVO'
              AND (monto_bruto_facturado - monto_descuento_acumulado - monto_abonado_acumulado) > 0
        ";
        $cxpKpi = $pdo->query($sqlCxpKpi)->fetch(PDO::FETCH_ASSOC) ?: ['total_pendiente' => 0, 'cantidad_facturas' => 0];

        // 5. KPI Deudas clientes (CXC)
        $sqlCxcKpi = "
            SELECT
                COALESCE(SUM(saldo_cliente), 0) AS total_deudas,
                COUNT(*) AS clientes_con_deuda
            FROM (
                SELECT
                    id_cliente,
                    SUM(
                        CASE
                            WHEN UPPER(tipo_operacion) IN ('ABONO', 'PAGO', 'ABONO_CXC') THEN -monto_operacion
                            ELSE monto_operacion
                        END
                    ) AS saldo_cliente
                FROM operaciones_cartera_clientes
                WHERE UPPER(estado_registro) = 'ACTIVO'
                GROUP BY id_cliente
                HAVING saldo_cliente > 0
            ) saldos
        ";
        $cxcKpi = $pdo->query($sqlCxcKpi)->fetch(PDO::FETCH_ASSOC) ?: ['total_deudas' => 0, 'clientes_con_deuda' => 0];

        // 6. Cuentas por Pagar Próximas
        $sqlCxpLista = "
            SELECT
                fp.id_factura_proveedor,
                fp.id_proveedor,
                p.razon_social_proveedor AS proveedor,
                fp.numero_factura_remision,
                s.nombre_sede,
                fp.fecha_emision_factura,
                fp.monto_bruto_facturado,
                fp.monto_descuento_acumulado,
                fp.monto_abonado_acumulado,
                (fp.monto_bruto_facturado - fp.monto_descuento_acumulado - fp.monto_abonado_acumulado) AS saldo_pendiente,
                fp.estado_factura
            FROM facturas_proveedores fp
            INNER JOIN proveedores p ON p.id_proveedor = fp.id_proveedor
            INNER JOIN sedes s ON s.id_sede = fp.id_sede
            WHERE UPPER(fp.estado_registro) = 'ACTIVO'
              AND (fp.monto_bruto_facturado - fp.monto_descuento_acumulado - fp.monto_abonado_acumulado) > 0
            ORDER BY fp.fecha_emision_factura ASC, fp.id_factura_proveedor DESC
            LIMIT 15
        ";
        $cuentasPorPagar = $pdo->query($sqlCxpLista)->fetchAll(PDO::FETCH_ASSOC);

        return [
            'kpis' => [
                'total_recaudado_hoy' => round($totalEfectivoCaja, 2),
                'sedes_consolidadas' => count($sedesConEfectivo),
                'descuadres_reportados' => (float) $descuadres['total_descuadre'],
                'turnos_con_diferencia' => (int) $descuadres['turnos_con_diferencia'],
                'pagos_pendientes' => (float) $cxpKpi['total_pendiente'],
                'deudas_por_pagar' => (int) $cxpKpi['cantidad_facturas'],
                'deudas_clientes' => (float) $cxcKpi['total_deudas'],
                'clientes_por_pagar' => (int) $cxcKpi['clientes_con_deuda'],
            ],
            'cuentas_por_pagar' => $cuentasPorPagar,
            'auditorias' => $auditorias,
        ];
    }

    public static function aprobarArqueo(
        int $idRemesa,
        int $idTurnoCaja,
        float $montoRecibido,
        string $notaAuditoria,
        int $idUsuarioAuditor
    ): array {
        $pdo = ConexionBD::obtener();
        $pdo->beginTransaction();

        try {
            $remesa = null;

            if ($idRemesa > 0) {
                $stmt = $pdo->prepare("
                    SELECT id_remesa_efectivo, id_turno_caja, monto_declarado, estado_verificacion
                    FROM remesas_efectivo_caja
                    WHERE id_remesa_efectivo = :id AND UPPER(estado_registro) = 'ACTIVO'
                    FOR UPDATE
                ");
                $stmt->execute([':id' => $idRemesa]);
                $remesa = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            if ($remesa) {
                if (strtoupper((string) $remesa['estado_verificacion']) !== 'PENDIENTE') {
                    throw new RuntimeException('Esta remesa ya fue auditada anteriormente.');
                }

                $idTurnoFinal = (int) $remesa['id_turno_caja'];
                $declarado = (float) $remesa['monto_declarado'];
                $diferencia = round($montoRecibido - $declarado, 2);
                $estado = $diferencia < 0 ? 'FALTANTE' : ($diferencia > 0 ? 'SOBRANTE' : 'EXACTO');

                $upd = $pdo->prepare("
                    UPDATE remesas_efectivo_caja
                    SET monto_recibido = :recibido,
                        monto_diferencia_remesa = :diferencia,
                        estado_verificacion = :estado,
                        id_usuario_auditor = :auditor,
                        observacion_auditoria = :nota,
                        fecha_hora_auditoria = NOW()
                    WHERE id_remesa_efectivo = :id
                ");
                $upd->execute([
                    ':recibido' => $montoRecibido,
                    ':diferencia' => $diferencia,
                    ':estado' => $estado,
                    ':auditor' => $idUsuarioAuditor,
                    ':nota' => $notaAuditoria !== '' ? $notaAuditoria : null,
                    ':id' => $idRemesa,
                ]);
            } else {
                // Cierre anterior que aún no tenía registro en remesas_efectivo_caja: se audita con el conteo físico real
                if ($idTurnoCaja <= 0) {
                    throw new RuntimeException('No se indicó la remesa ni el turno a auditar.');
                }

                $stmtTurno = $pdo->prepare("
                    SELECT id_turno_caja, id_usuario_apertura, monto_base_inicial, fecha_hora_cierre, estado_turno
                    FROM turnos_caja
                    WHERE id_turno_caja = :id_turno
                    FOR UPDATE
                ");
                $stmtTurno->execute([':id_turno' => $idTurnoCaja]);
                $turno = $stmtTurno->fetch(PDO::FETCH_ASSOC);

                if (!$turno) {
                    throw new RuntimeException('El turno indicado no existe.');
                }

                $resumen = TurnoModel::obtenerResumenMovimientosTurno($pdo, $idTurnoCaja);
                $declarado = round(
                    (float) $turno['monto_base_inicial']
                    + (float) $resumen['efectivo']
                    - (float) $resumen['salidas'],
                    2
                );
                $diferencia = round($montoRecibido - $declarado, 2);
                $estado = $diferencia < 0 ? 'FALTANTE' : ($diferencia > 0 ? 'SOBRANTE' : 'EXACTO');
                $numeroSobre = 'REM-' . str_pad((string) $idTurnoCaja, 4, '0', STR_PAD_LEFT);

                $ins = $pdo->prepare("
                    INSERT INTO remesas_efectivo_caja (
                        id_turno_caja,
                        id_usuario_entrega,
                        numero_sobre,
                        monto_declarado,
                        fecha_hora_declaracion,
                        estado_verificacion,
                        id_usuario_auditor,
                        monto_recibido,
                        monto_diferencia_remesa,
                        observacion_auditoria,
                        fecha_hora_auditoria,
                        estado_registro
                    ) VALUES (
                        :id_turno,
                        :id_usuario_entrega,
                        :numero_sobre,
                        :declarado,
                        COALESCE(:fecha_cierre, NOW()),
                        :estado,
                        :auditor,
                        :recibido,
                        :diferencia,
                        :nota,
                        NOW(),
                        'ACTIVO'
                    )
                ");
                $ins->execute([
                    ':id_turno' => $idTurnoCaja,
                    ':id_usuario_entrega' => (int) $turno['id_usuario_apertura'],
                    ':numero_sobre' => $numeroSobre,
                    ':declarado' => $declarado,
                    ':fecha_cierre' => $turno['fecha_hora_cierre'],
                    ':estado' => $estado,
                    ':auditor' => $idUsuarioAuditor,
                    ':recibido' => $montoRecibido,
                    ':diferencia' => $diferencia,
                    ':nota' => $notaAuditoria !== '' ? $notaAuditoria : null,
                ]);
                $idRemesa = (int) $pdo->lastInsertId();
                $idTurnoFinal = $idTurnoCaja;
            }

            // Marcar el turno como cerrado definitivamente
            $updTurno = $pdo->prepare("
                UPDATE turnos_caja
                SET estado_turno = 'cerrado'
                WHERE id_turno_caja = :id_turno
                  AND estado_turno = 'pendiente_arqueo'
            ");
            $updTurno->execute([':id_turno' => $idTurnoFinal]);

            $pdo->commit();

            return [
                'id_remesa_efectivo' => $idRemesa,
                'id_turno_caja' => $idTurnoFinal,
                'monto_declarado' => $declarado,
                'monto_recibido' => $montoRecibido,
                'monto_diferencia_remesa' => $diferencia,
                'efectivo_final_caja' => $montoRecibido,
                'estado_verificacion' => $estado,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function registrarAbonoCxp(
        int $idFactura,
        float $montoAbonar,
        string $medioPago,
        string $observacion,
        int $idUsuarioRegistro
    ): array {
        $pdo = ConexionBD::obtener();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare("
                SELECT
                    id_factura_proveedor,
                    id_proveedor,
                    monto_bruto_facturado,
                    monto_descuento_acumulado,
                    monto_abonado_acumulado
                FROM facturas_proveedores
                WHERE id_factura_proveedor = :id AND UPPER(estado_registro) = 'ACTIVO'
                FOR UPDATE
            ");
            $stmt->execute([':id' => $idFactura]);
            $factura = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$factura) {
                throw new RuntimeException('La factura no existe o fue anulada.');
            }

            $saldoActual = round(
                (float) $factura['monto_bruto_facturado']
                - (float) $factura['monto_descuento_acumulado']
                - (float) $factura['monto_abonado_acumulado'],
                2
            );

            if ($saldoActual <= 0) {
                throw new RuntimeException('Esta factura ya se encuentra pagada.');
            }

            if ($montoAbonar <= 0 || $montoAbonar > $saldoActual) {
                throw new RuntimeException('El monto a abonar debe ser mayor a $0 y no superar el saldo pendiente.');
            }

            // 1. Insertar comprobante de pago
            $insComp = $pdo->prepare("
                INSERT INTO comprobantes_pagos_proveedores (
                    id_proveedor,
                    id_usuario_registro,
                    monto_total_pagado,
                    medio_pago,
                    observacion,
                    fecha_hora_pago,
                    estado_registro
                ) VALUES (
                    :id_proveedor,
                    :id_usuario,
                    :monto,
                    :medio_pago,
                    :observacion,
                    NOW(),
                    'ACTIVO'
                )
            ");
            $insComp->execute([
                ':id_proveedor' => (int) $factura['id_proveedor'],
                ':id_usuario' => $idUsuarioRegistro,
                ':monto' => $montoAbonar,
                ':medio_pago' => $medioPago,
                ':observacion' => $observacion !== '' ? $observacion : null,
            ]);
            $idComprobante = (int) $pdo->lastInsertId();

            // 2. Insertar detalle del pago
            $insDet = $pdo->prepare("
                INSERT INTO detalles_pagos_facturas (
                    id_comprobante_pago,
                    id_factura_proveedor,
                    monto_abonado
                ) VALUES (:id_comprobante, :id_factura, :monto)
            ");
            $insDet->execute([
                ':id_comprobante' => $idComprobante,
                ':id_factura' => $idFactura,
                ':monto' => $montoAbonar,
            ]);

            // 3. Actualizar acumulado y estado de la factura
            $nuevoAbonado = round((float) $factura['monto_abonado_acumulado'] + $montoAbonar, 2);
            $nuevoSaldo = round($saldoActual - $montoAbonar, 2);
            $nuevoEstado = $nuevoSaldo <= 0 ? 'PAGADA' : 'ABONADA';

            $updFact = $pdo->prepare("
                UPDATE facturas_proveedores
                SET monto_abonado_acumulado = :abonado,
                    estado_factura = :estado
                WHERE id_factura_proveedor = :id
            ");
            $updFact->execute([
                ':abonado' => $nuevoAbonado,
                ':estado' => $nuevoEstado,
                ':id' => $idFactura,
            ]);

            $pdo->commit();

            return [
                'id_comprobante_pago' => $idComprobante,
                'id_factura_proveedor' => $idFactura,
                'monto_abonado' => $montoAbonar,
                'nuevo_saldo' => $nuevoSaldo,
                'estado_factura' => $nuevoEstado,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}