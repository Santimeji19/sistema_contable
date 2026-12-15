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
            // 1. Idempotencia: si el mismo codigo_transaccion_local ya existe, devolver ese turno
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

            // 2. Evitar doble turno abierto para el mismo usuario (bloqueo de fila)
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

            // 3. Evitar que otra persona abra una caja que ya tiene un turno abierto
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

            // 4. Insertar turno nuevo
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

    public static function marcarPendienteArqueo(PDO $pdo, int $idTurno, ?string $observacion): void
    {
        $stmt = $pdo->prepare(
            "UPDATE turnos_caja
             SET estado_turno = 'pendiente_arqueo',
                 fecha_hora_cierre = NOW(),
                 observacion_cierre = :observacion
             WHERE id_turno_caja = :id_turno
               AND estado_turno = 'abierto'"
        );
        $stmt->execute([
            ':observacion' => $observacion,
            ':id_turno' => $idTurno,
        ]);
    }
}