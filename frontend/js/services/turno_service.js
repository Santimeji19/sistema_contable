import { SEDES_PRUEBA, CAJAS_PRUEBA } from '../mock/pruebas.js';

const CLAVE_TURNO_ACTIVO = 'rebarato_turno_activo';
const CLAVE_HISTORIAL_TURNOS = 'rebarato_historial_turnos';

export function obtenerSedes() {
  return SEDES_PRUEBA;
}

export function obtenerCajasPorSede(idSede) {
  return CAJAS_PRUEBA.filter((caja) => caja.id_sede === Number(idSede));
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

export async function abrirTurno({ usuario, id_sede, id_caja, base_inicial }) {
  await new Promise((resolver) => setTimeout(resolver, 400));

  const sede = SEDES_PRUEBA.find((s) => s.id_sede === Number(id_sede));
  const caja = CAJAS_PRUEBA.find((c) => c.id_caja === Number(id_caja));

  if (!sede || !caja) {
    throw new Error('SEDE_O_CAJA_INVALIDA');
  }

  const turno = {
    id_turno: Math.floor(1000 + Math.random() * 9000),
    id_usuario: usuario.id_usuario,
    nombre_cajera: usuario.nombre_completo,
    id_sede: sede.id_sede,
    nombre_sede: sede.nombre_sede,
    id_caja: caja.id_caja,
    nombre_caja: caja.nombre_caja,
    base_inicial: Number(base_inicial),
    fecha_apertura: new Date().toISOString(),
    estado: 'ABIERTO',
    sincronizado: navigator.onLine
  };

  localStorage.setItem(CLAVE_TURNO_ACTIVO, JSON.stringify(turno));
  return turno;
}

export function obtenerHistorialTurnos() {
  const datos = localStorage.getItem(CLAVE_HISTORIAL_TURNOS);
  if (!datos) return [];

  try {
    return JSON.parse(datos);
  } catch {
    localStorage.removeItem(CLAVE_HISTORIAL_TURNOS);
    return [];
  }
}

/**
 * Simula POST /api/turnos/cerrar.
 * La cajera cierra su turno y queda pendiente del arqueo de la contadora.
 */
export async function cerrarTurnoActivo(datosCierre) {
  await new Promise((resolver) => setTimeout(resolver, 400));

  const turnoActual = obtenerTurnoActivo();
  if (!turnoActual) {
    throw new Error('SIN_TURNO_ACTIVO');
  }

  const cierreFinal = {
    ...turnoActual,
    ...datosCierre,
    fecha_cierre: new Date().toISOString(),
    estado: 'PENDIENTE_ARQUEO',
    sincronizado: navigator.onLine
  };

  const historial = obtenerHistorialTurnos();
  historial.unshift(cierreFinal);
  localStorage.setItem(CLAVE_HISTORIAL_TURNOS, JSON.stringify(historial));
  localStorage.removeItem(CLAVE_TURNO_ACTIVO);

  return cierreFinal;
}

export function limpiarTurnoActivo() {
  localStorage.removeItem(CLAVE_TURNO_ACTIVO);
}