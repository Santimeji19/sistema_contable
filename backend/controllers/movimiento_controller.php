<?php

declare(strict_types=1);

class MovimientoController
{
    public static function obtenerResumenYHistorial(): void
    {
        $sesion = exigirAutenticacion(['Cajero']);
        $pdo = ConexionBD::obtener();

        $turno = TurnoModel::obtenerTurnoAbiertoPorUsuario($pdo, (int) $sesion['id_usuario']);
        if (!$turno) {
            responderError('No tienes un turno abierto.', 404);
        }

        $idTurno = (int) $turno['id_turno'];
        $movsCaja = MovimientoModel::listarMovimientosCajaPorTurno($pdo, $idTurno);
        $fiados = CarteraModel::listarFiadosPorTurno($pdo, $idTurno);
        $facturasProv = MovimientoModel::listarFacturasProveedorDesde(
            $pdo,
            (int) $sesion['id_usuario'],
            (string) $turno['fecha_apertura']
        );

        $todos = array_merge($movsCaja, $fiados, $facturasProv);
        usort($todos, static fn (array $a, array $b): int => strcmp((string) $b['fecha_hora'], (string) $a['fecha_hora']));

        $resumen = [
            'total_registros' => count($todos),
            'cxc' => 0.0,
            'transferencias' => 0.0,
            'salidas' => 0.0,
            'efectivo' => 0.0,
            'facturas_proveedores' => 0.0,
            'total_cuadre' => 0.0,
        ];

        foreach ($todos as $item) {
            $monto = (float) $item['monto'];
            match ($item['tipo']) {
                'CXC' => $resumen['cxc'] += $monto,
                'TRANSFERENCIA' => $resumen['transferencias'] += $monto,
                'SALIDA' => $resumen['salidas'] += $monto,
                'EFECTIVO' => $resumen['efectivo'] += $monto,
                'FACTURA_PROVEEDORES' => $resumen['facturas_proveedores'] += $monto,
                default => null,
            };
        }

        $resumen['total_cuadre'] =
            $resumen['cxc'] + $resumen['transferencias'] + $resumen['salidas'] + $resumen['efectivo'];

        responderExito([
            'resumen' => $resumen,
            'movimientos' => $todos,
        ]);
    }

