<?php

declare(strict_types=1);

class MovimientoModel
{
    public static function registrarMovimientoCaja(
        PDO $pdo,
        int $idTurno,
        int $idUsuario,
        string $tipo,
        string $categoria,
        ?string $beneficiario,
        float $monto,
        ?string $observacion,
        ?string $codigoLocal
    ): int {
        // 1. Idempotencia: si este codigo_transaccion_local ya fue guardado, devolver su ID sin duplicar
        if ($codigoLocal !== null && $codigoLocal !== '') {
            $stmtExistente = $pdo->prepare(
                'SELECT id_movimiento_turno
                 FROM movimientos_turno_caja
                 WHERE codigo_transaccion_local = :codigo_local
                 LIMIT 1'
            );
            $stmtExistente->execute([':codigo_local' => $codigoLocal]);
            $idExistente = $stmtExistente->fetchColumn();

            if ($idExistente !== false) {
                return (int) $idExistente;
            }
        }

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO movimientos_turno_caja
                 (id_turno_caja, id_usuario_registro, codigo_transaccion_local,
                  tipo_movimiento, categoria_movimiento, beneficiario, monto_movimiento, observacion)
                 VALUES (:id_turno, :id_usuario, :codigo_local,
                         :tipo, :categoria, :beneficiario, :monto, :observacion)'
            );
            $stmt->execute([
                ':id_turno' => $idTurno,
                ':id_usuario' => $idUsuario,
                ':codigo_local' => $codigoLocal,
                ':tipo' => $tipo,
                ':categoria' => $categoria,
                ':beneficiario' => $beneficiario,
                ':monto' => $monto,
                ':observacion' => $observacion,
            ]);

            return (int) $pdo->lastInsertId();
        } catch (PDOException $e) {
            // Respaldo ante condición de carrera si existe índice UNIQUE en codigo_transaccion_local
            if ($e->getCode() === '23000' && $codigoLocal !== null && $codigoLocal !== '') {
                $stmtDup = $pdo->prepare(
                    'SELECT id_movimiento_turno
                     FROM movimientos_turno_caja
                     WHERE codigo_transaccion_local = :codigo_local
                     LIMIT 1'
                );
                $stmtDup->execute([':codigo_local' => $codigoLocal]);
                $idDup = $stmtDup->fetchColumn();

                if ($idDup !== false) {
                    return (int) $idDup;
                }
            }
            throw $e;
        }
    }

    public static function listarMovimientosCajaPorTurno(PDO $pdo, int $idTurno): array
    {
        $stmt = $pdo->prepare(
            "SELECT id_movimiento_turno AS id_movimiento,
                    tipo_movimiento AS tipo,
                    categoria_movimiento AS categoria,
                    beneficiario,
                    monto_movimiento AS monto,
                    numero_soporte AS factura,
                    observacion,
                    fecha_hora_registro AS fecha_hora
             FROM movimientos_turno_caja
             WHERE id_turno_caja = :id_turno
               AND estado_registro = 'activo'
             ORDER BY fecha_hora_registro DESC"
        );
        $stmt->execute([':id_turno' => $idTurno]);
        return $stmt->fetchAll();
    }

    public static function buscarOCrearProveedor(PDO $pdo, string $razonSocial): int
    {
        $razonLimpia = trim($razonSocial);

        $stmt = $pdo->prepare(
            'SELECT id_proveedor FROM proveedores
             WHERE LOWER(TRIM(razon_social_proveedor)) = LOWER(:razon)
             LIMIT 1'
        );
        $stmt->execute([':razon' => $razonLimpia]);
        $existente = $stmt->fetch();

        if ($existente) {
            return (int) $existente['id_proveedor'];
        }

        $stmtInsert = $pdo->prepare(
            'INSERT INTO proveedores (razon_social_proveedor) VALUES (:razon)'
        );
        $stmtInsert->execute([':razon' => $razonLimpia]);

        return (int) $pdo->lastInsertId();
    }

    public static function registrarFacturaProveedor(
        PDO $pdo,
        int $idSede,
        int $idProveedor,
        int $idUsuario,
        string $numeroFactura,
        float $monto
    ): int {
        $facturaLimpia = trim($numeroFactura);

        // Evitar duplicar una factura activa del mismo proveedor en la misma sede
        $stmtExistente = $pdo->prepare(
            "SELECT id_factura_proveedor
             FROM facturas_proveedores
             WHERE id_sede = :id_sede
               AND id_proveedor = :id_proveedor
               AND LOWER(TRIM(numero_factura_remision)) = LOWER(:factura)
               AND estado_registro = 'activo'
             LIMIT 1"
        );
        $stmtExistente->execute([
            ':id_sede' => $idSede,
            ':id_proveedor' => $idProveedor,
            ':factura' => $facturaLimpia,
        ]);
        $idExistente = $stmtExistente->fetchColumn();

        if ($idExistente !== false) {
            return (int) $idExistente;
        }

        $stmt = $pdo->prepare(
            "INSERT INTO facturas_proveedores
             (id_sede, id_proveedor, id_usuario_registro, numero_factura_remision,
              fecha_emision_factura, monto_bruto_facturado, estado_factura)
             VALUES (:id_sede, :id_proveedor, :id_usuario, :factura, CURDATE(), :monto, 'pendiente')"
        );
        $stmt->execute([
            ':id_sede' => $idSede,
            ':id_proveedor' => $idProveedor,
            ':id_usuario' => $idUsuario,
            ':factura' => $facturaLimpia,
            ':monto' => $monto,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public static function listarFacturasProveedorDesde(PDO $pdo, int $idUsuario, string $fechaApertura): array
    {
        $stmt = $pdo->prepare(
            "SELECT f.id_factura_proveedor AS id_movimiento,
                    'FACTURA_PROVEEDORES' AS tipo,
                    p.razon_social_proveedor AS proveedor,
                    f.numero_factura_remision AS factura,
                    f.monto_bruto_facturado AS monto,
                    f.observacion_recepcion AS observacion,
                    f.fecha_hora_registro AS fecha_hora
             FROM facturas_proveedores f
             INNER JOIN proveedores p ON p.id_proveedor = f.id_proveedor
             WHERE f.id_usuario_registro = :id_usuario
               AND f.fecha_hora_registro >= :fecha_apertura
               AND f.estado_registro = 'activo'
             ORDER BY f.fecha_hora_registro DESC"
        );
        $stmt->execute([
            ':id_usuario' => $idUsuario,
            ':fecha_apertura' => $fechaApertura,
        ]);
        return $stmt->fetchAll();
    }
}