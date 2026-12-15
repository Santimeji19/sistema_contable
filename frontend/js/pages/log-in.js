import {
  iniciarSesion,
  obtenerSesionActiva,
  obtenerRutaPorRol
} from '../services/autenticacion_service.js';

function inicializarLogin() {
  const sesionActual = obtenerSesionActiva();
  if (sesionActual?.usuario?.rol) {
    window.location.href = obtenerRutaPorRol(sesionActual.usuario.rol);
    return;
  }

  const formulario = document.getElementById('formulario-login');
  const inputUsuario = document.getElementById('nombre_usuario');
  const inputContrasena = document.getElementById('contrasena');
  const btnVerContrasena = document.getElementById('boton-ver-contrasena');
  const btnIngresar = document.getElementById('boton-ingresar');
  const textoBoton = btnIngresar?.querySelector('.texto-boton');
  const indicadorCarga = btnIngresar?.querySelector('.indicador-carga');
  const alertaError = document.getElementById('alerta-error-login');
  const textoError = document.getElementById('texto-error-login');

  if (!formulario) return;

  if (btnVerContrasena && inputContrasena) {
    btnVerContrasena.addEventListener('click', () => {
      const esOculta = inputContrasena.type === 'password';
      inputContrasena.type = esOculta ? 'text' : 'password';
      btnVerContrasena.setAttribute('aria-pressed', String(esOculta));
    });
  }

  [inputUsuario, inputContrasena].forEach((campo) => {
    campo?.addEventListener('input', ocultarError);
  });

  formulario.addEventListener('submit', async (evento) => {
    evento.preventDefault();
    ocultarError();

    const usuario = inputUsuario.value.trim();
    const contrasena = inputContrasena.value;

    if (!usuario || !contrasena) {
      mostrarError('Ingresa tu usuario y contraseña para continuar.');
      return;
    }

    establecerEstadoCarga(true);

    try {
      const sesion = await iniciarSesion(usuario, contrasena);
      window.location.href = obtenerRutaPorRol(sesion.usuario.rol);
    } catch (error) {
      const mensajes = {
        CREDENCIALES_INVALIDAS: 'Usuario o contraseña incorrectos.',
        USUARIO_INACTIVO: 'Tu cuenta está desactivada. Comunícate con el administrador.',
        SIN_CONEXION: 'Sin conexión a internet. Verifica tu red para iniciar sesión.'
      };

      mostrarError(mensajes[error.message] || error.message || 'No se pudo conectar con el servidor.');
      establecerEstadoCarga(false);
    }
  });

  function mostrarError(mensaje) {
    if (!alertaError || !textoError) return;
    textoError.textContent = mensaje;
    alertaError.classList.remove('oculto');
  }

  function ocultarError() {
    if (!alertaError) return;
    alertaError.classList.add('oculto');
  }

  function establecerEstadoCarga(cargando) {
    if (!btnIngresar) return;
    btnIngresar.disabled = cargando;
    if (textoBoton) textoBoton.textContent = cargando ? 'Validando...' : 'Iniciar Sesión';
    if (indicadorCarga) indicadorCarga.classList.toggle('oculto', !cargando);
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', inicializarLogin);
} else {
  inicializarLogin();
}