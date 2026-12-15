<?php

declare(strict_types=1);

class TrasladoModel
{
    public static function buscarSedePorNombreOId(PDO $pdo, string $valor): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT id_sede, nombre_sede FROM sedes
             WHERE id_sede = :id OR LOWER(nombre_sede) = LOWER(:nombre)
             LIMIT 1'
        );
        $stmt->execute([
            ':id' => is_numeric($valor) ? (int) $valor : 0,
            ':nombre' => $valor,
        ]);
        $fila = $stmt->fetch();

        return $fila ?: null;
    }

    public static function buscarOCrearCorte(PDO $pdo, string $nombreCorte): array
    {
        $stmt = $pdo->prepare(
            'SELECT id_corte_carnico, nombre_corte, costo_actual_kilogramo
             FROM cortes_carnicos
             WHERE LOWER(nombre_corte) = LOWER(:nombre)
             LIMIT 1'
        );
        $stmt->execute([':nombre' => $nombreCorte]);
        $existente = $stmt->fetch();

        if ($existente) {
            return $existente;
        }

        $stmtInsert = $pdo->prepare(
            "INSERT INTO cortes_carnicos (nombre_corte, categoria_corte, costo_actual_kilogramo)
             VALUES (:nombre, 'Res', 0.00)"
        );
        $stmtInsert->execute([':nombre' => $nombreCorte]);

        return [
            'id_corte_carnico' => (int) $pdo->lastInsertId(),
            'nombre_corte' => $nombreCorte,
            'costo_actual_kilogramo' => 0.00,
        ];
    }

    public static function crearTrasladoConDetalle(
        PDO $pdo,
        int $idSedeOrigen,
        int $idSedeDestino,
        int $idUsuarioDespacho,
        int $idCorte,
        float $pesoKg,
        float $costoKg,
        ?string $observacion
    ): int {
        $valorLinea = round($pesoKg * $costoKg, 2);

        $stmt = $pdo->prepare(
            "INSERT INTO traslados_mercancia
             (id_sede_origen, id_sede_destino, id_usuario_despacho,
              valor_total_traslado, observacion_despacho, estado_recepcion)
             VALUES (:origen, :destino, :usuario, :valor, :obs, 'en_transito')"
        );
        $stmt->execute([
            ':origen' => $idSedeOrigen,
            ':destino' => $idSedeDestino,
            ':usuario' => $idUsuarioDespacho,
            ':valor' => $valorLinea,
            ':obs' => $observacion,
        ]);

        $idTraslado = (int) $pdo->lastInsertId();

        $stmtDet = $pdo->prepare(
            'INSERT INTO detalles_traslados_mercancia
             (id_traslado_mercancia, id_corte_carnico, peso_kilogramos,
              costo_por_kilogramo_aplicado, valor_total_linea)
             VALUES (:id_traslado, :id_corte, :peso, :costo, :valor)'
        );
        $stmtDet->execute([
            ':id_traslado' => $idTraslado,
            ':id_corte' => $idCorte,
            ':peso' => $pesoKg,
            ':costo' => $costoKg,
            ':valor' => $valorLinea,
        ]);

        return $idTraslado;
    }

    public static function listarPendientesPorSedeDestino(PDO $pdo, int $idSedeDestino): array
    {
        $stmt = $pdo->prepare(
            "SELECT t.id_traslado_mercancia AS id_traslado,
                    t.id_sede_origen,
                    so.nombre_sede AS sede_origen,
                    u.nombre_completo AS despachado_por,
                    DATE_FORMAT(t.fecha_hora_traslado, '%Y-%m-%d %H:%i') AS fecha_hora,
                    c.nombre_corte AS producto,
                    CONCAT(TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM d.peso_kilogramos)), 'kg') AS cantidad,
                    t.observacion_despacho
             FROM traslados_mercancia t
             INNER JOIN detalles_traslados_mercancia d ON d.id_traslado_mercancia = t.id_traslado_mercancia
             INNER JOIN cortes_carnicos c ON c.id_corte_carnico = d.id_corte_carnico
             INNER JOIN sedes so ON so.id_sede = t.id_sede_origen
             INNER JOIN usuarios u ON u.id_usuario = t.id_usuario_despacho
             WHERE t.id_sede_destino = :id_sede
               AND t.estado_recepcion = 'en_transito'
               AND t.estado_registro = 'activo'
             ORDER BY t.fecha_hora_traslado DESC"
        );
        $stmt->execute([':id_sede' => $idSedeDestino]);
        return $stmt->fetchAll();
    }

    public static function obtenerTrasladoPorId(PDO $pdo, int $idTraslado): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT t.id_traslado_mercancia, t.id_sede_origen, t.id_sede_destino,
                    t.id_usuario_despacho, t.estado_recepcion,
                    so.nombre_sede AS sede_origen,
                    c.nombre_corte AS producto,
                    d.peso_kilogramos AS peso
             FROM traslados_mercancia t
             INNER JOIN sedes so ON so.id_sede = t.id_sede_origen
             LEFT JOIN detalles_traslados_mercancia d ON d.id_traslado_mercancia = t.id_traslado_mercancia
             LEFT JOIN cortes_carnicos c ON c.id_corte_carnico = d.id_corte_carnico
             WHERE t.id_traslado_mercancia = :id AND t.estado_registro = 'activo'
             LIMIT 1"
        );
        $stmt->execute([':id' => $idTraslado]);
        $fila = $stmt->fetch();

        return $fila ?: null;
    }

    public static function actualizarRecepcion(
        PDO $pdo,
        int $idTraslado,
        string $estadoRecepcion,
        int $idUsuarioRecepcion,
        ?string $observacion
    ): void {
        $stmt = $pdo->prepare(
            'UPDATE traslados_mercancia
             SET estado_recepcion = :estado,
                 id_usuario_recepcion = :usuario,
                 fecha_hora_recepcion = NOW(),
                 observacion_recepcion = :obs
             WHERE id_traslado_mercancia = :id'
        );
        $stmt->execute([
            ':estado' => $estadoRecepcion,
            ':usuario' => $idUsuarioRecepcion,
            ':obs' => $observacion,
            ':id' => $idTraslado,
        ]);
    }
}