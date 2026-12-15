<?php

declare(strict_types=1);

class NotificacionController
{
    public static function listar(): void
    {
        $sesion = exigirAutenticacion(['Cajero', 'Contadora', 'Administrador']);
        $pdo = ConexionBD::obtener();
        $idUsuario = (int) $sesion['id_usuario'];

        responderExito([
            'sin_leer' => NotificacionModel::contarNoLeidas($pdo, $idUsuario),
            'notificaciones' => NotificacionModel::listarPorUsuario($pdo, $idUsuario),
        ]);
    }

    public static function resumenPolling(): void
    {
        $sesion = exigirAutenticacion(['Cajero', 'Contadora', 'Administrador']);
        $pdo = ConexionBD::obtener();
        $idUsuario = (int) $sesion['id_usuario'];

        responderExito([
            'sin_leer' => NotificacionModel::contarNoLeidas($pdo, $idUsuario),
        ]);
    }

    public static function marcarTodasLeidas(): void
    {
        $sesion = exigirAutenticacion(['Cajero', 'Contadora', 'Administrador']);
        $pdo = ConexionBD::obtener();

        NotificacionModel::marcarTodasLeidas($pdo, (int) $sesion['id_usuario']);
        responderExito(['sin_leer' => 0], 'Notificaciones marcadas como leídas.');
    }

    public static function marcarUnaLeida(): void
    {
        $sesion = exigirAutenticacion(['Cajero', 'Contadora', 'Administrador']);
        $datos = leerCuerpoJson();
        $idNotificacion = (int) ($datos['id_notificacion'] ?? 0);

        if ($idNotificacion <= 0) {
            responderError('ID de notificación inválido.', 400);
        }

        $pdo = ConexionBD::obtener();
        NotificacionModel::marcarUnaLeida($pdo, (int) $sesion['id_usuario'], $idNotificacion);
        responderExito(null, 'Notificación marcada como leída.');
    }
}