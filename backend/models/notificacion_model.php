<?php

declare(strict_types=1);

class NotificacionModel
{
    public static function listarPorUsuario(PDO $pdo, int $idUsuario, int $limite = 40): array
    {
        $stmt = $pdo->prepare(
            "SELECT n.id_notificacion,
                    n.tipo_evento AS tipo,
                    n.titulo,
                    n.mensaje AS detalle,
                    n.tabla_origen,
                    n.id_registro_origen,
                    DATE_FORMAT(n.fecha_hora_creacion, '%Y-%m-%d %H:%i') AS fecha_hora,
                    u.nombre_completo AS usuario_origen,
                    nu.leida
             FROM notificaciones_usuarios nu
             INNER JOIN notificaciones n ON n.id_notificacion = nu.id_notificacion
             INNER JOIN usuarios u ON u.id_usuario = n.id_usuario_origen
             WHERE nu.id_usuario_destino = :id_usuario
             ORDER BY n.fecha_hora_creacion DESC
             LIMIT {$limite}"
        );
        $stmt->execute([':id_usuario' => $idUsuario]);
        return $stmt->fetchAll();
    }

    public static function contarNoLeidas(PDO $pdo, int $idUsuario): int
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM notificaciones_usuarios
             WHERE id_usuario_destino = :id_usuario AND leida = 0'
        );
        $stmt->execute([':id_usuario' => $idUsuario]);
        return (int) $stmt->fetchColumn();
    }

    public static function marcarTodasLeidas(PDO $pdo, int $idUsuario): void
    {
        $stmt = $pdo->prepare(
            'UPDATE notificaciones_usuarios
             SET leida = 1, fecha_hora_lectura = NOW()
             WHERE id_usuario_destino = :id_usuario AND leida = 0'
        );
        $stmt->execute([':id_usuario' => $idUsuario]);
    }

    public static function marcarUnaLeida(PDO $pdo, int $idUsuario, int $idNotificacion): void
    {
        $stmt = $pdo->prepare(
            'UPDATE notificaciones_usuarios
             SET leida = 1, fecha_hora_lectura = NOW()
             WHERE id_usuario_destino = :id_usuario AND id_notificacion = :id_noti'
        );
        $stmt->execute([
            ':id_usuario' => $idUsuario,
            ':id_noti' => $idNotificacion,
        ]);
    }
}