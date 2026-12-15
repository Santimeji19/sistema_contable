<?php

declare(strict_types=1);

class AutenticacionController
{
    public static function login(): void
    {
        $datos = leerCuerpoJson();
        $nombreUsuario = trim((string) ($datos['nombre_usuario'] ?? ''));
        $contrasena = (string) ($datos['contrasena'] ?? '');

        if ($nombreUsuario === '' || $contrasena === '') {
            responderError('Debes ingresar usuario y contraseña.', 400);
        }

        $pdo = ConexionBD::obtener();
        $usuario = UsuarioModel::buscarPorNombreUsuario($pdo, $nombreUsuario);

        if (!$usuario || !password_verify($contrasena, $usuario['contrasena_hash'])) {
            responderError('Usuario o contraseña incorrectos.', 401);
        }

        if ((int) $usuario['usuario_activo'] !== 1) {
            responderError('Este usuario se encuentra inactivo.', 403);
        }

        $token = generarTokenJwt([
            'id_usuario' => (int) $usuario['id_usuario'],
            'nombre_completo' => $usuario['nombre_completo'],
            'rol' => $usuario['rol'],
            'id_sede' => $usuario['id_sede'] !== null ? (int) $usuario['id_sede'] : null,
        ]);

        responderExito([
            'token' => $token,
            'usuario' => [
                'id_usuario' => (int) $usuario['id_usuario'],
                'nombre_completo' => $usuario['nombre_completo'],
                'nombre_usuario' => $usuario['nombre_usuario'],
                'rol' => $usuario['rol'],
                'id_sede' => $usuario['id_sede'] !== null ? (int) $usuario['id_sede'] : null,
                'nombre_sede' => $usuario['nombre_sede'],
            ],
        ], 'Inicio de sesión exitoso.');
    }
}