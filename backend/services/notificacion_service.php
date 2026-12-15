<?php

declare(strict_types=1);

class NotificacionService
{
    public static function emitir(
        PDO $pdo,
        string $tipoEvento,
        string $titulo,
        string $mensaje,
        string $tablaOrigen,
        int $idRegistroOrigen,
        int $idUsuarioOrigen,
        ?int $idSede = null,
        array $rolesDestino = ['Administrador', 'Contadora'],
        ?int $idSedeFiltroCajeros = null
    ): int {
        $stmt = $pdo->prepare(
            'INSERT INTO notificaciones
             (tipo_evento, titulo, mensaje, tabla_origen, id_registro_origen, id_sede, id_usuario_origen)
             VALUES (:tipo_evento, :titulo, :mensaje, :tabla_origen, :id_registro_origen, :id_sede, :id_usuario_origen)'
        );

        $stmt->execute([
            ':tipo_evento' => $tipoEvento,
            ':titulo' => $titulo,
            ':mensaje' => $mensaje,
            ':tabla_origen' => $tablaOrigen,
            ':id_registro_origen' => $idRegistroOrigen,
            ':id_sede' => $idSede,
            ':id_usuario_origen' => $idUsuarioOrigen,
        ]);

        $idNotificacion = (int) $pdo->lastInsertId();
        $destinatarios = self::resolverDestinatarios($pdo, $rolesDestino, $idSedeFiltroCajeros, $idUsuarioOrigen);

        if ($destinatarios !== []) {
            $stmtDestino = $pdo->prepare(
                'INSERT IGNORE INTO notificaciones_usuarios (id_notificacion, id_usuario_destino)
                 VALUES (:id_notificacion, :id_usuario_destino)'
            );

            foreach ($destinatarios as $idUsuarioDestino) {
                $stmtDestino->execute([
                    ':id_notificacion' => $idNotificacion,
                    ':id_usuario_destino' => $idUsuarioDestino,
                ]);
            }
        }

        return $idNotificacion;
    }

    private static function resolverDestinatarios(
        PDO $pdo,
        array $rolesDestino,
        ?int $idSedeFiltroCajeros,
        int $idUsuarioOrigen
    ): array {
        if ($rolesDestino === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($rolesDestino), '?'));
        $sql = "SELECT u.id_usuario, r.nombre_rol, u.id_sede
                FROM usuarios u
                INNER JOIN roles r ON r.id_rol = u.id_rol
                WHERE u.usuario_activo = 1
                  AND r.nombre_rol IN ({$placeholders})";

        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_values($rolesDestino));
        $filas = $stmt->fetchAll();

        $ids = [];
        foreach ($filas as $fila) {
            $idUsuario = (int) $fila['id_usuario'];
            if ($idUsuario === $idUsuarioOrigen) {
                continue;
            }
            if ($fila['nombre_rol'] === 'Cajero' && $idSedeFiltroCajeros !== null) {
                if ((int) $fila['id_sede'] !== $idSedeFiltroCajeros) {
                    continue;
                }
            }
            $ids[] = $idUsuario;
        }

        return array_values(array_unique($ids));
    }
}