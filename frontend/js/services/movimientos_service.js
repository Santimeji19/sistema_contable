import { peticionApi } from './api_client.js';

function generarCodigoLocal() {
  return typeof crypto !== 'undefined' && crypto.randomUUID ? crypto.randomUUID() : null;
}

export async function obtenerResumenYHistorialTurno() {
  return peticionApi('/api/movimientos/turno');
}

export async function registrarCxc({ cliente, factura, monto, saldo_favor = 0 }) {
  return peticionApi('/api/movimientos/cxc', {
    metodo: 'POST',
    cuerpo: {
      cliente,
      factura,
      monto: Number(monto),
      saldo_favor: Number(saldo_favor || 0),
      codigo_transaccion_local: generarCodigoLocal()
    }
  });
}

export async function registrarMovimientoCaja({
  tipo,
  categoria = '',
  plataforma = '',
  concepto = '',
  beneficiario = '',
  monto,
  observacion = ''
}) {
  return peticionApi('/api/movimientos/caja', {
    metodo: 'POST',
    cuerpo: {
      tipo,
      categoria: categoria || plataforma || concepto,
      beneficiario,
      monto: Number(monto),
      observacion,
      codigo_transaccion_local: generarCodigoLocal()
    }
  });
}

export async function registrarFacturaProveedor({ proveedor, factura, monto }) {
  return peticionApi('/api/movimientos/factura-proveedor', {
    metodo: 'POST',
    cuerpo: {
      proveedor,
      factura,
      monto: Number(monto)
    }
  });
}