    public static function registrarCxc(): void
    {
        $sesion = exigirAutenticacion(['Cajero']);
        $datos = leerCuerpoJson();

        $cliente = Validador::textoSeguro((string) ($datos['cliente'] ?? ''), 'Cliente deudor', 120, true);
        $factura = Validador::referenciaSegura((string) ($datos['factura'] ?? ''), 'N° Factura', 60, true);
        $monto = Validador::montoValido($datos['monto'] ?? null, 'Monto fiado', 1.0, 50000000.0);
        $saldoFavor = Validador::montoValido($datos['saldo_favor'] ?? 0, 'Saldo a favor', 0.0, 50000000.0);
        $codigoLocal = isset($datos['codigo_transaccion_local']) ? trim((string) $datos['codigo_transaccion_local']) : null;

        $pdo = ConexionBD::obtener();
        $turno = TurnoModel::obtenerTurnoAbiertoPorUsuario($pdo, (int) $sesion['id_usuario']);
        if (!$turno) {
            responderError('Debes tener un turno abierto para registrar CXC.', 409);
        }

        $pdo->beginTransaction();
        try {
            $idCliente = CarteraModel::buscarOCrearCliente($pdo, (int) $turno['id_sede'], $cliente);
            $idOperacion = CarteraModel::registrarFiado(
                $pdo,
                $idCliente,
                (int) $turno['id_turno'],
                (int) $sesion['id_usuario'],
                $monto,
                $saldoFavor,
                $factura,
                $codigoLocal ?: null
            );

            NotificacionService::emitir(
                $pdo,
                'CXC',
                'Nuevo fiado registrado (CXC)',
                "{$sesion['nombre_completo']} registró fiado a {$cliente} (Factura {$factura}) por $" . number_format($monto, 0, ',', '.'),
                'operaciones_cartera_clientes',
                $idOperacion,
                (int) $sesion['id_usuario'],
                (int) $turno['id_sede'],
                ['Administrador', 'Contadora']
            );

            $pdo->commit();
            responderExito(['id_operacion' => $idOperacion], 'CXC registrada correctamente.', 201);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function registrarMovimientoCaja(): void
    {
        $sesion = exigirAutenticacion(['Cajero']);
        $datos = leerCuerpoJson();

        $tipo = strtoupper(trim((string) ($datos['tipo'] ?? '')));
        if (!in_array($tipo, ['TRANSFERENCIA', 'EFECTIVO', 'SALIDA'], true)) {
            responderError('Tipo de movimiento no válido.', 400);
        }

        $categoria = Validador::textoSeguro(
            (string) ($datos['categoria'] ?? $datos['plataforma'] ?? $datos['concepto'] ?? ''),
            'Categoría / Concepto',
            60,
            true
        );

        $beneficiario = Validador::textoSeguro(
            (string) ($datos['beneficiario'] ?? ''),
            'Beneficiario',
            120,
            $tipo === 'SALIDA'
        );

        $monto = Validador::montoValido($datos['monto'] ?? null, 'Monto', 1.0, 50000000.0);

        $observacion = Validador::textoSeguro(
            (string) ($datos['observacion'] ?? ''),
            'Observación',
            255,
            false
        );

        $codigoLocal = isset($datos['codigo_transaccion_local']) ? trim((string) $datos['codigo_transaccion_local']) : null;

        $pdo = ConexionBD::obtener();
        $turno = TurnoModel::obtenerTurnoAbiertoPorUsuario($pdo, (int) $sesion['id_usuario']);
        if (!$turno) {
            responderError('Debes tener un turno abierto para registrar movimientos.', 409);
        }

        $idTurno = (int) $turno['id_turno'];

        // Impedir que una salida deje el efectivo físico del turno en negativo
        if ($tipo === 'SALIDA') {
            $resumen = TurnoModel::obtenerResumenMovimientosTurno($pdo, $idTurno);
            $efectivoDisponible = round(
                (float) $turno['base_inicial']
                + (float) $resumen['efectivo']
                - (float) $resumen['salidas'],
                2
            );

            if ($monto > $efectivoDisponible) {
                responderError(
                    'Saldo insuficiente en caja para registrar esta salida. Efectivo disponible: $'
                    . number_format(max(0.0, $efectivoDisponible), 0, ',', '.') . '.',
                    422
                );
            }
        }

        $pdo->beginTransaction();
        try {
            $idMov = MovimientoModel::registrarMovimientoCaja(
                $pdo,
                $idTurno,
                (int) $sesion['id_usuario'],
                $tipo,
                $categoria,
                $beneficiario !== '' ? $beneficiario : null,
                $monto,
                $observacion !== '' ? $observacion : null,
                $codigoLocal ?: null
            );

            if ($tipo === 'SALIDA') {
                NotificacionService::emitir(
                    $pdo,
                    'SALIDA_CAJA',
                    'Salida de efectivo en caja',
                    "{$sesion['nombre_completo']} registró salida ({$categoria}) por $" . number_format($monto, 0, ',', '.'),
                    'movimientos_turno_caja',
                    $idMov,
                    (int) $sesion['id_usuario'],
                    (int) $turno['id_sede'],
                    ['Administrador', 'Contadora']
                );
            }

            $pdo->commit();
            responderExito(['id_movimiento' => $idMov], 'Movimiento registrado correctamente.', 201);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function registrarFacturaProveedor(): void
    {
        $sesion = exigirAutenticacion(['Cajero']);
        $datos = leerCuerpoJson();

        $proveedor = Validador::textoSeguro((string) ($datos['proveedor'] ?? ''), 'Proveedor', 150, true);
        $factura = Validador::referenciaSegura((string) ($datos['factura'] ?? ''), 'N° Factura / Remisión', 60, true);
        $monto = Validador::montoValido($datos['monto'] ?? null, 'Monto', 1.0, 50000000.0);

        $pdo = ConexionBD::obtener();
        $turno = TurnoModel::obtenerTurnoAbiertoPorUsuario($pdo, (int) $sesion['id_usuario']);
        if (!$turno) {
            responderError('Debes tener un turno abierto para registrar facturas.', 409);
        }

        $pdo->beginTransaction();
        try {
            $idProveedor = MovimientoModel::buscarOCrearProveedor($pdo, $proveedor);
            $idFactura = MovimientoModel::registrarFacturaProveedor(
                $pdo,
                (int) $turno['id_sede'],
                $idProveedor,
                (int) $sesion['id_usuario'],
                $factura,
                $monto
            );

            NotificacionService::emitir(
                $pdo,
                'FACTURA_PROVEEDOR',
                'Factura de proveedor recibida',
                "{$sesion['nombre_completo']} registró factura {$factura} de {$proveedor} por $" . number_format($monto, 0, ',', '.'),
                'facturas_proveedores',
                $idFactura,
                (int) $sesion['id_usuario'],
                (int) $turno['id_sede'],
                ['Administrador', 'Contadora']
            );

            $pdo->commit();
            responderExito(['id_factura' => $idFactura], 'Factura de proveedor registrada.', 201);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}