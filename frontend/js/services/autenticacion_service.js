import { peticionApi } from './api_client.js';

const CLAVE_SESION = 'rebarato_sesion_activa';
const CLAVE_TURNO_ACTIVO = 'rebarato_turno_activo';

/**
 * Acepta iniciarSesion(usuario, contrasena) o iniciarSesion({ nombre_usuario, contrasena }).
 */
export async function iniciarSesion(arg1, arg2) {
  const payload =
    typeof arg1 === 'object' && arg1 !== null
      ? {
          nombre_usuario: arg1.nombre_usuario ?? arg1.usuario ?? '',
          contrasena: arg1.contrasena ?? arg1.password ?? ''
        }
      : {
          nombre_usuario: String(arg1 ?? ''),
          contrasena: String(arg2 ?? '')
        };

  const datos = await peticionApi('/api/auth/login', {
    metodo: 'POST',
    cuerpo: payload,
    requiereAuth: false
  });

  const sesion = {
    token: datos.token,
    usuario: datos.usuario,
    fecha_inicio: new Date().toISOString()
  };

  localStorage.setItem(CLAVE_SESION, JSON.stringify(sesion));
  localStorage.removeItem(CLAVE_TURNO_ACTIVO);
  return sesion;
}

export function obtenerSesionActiva() {
  const datos = localStorage.getItem(CLAVE_SESION);
  if (!datos) return null;

  try {
    return JSON.parse(datos);
  } catch {
    localStorage.removeItem(CLAVE_SESION);
    return null;
  }
}

export function cerrarSesion() {
  localStorage.removeItem(CLAVE_SESION);
  localStorage.removeItem(CLAVE_TURNO_ACTIVO);
}

export function obtenerRutaPorRol(rol) {
  const rutas = {
    Administrador: '../administrador/panel.html',
    Contadora: '../contadora/panel.html',
    Cajero: '../cajera/apertura_turno.html'
  };

  return rutas[rol] || './login.html';
}