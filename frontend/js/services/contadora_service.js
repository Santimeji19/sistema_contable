import { peticionApi } from './api_client.js';

export async function obtenerDashboardContadora() {
  return peticionApi('/api/contadora/inicio');
}

export async function aprobarArqueoRemesa({
  id_remesa_efectivo = 0,
  id_turno_caja = 0,
  monto_recibido,
  observacion_auditoria = ''
}) {
  return peticionApi('/api/contadora/arqueos/aprobar', {
    metodo: 'POST',
    cuerpo: {
      id_remesa_efectivo: Number(id_remesa_efectivo || 0),
      id_turno_caja: Number(id_turno_caja || 0),
      monto_recibido: Number(monto_recibido),
      observacion_auditoria
    }
  });
}

export async function registrarAbonoFactura({ id_factura_proveedor, monto_abonar, medio_pago, observacion = '' }) {
  return peticionApi('/api/contadora/cxp/abonar', {
    metodo: 'POST',
    cuerpo: {
      id_factura_proveedor: Number(id_factura_proveedor),
      monto_abonar: Number(monto_abonar),
      medio_pago,
      observacion
    }
  });
}