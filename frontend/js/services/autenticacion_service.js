import { USUARIOS_PRUEBA } from '../mock/pruebas.js';

const CLAVE_SESION = 'rebarato_sesion_activa';

export async function iniciarSesion(nombreUsuario, contrasena) {
  if (!navigator.onLine) {
    throw new Error('SIN_CONEXION');
  }

  await new Promise((resolver) => setTimeout(resolver, 500));

  const usuarioLimpio = nombreUsuario.trim().toLowerCase();
  const usuarioEncontrado = USUARIOS_PRUEBA.find(
    (u) => u.nombre_usuario.toLowerCase() === usuarioLimpio && u.contrasena_prueba === contrasena
  );

  if (!usuarioEncontrado) {
    throw new Error('CREDENCIALES_INVALIDAS');
  }

  if (!usuarioEncontrado.usuario_activo) {
    throw new Error('USUARIO_INACTIVO');
  }

  const sesion = {
    token: `mock-jwt-${Date.now()}`,
    fecha_inicio: new Date().toISOString(),
    usuario: {
      id_usuario: usuarioEncontrado.id_usuario,
      nombre_completo: usuarioEncontrado.nombre_completo,
      nombre_usuario: usuarioEncontrado.nombre_usuario,
      id_rol: usuarioEncontrado.id_rol,
      rol: usuarioEncontrado.rol,
      id_sede: usuarioEncontrado.id_sede,
      nombre_sede: usuarioEncontrado.nombre_sede
    }
  };

  localStorage.setItem(CLAVE_SESION, JSON.stringify(sesion));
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
}

export function obtenerRutaPorRol(rol) {
  const rutas = {
    Cajero: '../cajera/apertura_turno.html',
    Contadora: '../contadora/cuadre_sede.html',
    Administrador: '../administrador/panel.html'
  };

  return rutas[rol] || './login.html';
}