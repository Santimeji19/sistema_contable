<?php

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/../config/entorno.php';
cargarEntorno(__DIR__ . '/../.env');

require_once __DIR__ . '/../utils/respuesta.php';
require_once __DIR__ . '/../utils/jwt.php';
require_once __DIR__ . '/../utils/validador.php';
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../middlewares/autenticacion_middleware.php';
require_once __DIR__ . '/../services/notificacion_service.php';

// Modelos
require_once __DIR__ . '/../models/usuario_model.php';
require_once __DIR__ . '/../models/turno_model.php';
require_once __DIR__ . '/../models/cartera_model.php';
require_once __DIR__ . '/../models/movimiento_model.php';
require_once __DIR__ . '/../models/traslado_model.php';
require_once __DIR__ . '/../models/notificacion_model.php';
require_once __DIR__ . '/../models/contadora_inicio_model.php';
require_once __DIR__ . '/../models/cuadre_model.php';


// Dentro del match:
$metodo === 'GET' && $ruta === '/api/contadora/cuadres' => CuadresController::listar(),
$metodo === 'GET' && $ruta === '/api/contadora/cuadres/detalle' => CuadresController::detalleTurno(),
$metodo === 'POST' && $ruta === '/api/contadora/cuadres/liquidar' => CuadresController::liquidar(),

// Controladores
require_once __DIR__ . '/../controllers/autenticacion_controller.php';
require_once __DIR__ . '/../controllers/turno_controller.php';
require_once __DIR__ . '/../controllers/movimiento_controller.php';
require_once __DIR__ . '/../controllers/traslado_controller.php';
require_once __DIR__ . '/../controllers/notificacion_controller.php';
require_once __DIR__ . '/../controllers/contadora_inicio_controller.php';
require_once __DIR__ . '/../controllers/cuadre_controller.php';

configurarCabecerasApi();

set_exception_handler(static function (Throwable $e): void {
    error_log('[API ERROR] ' . $e->getMessage());
    responderError('Error interno del servidor.', 500, $e->getMessage());
});

$metodo = $_SERVER['REQUEST_METHOD'];
$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$ruta = rtrim($ruta, '/') ?: '/';

match (true) {
    $metodo === 'GET' && $ruta === '/api/salud' => (static function (): void {
        ConexionBD::obtener()->query('SELECT 1');
        responderExito(['estado' => 'conectado'], 'Conexión a TiDB Cloud operativa.');
    })(),

    // Contadora — Módulo 1 (Inicio)
    $metodo === 'GET' && $ruta === '/api/contadora/inicio' => ContadoraInicioController::obtenerDashboard(),
    $metodo === 'POST' && $ruta === '/api/contadora/arqueos/aprobar' => ContadoraInicioController::aprobarArqueo(),
    $metodo === 'POST' && $ruta === '/api/contadora/cxp/abonar' => ContadoraInicioController::registrarAbonoCxp(),

    // Autenticación
    $metodo === 'POST' && $ruta === '/api/auth/login' => AutenticacionController::login(),

    // Turnos
    $metodo === 'GET' && $ruta === '/api/turnos/catalogos' => TurnoController::obtenerCatalogos(),
    $metodo === 'GET' && $ruta === '/api/turnos/activo' => TurnoController::obtenerTurnoActivo(),
    $metodo === 'GET' && $ruta === '/api/turnos/historial' => TurnoController::listarHistorial(),
    $metodo === 'POST' && $ruta === '/api/turnos/abrir' => TurnoController::abrirTurno(),
    $metodo === 'POST' && $ruta === '/api/turnos/cerrar' => TurnoController::cerrarTurno(),

    // Movimientos, CXC y Factura Proveedores
    $metodo === 'GET' && $ruta === '/api/movimientos/turno' => MovimientoController::obtenerResumenYHistorial(),
    $metodo === 'POST' && $ruta === '/api/movimientos/cxc' => MovimientoController::registrarCxc(),
    $metodo === 'POST' && $ruta === '/api/movimientos/caja' => MovimientoController::registrarMovimientoCaja(),
    $metodo === 'POST' && $ruta === '/api/movimientos/factura-proveedor' => MovimientoController::registrarFacturaProveedor(),

    // Traslados y movimientos de carne
    $metodo === 'GET' && $ruta === '/api/traslados/pendientes' => TrasladoController::listarPendientes(),
    $metodo === 'POST' && $ruta === '/api/traslados' => TrasladoController::registrarMovimientoCarne(),
    $metodo === 'POST' && $ruta === '/api/traslados/confirmar' => TrasladoController::confirmarRecepcion(),
    $metodo === 'POST' && $ruta === '/api/traslados/novedad' => TrasladoController::reportarNovedad(),

    // Notificaciones automáticas
    $metodo === 'GET' && $ruta === '/api/notificaciones' => NotificacionController::listar(),
    $metodo === 'GET' && $ruta === '/api/notificaciones/resumen' => NotificacionController::resumenPolling(),
    $metodo === 'POST' && $ruta === '/api/notificaciones/leer-todas' => NotificacionController::marcarTodasLeidas(),
    $metodo === 'POST' && $ruta === '/api/notificaciones/leer' => NotificacionController::marcarUnaLeida(),


    // Dentro del match:
    $metodo === 'GET' && $ruta === '/api/contadora/cuadres' => CuadreController::listar(),
    $metodo === 'GET' && $ruta === '/api/contadora/cuadres/detalle' => CuadreController::detalleTurno(),
    $metodo === 'POST' && $ruta === '/api/contadora/cuadres/liquidar' => CuadreController::liquidar(),

    default => responderError("Ruta no encontrada: {$metodo} {$ruta}", 404),
};