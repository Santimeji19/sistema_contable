<?php

declare(strict_types=1);

class ConexionBD
{
    private static ?PDO $instancia = null;

    public static function obtener(): PDO
    {
        if (self::$instancia instanceof PDO) {
            return self::$instancia;
        }

        $host = env('DB_HOST');
        $puerto = env('DB_PORT', '4000');
        $baseDatos = env('DB_NAME', 'sistema_contable');
        $usuario = env('DB_USER');
        $contrasena = env('DB_PASS');
        $rutaCa = env('DB_SSL_CA', '/etc/ssl/certs/ca-certificates.crt');

        if (!$host || !$usuario || $contrasena === null) {
            throw new RuntimeException('Faltan variables de entorno de conexión a la base de datos.');
        }

        $dsn = "mysql:host={$host};port={$puerto};dbname={$baseDatos};charset=utf8mb4";

        $opciones = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 10,
        ];

        if ($rutaCa && is_file($rutaCa)) {
            $opciones[PDO::MYSQL_ATTR_SSL_CA] = $rutaCa;
            $opciones[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }

        self::$instancia = new PDO($dsn, $usuario, $contrasena, $opciones);
        self::$instancia->exec("SET time_zone = '-05:00'");

        return self::$instancia;
    }
}