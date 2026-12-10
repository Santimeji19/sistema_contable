const CLAVE_NOTIFICACIONES_CARNE = 'rebarato_notificaciones_carne';
const CLAVE_TRASLADOS_PENDIENTES = 'rebarato_traslados_pendientes';

const TRASLADOS_INICIALES = [
  {
    id_traslado: 'TRS-20261106-01',
    tipo: 'Traslado entre sedes',
    producto: 'Lomo Fino de Res',
    cantidad: '15kg',
    sede_origen: 'LA 27',
    despachado_por: 'Paula Portilla',
    fecha_hora: '2026-11-06 09:45',
    estado: 'PENDIENTE',
    observacion_novedad: ''
  }
];

const NOTIFICACIONES_INICIALES = [
  {
    id_notificacion: 'NOT-001',
    tipo: 'Traslado de carne',
    producto: 'Lomo Fino de Res',
    cantidad: '15kg',
    detalle: 'Enviado desde LA 27 por Paula Portilla',
    fecha_hora: '2026-11-06 09:45',
    leida: false
  },
  {
    id_notificacion: 'NOT-002',
    tipo: 'Ingreso de carne',
    producto: 'Punta de Anca',
    cantidad: '40kg',
    detalle: 'Ingreso a cuarto frío — Actualización de inventario',
    fecha_hora: '2026-11-06 08:10',
    leida: false
  }
];

export function obtenerTrasladosPendientes() {
  const guardado = localStorage.getItem(CLAVE_TRASLADOS_PENDIENTES);
  if (!guardado) {
    localStorage.setItem(CLAVE_TRASLADOS_PENDIENTES, JSON.stringify(TRASLADOS_INICIALES));
    return TRASLADOS_INICIALES.filter((t) => t.estado === 'PENDIENTE');
  }

  try {
    const lista = JSON.parse(guardado);
    return lista.filter((t) => t.estado === 'PENDIENTE');
  } catch {
    return [];
  }
}

export function confirmarTraslado(idTraslado) {
  const lista = JSON.parse(localStorage.getItem(CLAVE_TRASLADOS_PENDIENTES) || '[]');
  const traslado = lista.find((t) => t.id_traslado === idTraslado);
  if (!traslado) return null;

  traslado.estado = 'CONFIRMADO';
  localStorage.setItem(CLAVE_TRASLADOS_PENDIENTES, JSON.stringify(lista));

  registrarNotificacionCarne({
    tipo: 'Actualización de inventario',
    producto: traslado.producto,
    cantidad: traslado.cantidad,
    detalle: `Recepción confirmada desde ${traslado.sede_origen}`
  });

  return traslado;
}

export function reportarNovedadTraslado(idTraslado, observacion) {
  const lista = JSON.parse(localStorage.getItem(CLAVE_TRASLADOS_PENDIENTES) || '[]');
  const traslado = lista.find((t) => t.id_traslado === idTraslado);
  if (!traslado) return null;

  traslado.estado = 'NOVEDAD';
  traslado.observacion_novedad = observacion;
  localStorage.setItem(CLAVE_TRASLADOS_PENDIENTES, JSON.stringify(lista));

  registrarNotificacionCarne({
    tipo: 'Novedad en traslado',
    producto: traslado.producto,
    cantidad: traslado.cantidad,
    detalle: `Novedad reportada: ${observacion}`
  });

  return traslado;
}

export function obtenerNotificacionesCarne() {
  const guardado = localStorage.getItem(CLAVE_NOTIFICACIONES_CARNE);
  if (!guardado) {
    localStorage.setItem(CLAVE_NOTIFICACIONES_CARNE, JSON.stringify(NOTIFICACIONES_INICIALES));
    return [...NOTIFICACIONES_INICIALES];
  }

  try {
    return JSON.parse(guardado);
  } catch {
    return [];
  }
}

export function registrarNotificacionCarne({ tipo, producto, cantidad, detalle }) {
  const lista = obtenerNotificacionesCarne();
  const ahora = new Date();
  const fechaFormateada = `${ahora.getFullYear()}-${String(ahora.getMonth() + 1).padStart(2, '0')}-${String(ahora.getDate()).padStart(2, '0')} ${String(ahora.getHours()).padStart(2, '0')}:${String(ahora.getMinutes()).padStart(2, '0')}`;

  const nueva = {
    id_notificacion: `NOT-${Date.now()}`,
    tipo,
    producto,
    cantidad,
    detalle,
    fecha_hora: fechaFormateada,
    leida: false
  };

  lista.unshift(nueva);
  localStorage.setItem(CLAVE_NOTIFICACIONES_CARNE, JSON.stringify(lista));
  return nueva;
}

export function marcarTodasNotificacionesLeidas() {
  const lista = obtenerNotificacionesCarne().map((n) => ({ ...n, leida: true }));
  localStorage.setItem(CLAVE_NOTIFICACIONES_CARNE, JSON.stringify(lista));
  return lista;
}