export const API_BASE_URL =
  window.location.hostname === '127.0.0.1' || window.location.hostname === 'localhost'
    ? 'http://127.0.0.1:8000'
    : 'https://sistemacontable-production-96367327.up.railway.app/';

const CLAVE_SESION = 'rebarato_sesion_activa';

function obtenerTokenActual() {
  try {
    const sesion = JSON.parse(localStorage.getItem(CLAVE_SESION) || 'null');
    return sesion?.token || null;
  } catch {
    return null;
  }
}

export async function peticionApi(ruta, { metodo = 'GET', cuerpo = null, requiereAuth = true } = {}) {
  const headers = {
    Accept: 'application/json'
  };

  if (cuerpo !== null) {
    headers['Content-Type'] = 'application/json';
  }

  if (requiereAuth) {
    const token = obtenerTokenActual();
    if (token) {
      headers.Authorization = `Bearer ${token}`;
    }
  }

  let respuesta;
  try {
    respuesta = await fetch(`${API_BASE_URL}${ruta}`, {
      method: metodo,
      headers,
      body: cuerpo !== null ? JSON.stringify(cuerpo) : undefined
    });
  } catch {
    throw new Error('No se pudo conectar con el servidor. Verifica tu conexión.');
  }

  const json = await respuesta.json().catch(() => null);

  if (respuesta.status === 401 && requiereAuth) {
    localStorage.removeItem(CLAVE_SESION);
    localStorage.removeItem('rebarato_turno_activo');
    window.location.href = '../auth/login.html';
    throw new Error(json?.mensaje || 'Sesión expirada.');
  }

  if (!respuesta.ok || !json?.ok) {
    throw new Error(json?.mensaje || `Error en la solicitud (${respuesta.status}).`);
  }

  return json.datos;
}