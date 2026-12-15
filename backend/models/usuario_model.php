<?php

declare(strict_types=1);

class UsuarioModel
{
    public static function buscarPorNombreUsuario(PDO $pdo, string $nombreUsuario): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT u.id_usuario, u.nombre_completo, u.nombre_usuario, u.contrasena_hash,
                    u.usuario_activo, u.id_sede, r.nombre_rol AS rol, s.nombre_sede
             FROM usuarios u
             INNER JOIN roles r ON r.id_rol = u.id_rol
             LEFT JOIN sedes s ON s.id_sede = u.id_sede
             WHERE u.nombre_usuario = :usuario
             LIMIT 1'
        );
        $stmt->execute([':usuario' => $nombreUsuario]);
        $fila = $stmt->fetch();

        return $fila ?: null;
    }
}