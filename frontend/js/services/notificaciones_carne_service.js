import { peticionApi } from './api_client.js';

export async function obtenerTrasladosPendientes() {
  return peticionApi('/api/traslados/pendientes');
}

export async function registrarMovimientoCarne({ tipo, sede_destino, peso, corte, observacion = '' }) {
  return peticionApi('/api/traslados', {
    metodo: 'POST',
    cuerpo: { tipo, sede_destino, peso, corte, observacion }
  });
}

export async function confirmarTraslado(idTraslado) {
  return peticionApi('/api/traslados/confirmar', {
    metodo: 'POST',
    cuerpo: { id_traslado: Number(idTraslado) }
  });
}

export async function reportarNovedadTraslado(idTraslado, observacion) {
  return peticionApi('/api/traslados/novedad', {
    metodo: 'POST',
    cuerpo: { id_traslado: Number(idTraslado), observacion }
  });
}

export async function obtenerNotificacionesCarne() {
  return peticionApi('/api/notificaciones');
}

export async function obtenerResumenNotificaciones() {
  return peticionApi('/api/notificaciones/resumen');
}

export async function marcarTodasNotificacionesLeidas() {
  return peticionApi('/api/notificaciones/leer-todas', {
    metodo: 'POST'
  });
}