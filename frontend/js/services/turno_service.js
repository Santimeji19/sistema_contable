import { peticionApi } from './api_client.js';

const CLAVE_TURNO_ACTIVO = 'rebarato_turno_activo';

export async function obtenerCatalogosTurnos() {
  return peticionApi('/api/turnos/catalogos');
}

export function obtenerTurnoActivo() {
  const datos = localStorage.getItem(CLAVE_TURNO_ACTIVO);
  if (!datos) return null;

  try {
    return JSON.parse(datos);
  } catch {
    localStorage.removeItem(CLAVE_TURNO_ACTIVO);
    return null;
  }
}

export async function obtenerTurnoActivoRemoto() {
  const turno = await peticionApi('/api/turnos/activo');

  if (turno) {
    localStorage.setItem(CLAVE_TURNO_ACTIVO, JSON.stringify(turno));
  } else {
    localStorage.removeItem(CLAVE_TURNO_ACTIVO);
  }

  return turno;
}

export async function obtenerHistorialCierres() {
  return peticionApi('/api/turnos/historial');
}

export async function abrirTurno({ id_caja, base_inicial }) {
  const codigoLocal =
    typeof crypto !== 'undefined' && crypto.randomUUID ? crypto.randomUUID() : null;

  const turno = await peticionApi('/api/turnos/abrir', {
    metodo: 'POST',
    cuerpo: {
      id_caja: Number(id_caja),
      base_inicial: Number(base_inicial),
      codigo_transaccion_local: codigoLocal
    }
  });

  localStorage.setItem(CLAVE_TURNO_ACTIVO, JSON.stringify(turno));
  return turno;
}

export async function cerrarTurnoActivo({ observacion_cierre = '' } = {}) {
  const resultado = await peticionApi('/api/turnos/cerrar', {
    metodo: 'POST',
    cuerpo: { observacion_cierre }
  });

  localStorage.removeItem(CLAVE_TURNO_ACTIVO);
  return resultado;
}

export function limpiarTurnoActivo() {
  localStorage.removeItem(CLAVE_TURNO_ACTIVO);
}