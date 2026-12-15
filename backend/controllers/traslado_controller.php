<?php

declare(strict_types=1);

class TrasladoController
{
    public static function listarPendientes(): void
    {
        $sesion = exigirAutenticacion(['Cajero', 'Contadora', 'Administrador']);
        $pdo = ConexionBD::obtener();

        $idSede = (int) ($sesion['id_sede'] ?? 0);
        if ($idSede <= 0) {
            responderExito([]);
        }

        $pendientes = TrasladoModel::listarPendientesPorSedeDestino($pdo, $idSede);
        responderExito($pendientes);
    }

    public static function registrarMovimientoCarne(): void
    {
        $sesion = exigirAutenticacion(['Cajero', 'Contadora', 'Administrador']);
        $datos = leerCuerpoJson();

        $tipoMov = trim((string) ($datos['tipo'] ?? 'Traslado de carne'));
        $sedeDestinoTexto = trim((string) ($datos['sede_destino'] ?? ''));
        $pesoTexto = trim((string) ($datos['peso'] ?? ''));
        $corteNombre = trim((string) ($datos['corte'] ?? ''));
        $observacion = trim((string) ($datos['observacion'] ?? ''));

        $pesoKg = (float) preg_replace('/[^0-9.]/', '', str_replace(',', '.', $pesoTexto));

        if ($sedeDestinoTexto === '' || $corteNombre === '' || $pesoKg <= 0) {
            responderError('Sede destino, corte y un peso válido en Kg son obligatorios.', 400);
        }

        $pdo = ConexionBD::obtener();
        $idSedeOrigen = (int) ($sesion['id_sede'] ?? 1);
        $sedeDestino = TrasladoModel::buscarSedePorNombreOId($pdo, $sedeDestinoTexto);

        if (!$sedeDestino) {
            responderError('La sede destino seleccionada no existe.', 404);
        }

        $pdo->beginTransaction();
        try {
            $corte = TrasladoModel::buscarOCrearCorte($pdo, $corteNombre);
            $idSedeDestino = (int) $sedeDestino['id_sede'];
            $idTraslado = 0;

            if ($idSedeDestino !== $idSedeOrigen) {
                $idTraslado = TrasladoModel::crearTrasladoConDetalle(
                    $pdo,
                    $idSedeOrigen,
                    $idSedeDestino,
                    (int) $sesion['id_usuario'],
                    (int) $corte['id_corte_carnico'],
                    $pesoKg,
                    (float) $corte['costo_actual_kilogramo'],
                    $observacion !== '' ? $observacion : null
                );
            }

            $mensaje = "{$corte['nombre_corte']} ({$pesoKg}kg) — {$tipoMov} hacia {$sedeDestino['nombre_sede']}";
            if ($observacion !== '') {
                $mensaje .= " ({$observacion})";
            }

            NotificacionService::emitir(
                $pdo,
                $idTraslado > 0 ? 'TRASLADO_CARNE' : 'MOVIMIENTO_CARNE',
                $tipoMov,
                $mensaje,
                'traslados_mercancia',
                $idTraslado,
                (int) $sesion['id_usuario'],
                $idSedeDestino,
                ['Cajero', 'Contadora', 'Administrador'],
                $idSedeDestino
            );

            $pdo->commit();
            responderExito(['id_traslado' => $idTraslado], 'Movimiento de carne registrado.', 201);
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function confirmarRecepcion(): void
    {
        $sesion = exigirAutenticacion(['Cajero']);
        $datos = leerCuerpoJson();
        $idTraslado = (int) ($datos['id_traslado'] ?? 0);

        if ($idTraslado <= 0) {
            responderError('Identificador de traslado inválido.', 400);
        }

        $pdo = ConexionBD::obtener();
        $traslado = TrasladoModel::obtenerTrasladoPorId($pdo, $idTraslado);
        if (!$traslado || $traslado['estado_recepcion'] !== 'en_transito') {
            responderError('El traslado no existe o ya fue gestionado.', 404);
        }

        $pdo->beginTransaction();
        try {
            TrasladoModel::actualizarRecepcion($pdo, $idTraslado, 'confirmado', (int) $sesion['id_usuario'], null);

            NotificacionService::emitir(
                $pdo,
                'CONFIRMACION_TRASLADO',
                'Traslado de carne confirmado',
                "{$sesion['nombre_completo']} confirmó recepción de {$traslado['producto']} ({$traslado['peso']}kg) desde {$traslado['sede_origen']}.",
                'traslados_mercancia',
                $idTraslado,
                (int) $sesion['id_usuario'],
                (int) $traslado['id_sede_destino'],
                ['Cajero', 'Contadora', 'Administrador'],
                (int) $traslado['id_sede_origen']
            );

            $pdo->commit();
            responderExito(['id_traslado' => $idTraslado, 'estado' => 'confirmado'], 'Recepción confirmada.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function reportarNovedad(): void
    {
        $sesion = exigirAutenticacion(['Cajero']);
        $datos = leerCuerpoJson();
        $idTraslado = (int) ($datos['id_traslado'] ?? 0);
        $observacion = trim((string) ($datos['observacion'] ?? ''));

        if ($idTraslado <= 0 || $observacion === '') {
            responderError('Debes indicar el traslado y describir la novedad.', 400);
        }

        $pdo = ConexionBD::obtener();
        $traslado = TrasladoModel::obtenerTrasladoPorId($pdo, $idTraslado);
        if (!$traslado || $traslado['estado_recepcion'] !== 'en_transito') {
            responderError('El traslado no existe o ya fue gestionado.', 404);
        }

        $pdo->beginTransaction();
        try {
            TrasladoModel::actualizarRecepcion($pdo, $idTraslado, 'con_novedad', (int) $sesion['id_usuario'], $observacion);

            NotificacionService::emitir(
                $pdo,
                'NOVEDAD_TRASLADO',
                'Novedad en traslado de carne',
                "{$sesion['nombre_completo']} reportó novedad en {$traslado['producto']} ({$traslado['peso']}kg): {$observacion}",
                'traslados_mercancia',
                $idTraslado,
                (int) $sesion['id_usuario'],
                (int) $traslado['id_sede_destino'],
                ['Cajero', 'Contadora', 'Administrador'],
                (int) $traslado['id_sede_origen']
            );

            $pdo->commit();
            responderExito(['id_traslado' => $idTraslado, 'estado' => 'con_novedad'], 'Novedad registrada.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}