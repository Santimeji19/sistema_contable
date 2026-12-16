<?php

declare(strict_types=1);

final class ContadoraInicioModel
{
    public static function obtenerDashboard(): array
    {
        $pdo = ConexionBD::obtener();

        // 1. KPI: Total recaudado hoy (remesas declaradas hoy)
        $sqlRecaudo = "
            SELECT
                COALESCE(SUM(COALESCE(r.monto_recibido, r.monto_declarado)), 0) AS total_recaudado,
                COUNT(DISTINCT c.id_sede) AS total_sedes
            FROM remesas_efectivo_caja r
            INNER JOIN turnos_caja t ON t.id_turno_caja = r.id_turno_caja
            INNER JOIN cajas c ON c.id_caja = t.id_caja
            WHERE UPPER(r.estado_registro) = 'ACTIVO'
              AND DATE(r.fecha_hora_declaracion) = CURDATE()
        ";
        $recaudo = $pdo->query($sqlRecaudo)->fetch(PDO::FETCH_ASSOC) ?: ['total_recaudado' => 0, 'total_sedes' => 0];

        // 2. KPI: Descuadres reportados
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

        // 3. KPI: Pagos pendientes (CXP)
        $sqlCxpKpi = "
            SELECT
                COALESCE(SUM(monto_bruto_facturado - monto_descuento_acumulado - monto_abonado_acumulado), 0) AS total_pendiente,
                COUNT(*) AS cantidad_facturas
            FROM facturas_proveedores
            WHERE UPPER(estado_registro) = 'ACTIVO'
              AND (monto_bruto_facturado - monto_descuento_acumulado - monto_abonado_acumulado) > 0
        ";
        $cxpKpi = $pdo->query($sqlCxpKpi)->fetch(PDO::FETCH_ASSOC) ?: ['total_pendiente' => 0, 'cantidad_facturas' => 0];

        // 4. KPI: Deudas clientes (CXC)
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

        // 5. Panel izquierdo: Cuentas por Pagar Próximas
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

        // 6. Panel derecho: Auditorías Pendientes y recientes
        $sqlAuditorias = "
            SELECT
                r.id_remesa_efectivo,
                r.id_turno_caja,
                COALESCE(NULLIF(r.numero_sobre, ''), CONCAT('REM-', LPAD(r.id_remesa_efectivo, 4, '0'))) AS identificador,
                s.nombre_sede,
                u.nombre_completo AS cajero,
                r.monto_declarado,
                r.monto_recibido,
                r.monto_diferencia_remesa,
                r.estado_verificacion,
                r.observacion_auditoria,
                r.fecha_hora_declaracion
            FROM remesas_efectivo_caja r
            INNER JOIN turnos_caja t ON t.id_turno_caja = r.id_turno_caja
            INNER JOIN cajas c ON c.id_caja = t.id_caja
            INNER JOIN sedes s ON s.id_sede = c.id_sede
            INNER JOIN usuarios u ON u.id_usuario = r.id_usuario_entrega
            WHERE UPPER(r.estado_registro) = 'ACTIVO'
            ORDER BY
                CASE WHEN UPPER(r.estado_verificacion) = 'PENDIENTE' THEN 0 ELSE 1 END ASC,
                r.fecha_hora_declaracion DESC
            LIMIT 15
        ";
        $auditorias = $pdo->query($sqlAuditorias)->fetchAll(PDO::FETCH_ASSOC);

        return [
            'kpis' => [
                'total_recaudado_hoy' => (float) $recaudo['total_recaudado'],
                'sedes_consolidadas' => (int) $recaudo['total_sedes'],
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
        float $montoRecibido,
        string $notaAuditoria,
        int $idUsuarioAuditor
    ): array {
        $pdo = ConexionBD::obtener();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare("
                SELECT id_remesa_efectivo, monto_declarado, estado_verificacion
                FROM remesas_efectivo_caja
                WHERE id_remesa_efectivo = :id AND UPPER(estado_registro) = 'ACTIVO'
                FOR UPDATE
            ");
            $stmt->execute([':id' => $idRemesa]);
            $remesa = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$remesa) {
                throw new RuntimeException('La remesa no existe o fue anulada.');
            }

            if (strtoupper((string) $remesa['estado_verificacion']) !== 'PENDIENTE') {
                throw new RuntimeException('Esta remesa ya fue auditada anteriormente.');
            }

            $declarado = (float) $remesa['monto_declarado'];
            $diferencia = round($montoRecibido - $declarado, 2);

            $estado = 'EXACTO';
            if ($diferencia < 0) {
                $estado = 'FALTANTE';
            } elseif ($diferencia > 0) {
                $estado = 'SOBRANTE';
            }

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

            $pdo->commit();

            return [
                'id_remesa_efectivo' => $idRemesa,
                'monto_declarado' => $declarado,
                'monto_recibido' => $montoRecibido,
                'monto_diferencia_remesa' => $diferencia,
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