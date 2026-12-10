import {
  obtenerSesionActiva,
  cerrarSesion
} from '../../services/autenticacion_service.js';
import {
  obtenerSedes,
  obtenerCajasPorSede,
  obtenerTurnoActivo,
  abrirTurno
} from '../../services/turno_service.js';

function formatearCOP(valorNumerico) {
  return new Intl.NumberFormat('es-CO').format(valorNumerico);
}

function limpiarDigitos(texto) {
  return texto.replace(/\D/g, '');
}

function inicializarAperturaTurno() {
  const sesion = obtenerSesionActiva();

  // Protección de ruta: exige sesión activa y rol Cajero
  if (!sesion?.usuario) {
    window.location.href = '../auth/login.html';
    return;
  }

  if (sesion.usuario.rol !== 'Cajero') {
    window.location.href = '../auth/login.html';
    return;
  }

  // Si ya tiene un turno abierto, ir directo al panel principal
  const turnoExistente = obtenerTurnoActivo();
  if (turnoExistente && turnoExistente.id_usuario === sesion.usuario.id_usuario) {
    window.location.href = './inicio.html';
    return;
  }

  const nombreCajeraEl = document.getElementById('nombre-cajera');
  const selectSede = document.getElementById('select-sede');
  const selectCaja = document.getElementById('select-caja');
  const inputBase = document.getElementById('input-base-inicial');
  const formulario = document.getElementById('formulario-apertura');
  const alerta = document.getElementById('alerta-apertura');
  const textoAlerta = document.getElementById('texto-alerta-apertura');
  const btnCerrarSesion = document.getElementById('boton-cerrar-sesion');

  // Elementos del modal
  const modal = document.getElementById('modal-confirmar-apertura');
  const resumenResponsable = document.getElementById('resumen-responsable');
  const resumenSede = document.getElementById('resumen-sede');
  const resumenCaja = document.getElementById('resumen-caja');
  const resumenBase = document.getElementById('resumen-base');
  const btnCancelarModal = document.getElementById('boton-cancelar-modal');
  const btnConfirmarModal = document.getElementById('boton-confirmar-modal');

  let datosPendientes = null;

  // Mostrar nombre de la cajera
  nombreCajeraEl.textContent = sesion.usuario.nombre_completo;

  // Poblar sedes y preseleccionar la sede asignada del usuario
  const sedes = obtenerSedes();
  sedes.forEach((sede) => {
    const opcion = document.createElement('option');
    opcion.value = String(sede.id_sede);
    opcion.textContent = sede.nombre_sede;
    selectSede.appendChild(opcion);
  });

  if (sesion.usuario.id_sede) {
    selectSede.value = String(sesion.usuario.id_sede);
    cargarCajas(sesion.usuario.id_sede);
  }

  selectSede.addEventListener('change', () => {
    ocultarAlerta();
    cargarCajas(selectSede.value);
  });

  selectCaja.addEventListener('change', ocultarAlerta);

  // Formateo automático en miles (COP) al escribir
  inputBase.addEventListener('input', () => {
    ocultarAlerta();
    const soloNumeros = limpiarDigitos(inputBase.value);
    inputBase.value = soloNumeros ? formatearCOP(Number(soloNumeros)) : '';
  });

  // Cerrar sesión
  btnCerrarSesion.addEventListener('click', () => {
    cerrarSesion();
    window.location.href = '../auth/login.html';
  });

  // Validar y abrir modal de confirmación
  formulario.addEventListener('submit', (evento) => {
    evento.preventDefault();
    ocultarAlerta();

    const idSede = selectSede.value;
    const idCaja = selectCaja.value;
    const valorBaseTexto = limpiarDigitos(inputBase.value);
    const baseNumerica = valorBaseTexto ? Number(valorBaseTexto) : NaN;

    if (!idSede) {
      mostrarAlerta('Selecciona la sede para abrir el turno.');
      return;
    }

    if (!idCaja) {
      mostrarAlerta('Selecciona la caja asignada.');
      return;
    }

    if (Number.isNaN(baseNumerica) || baseNumerica < 0 || valorBaseTexto === '') {
      mostrarAlerta('Ingresa una base inicial válida en pesos colombianos.');
      return;
    }

    datosPendientes = {
      id_sede: Number(idSede),
      id_caja: Number(idCaja),
      base_inicial: baseNumerica
    };

    resumenResponsable.textContent = sesion.usuario.nombre_completo;
    resumenSede.textContent = selectSede.options[selectSede.selectedIndex].text;
    resumenCaja.textContent = selectCaja.options[selectCaja.selectedIndex].text;
    resumenBase.textContent = `$ ${formatearCOP(baseNumerica)}`;

    modal.classList.remove('oculto');
  });

  btnCancelarModal.addEventListener('click', () => {
    modal.classList.add('oculto');
    datosPendientes = null;
  });

  btnConfirmarModal.addEventListener('click', async () => {
    if (!datosPendientes) return;

    btnConfirmarModal.disabled = true;
    btnConfirmarModal.textContent = 'Abriendo turno...';

    try {
      await abrirTurno({
        usuario: sesion.usuario,
        ...datosPendientes
      });
      window.location.href = './inicio.html';
    } catch {
      modal.classList.add('oculto');
      mostrarAlerta('No se pudo abrir el turno. Intenta nuevamente.');
      btnConfirmarModal.disabled = false;
      btnConfirmarModal.textContent = 'Confirmar y abrir';
    }
  });

  function cargarCajas(idSede) {
    selectCaja.innerHTML = '<option value="">Seleccione la caja...</option>';
    if (!idSede) return;

    const cajas = obtenerCajasPorSede(idSede);
    cajas.forEach((caja) => {
      const opcion = document.createElement('option');
      opcion.value = String(caja.id_caja);
      opcion.textContent = caja.nombre_caja;
      selectCaja.appendChild(opcion);
    });

    // Si la sede solo tiene una caja (ej. Sede 26), preseleccionarla automáticamente
    if (cajas.length === 1) {
      selectCaja.value = String(cajas[0].id_caja);
    }
  }

  function mostrarAlerta(mensaje) {
    textoAlerta.textContent = mensaje;
    alerta.classList.remove('oculto');
  }

  function ocultarAlerta() {
    alerta.classList.add('oculto');
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', inicializarAperturaTurno);
} else {
  inicializarAperturaTurno();
}