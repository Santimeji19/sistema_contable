import { peticionApi } from './api_client.js';

export function generarCodigoTransaccion() {
  if (typeof crypto !== 'undefined' && crypto.randomUUID) {
    return crypto.randomUUID();
  }
  return `tx-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

export async function obtenerResumenYHistorialTurno() {
  return peticionApi('/api/movimientos/turno');
}

export async function registrarCxc({
  cliente,
  factura,
  monto,
  saldo_favor = 0,
  codigo_transaccion_local = generarCodigoTransaccion()
}) {
  return peticionApi('/api/movimientos/cxc', {
    metodo: 'POST',
    cuerpo: {
      cliente,
      factura,
      monto: Number(monto),
      saldo_favor: Number(saldo_favor || 0),
      codigo_transaccion_local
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
  observacion = '',
  codigo_transaccion_local = generarCodigoTransaccion()
}) {
  return peticionApi('/api/movimientos/caja', {
    metodo: 'POST',
    cuerpo: {
      tipo,
      categoria: categoria || plataforma || concepto,
      beneficiario,
      monto: Number(monto),
      observacion,
      codigo_transaccion_local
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