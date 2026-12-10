const CLAVE_MOVIMIENTOS = 'rebarato_movimientos_turno';

function leerTodosLosMovimientos() {
  const datos = localStorage.getItem(CLAVE_MOVIMIENTOS);
  if (!datos) return [];

  try {
    return JSON.parse(datos);
  } catch {
    localStorage.removeItem(CLAVE_MOVIMIENTOS);
    return [];
  }
}

export function obtenerMovimientosPorTurno(idTurno) {
  return leerTodosLosMovimientos().filter((m) => m.id_turno === Number(idTurno));
}

export function registrarMovimientoTurno(movimiento) {
  const lista = leerTodosLosMovimientos();
  const nuevoRegistro = {
    id_movimiento: `MOV-${Date.now()}`,
    fecha_hora: new Date().toISOString(),
    sincronizado: navigator.onLine,
    ...movimiento
  };

  lista.unshift(nuevoRegistro);
  localStorage.setItem(CLAVE_MOVIMIENTOS, JSON.stringify(lista));
  return nuevoRegistro;
}

export function calcularResumenTurno(turno) {
  const movimientos = obtenerMovimientosPorTurno(turno.id_turno);

  const resumen = {
    total_registros: movimientos.length,
    pendientes_sync: 0,
    cxc: 0,
    transferencias: 0,
    salidas: 0,
    efectivo: 0,
    facturas_proveedores: 0,
    total_cuadre: 0
  };

  movimientos.forEach((m) => {
    const monto = Number(m.monto || 0);
    if (!m.sincronizado) resumen.pendientes_sync += 1;

    switch (m.tipo) {
      case 'CXC':
      case 'FIADO':
        resumen.cxc += monto;
        break;
      case 'TRANSFERENCIA':
        resumen.transferencias += monto;
        break;
      case 'SALIDA':
        resumen.salidas += monto;
        break;
      case 'EFECTIVO':
      case 'ABONO_EFECTIVO':
        resumen.efectivo += monto;
        break;
      case 'FACTURA_PROVEEDORES':
        resumen.facturas_proveedores += monto;
        break;
      default:
        break;
    }
  });

  resumen.total_cuadre =
    resumen.cxc +
    resumen.transferencias +
    resumen.salidas +
    resumen.efectivo;

  return resumen;
}