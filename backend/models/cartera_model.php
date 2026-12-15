<?php

declare(strict_types=1);

class CarteraModel
{
    public static function buscarOCrearCliente(PDO $pdo, int $idSede, string $nombreCliente): int
    {
        $stmt = $pdo->prepare(
            'SELECT id_cliente FROM clientes
             WHERE id_sede = :id_sede AND LOWER(nombre_cliente) = LOWER(:nombre)
             LIMIT 1'
        );
        $stmt->execute([
            ':id_sede' => $idSede,
            ':nombre' => $nombreCliente,
        ]);
        $existente = $stmt->fetch();

        if ($existente) {
            return (int) $existente['id_cliente'];
        }

        $stmtInsert = $pdo->prepare(
            'INSERT INTO clientes (id_sede, nombre_cliente) VALUES (:id_sede, :nombre)'
        );
        $stmtInsert->execute([
            ':id_sede' => $idSede,
            ':nombre' => $nombreCliente,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public static function registrarFiado(
        PDO $pdo,
        int $idCliente,
        int $idTurno,
        int $idUsuario,
        float $monto,
        float $saldoFavor,
        string $numeroFactura,
        ?string $codigoLocal
    ): int {
        $stmt = $pdo->prepare(
            "INSERT INTO operaciones_cartera_clientes
             (id_cliente, id_turno_caja, id_usuario_registro, codigo_transaccion_local,
              tipo_operacion, monto_operacion, numero_comprobante_pos, fecha_consumo_tirilla)
             VALUES (:id_cliente, :id_turno, :id_usuario, :codigo_local,
                     'fiado', :monto, :factura, CURDATE())"
        );
        $stmt->execute([
            ':id_cliente' => $idCliente,
            ':id_turno' => $idTurno,
            ':id_usuario' => $idUsuario,
            ':codigo_local' => $codigoLocal,
            ':monto' => $monto,
            ':factura' => $numeroFactura,
        ]);

        $idOperacion = (int) $pdo->lastInsertId();

        $stmtUpdate = $pdo->prepare(
            'UPDATE clientes
             SET monto_deuda_total = monto_deuda_total + :monto,
                 monto_saldo_favor = monto_saldo_favor + :saldo_favor
             WHERE id_cliente = :id_cliente'
        );
        $stmtUpdate->execute([
            ':monto' => $monto,
            ':saldo_favor' => $saldoFavor,
            ':id_cliente' => $idCliente,
        ]);

        return $idOperacion;
    }

    public static function listarFiadosPorTurno(PDO $pdo, int $idTurno): array
    {
        $stmt = $pdo->prepare(
            "SELECT o.id_operacion_cartera AS id_movimiento,
                    'CXC' AS tipo,
                    c.nombre_cliente AS cliente,
                    o.numero_comprobante_pos AS factura,
                    o.monto_operacion AS monto,
                    o.observacion,
                    o.fecha_hora_operacion AS fecha_hora
             FROM operaciones_cartera_clientes o
             INNER JOIN clientes c ON c.id_cliente = o.id_cliente
             WHERE o.id_turno_caja = :id_turno
               AND o.estado_registro = 'activo'
             ORDER BY o.fecha_hora_operacion DESC"
        );
        $stmt->execute([':id_turno' => $idTurno]);
        return $stmt->fetchAll();
    }
}