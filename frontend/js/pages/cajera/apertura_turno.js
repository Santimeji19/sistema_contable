import {
  obtenerSesionActiva,
  cerrarSesion
} from '../../services/autenticacion_service.js';
import {
  obtenerCatalogosTurnos,
  obtenerTurnoActivoRemoto,
  abrirTurno
} from '../../services/turno_service.js';

function formatearCOP(valorNumerico) {
  return new Intl.NumberFormat('es-CO').format(valorNumerico);
}

function limpiarDigitos(texto) {
  return texto.replace(/\D/g, '');
}

async function inicializarAperturaTurno() {
  const sesion = obtenerSesionActiva();
  if (!sesion?.usuario || sesion.usuario.rol !== 'Cajero') {
    window.location.href = '../auth/login.html';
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

  const modal = document.getElementById('modal-confirmar-apertura');
  const resumenResponsable = document.getElementById('resumen-responsable');
  const resumenSede = document.getElementById('resumen-sede');
  const resumenCaja = document.getElementById('resumen-caja');
  const resumenBase = document.getElementById('resumen-base');
  const btnCancelarModal = document.getElementById('boton-cancelar-modal');
  const btnConfirmarModal = document.getElementById('boton-confirmar-modal');

  let todasLasCajas = [];
  let datosPendientes = null;

  nombreCajeraEl.textContent = sesion.usuario.nombre_completo;

  btnCerrarSesion.addEventListener('click', () => {
    cerrarSesion();
    window.location.href = '../auth/login.html';
  });

  // Consultar turno activo real y catálogos en paralelo
  try {
    const [turnoExistente, catalogos] = await Promise.all([
      obtenerTurnoActivoRemoto(),
      obtenerCatalogosTurnos()
    ]);

    if (turnoExistente) {
      window.location.href = './inicio.html';
      return;
    }

    todasLasCajas = catalogos.cajas || [];
    (catalogos.sedes || []).forEach((sede) => {
      const opcion = document.createElement('option');
      opcion.value = String(sede.id_sede);
      opcion.textContent = sede.nombre_sede;
      selectSede.appendChild(opcion);
    });

    if (sesion.usuario.id_sede) {
      selectSede.value = String(sesion.usuario.id_sede);
      cargarCajas(sesion.usuario.id_sede);
    }
  } catch (error) {
    mostrarAlerta(error.message || 'No se pudieron cargar las sedes y cajas.');
  }

  selectSede.addEventListener('change', () => {
    ocultarAlerta();
    cargarCajas(selectSede.value);
  });

  selectCaja.addEventListener('change', ocultarAlerta);

  inputBase.addEventListener('input', () => {
    ocultarAlerta();
    const soloNumeros = limpiarDigitos(inputBase.value);
    inputBase.value = soloNumeros ? formatearCOP(Number(soloNumeros)) : '';
  });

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
      await abrirTurno(datosPendientes);
      window.location.href = './inicio.html';
    } catch (error) {
      modal.classList.add('oculto');
      mostrarAlerta(error.message || 'No se pudo abrir el turno.');
      btnConfirmarModal.disabled = false;
      btnConfirmarModal.textContent = 'Confirmar';
    }
  });

  function cargarCajas(idSede) {
    selectCaja.innerHTML = '<option value="">Seleccione la caja</option>';
    if (!idSede) return;

    const cajas = todasLasCajas.filter((c) => Number(c.id_sede) === Number(idSede));
    cajas.forEach((caja) => {
      const opcion = document.createElement('option');
      opcion.value = String(caja.id_caja);
      opcion.textContent = caja.nombre_caja;
      selectCaja.appendChild(opcion);
    });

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