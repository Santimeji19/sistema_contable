import {
  obtenerSesionActiva,
  cerrarSesion
} from '../../services/autenticacion_service.js';
import {
  obtenerTurnoActivoRemoto,
  cerrarTurnoActivo
} from '../../services/turno_service.js';
import { obtenerResumenYHistorialTurno } from '../../services/movimientos_service.js';

function formatearCOP(valor) {
  return `$ ${new Intl.NumberFormat('es-CO').format(Number(valor || 0))}`;
}

function formatearFechaHora(fechaTexto) {
  if (!fechaTexto) return '—';
  const fecha = new Date(String(fechaTexto).replace(' ', 'T'));
  if (Number.isNaN(fecha.getTime())) return String(fechaTexto);

  return fecha.toLocaleString('es-CO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true
  });
}

async function inicializarCierreTurno() {
  const sesion = obtenerSesionActiva();
  if (!sesion?.usuario || sesion.usuario.rol !== 'Cajero') {
    window.location.href = '../auth/login.html';
    return;
  }

  let turno;
  let resumen;
  try {
    turno = await obtenerTurnoActivoRemoto();
    if (!turno) {
      window.location.href = './apertura_turno.html';
      return;
    }
    const respuestaMovs = await obtenerResumenYHistorialTurno();
    resumen = respuestaMovs.resumen;
  } catch (error) {
    const alerta = document.getElementById('alerta-cierre');
    const textoAlerta = document.getElementById('texto-alerta-cierre');
    if (alerta && textoAlerta) {
      textoAlerta.textContent = error.message;
      alerta.classList.remove('oculto');
    }
    return;
  }

  document.getElementById('cierre-cajera').textContent = turno.nombre_cajera;
  document.getElementById('cierre-sede-caja').textContent = `${turno.nombre_sede} — ${turno.nombre_caja}`;
  document.getElementById('cierre-fecha-apertura').textContent = formatearFechaHora(turno.fecha_apertura);
  document.getElementById('cierre-cantidad-movimientos').textContent = `${resumen.total_registros} registros`;

  document.getElementById('val-base-inicial').textContent = formatearCOP(turno.base_inicial);
  document.getElementById('val-cxc').textContent = formatearCOP(resumen.cxc);
  document.getElementById('val-transferencias').textContent = formatearCOP(resumen.transferencias);
  document.getElementById('val-efectivo').textContent = formatearCOP(resumen.efectivo);
  document.getElementById('val-salidas').textContent = formatearCOP(resumen.salidas);
  document.getElementById('val-proveedores').textContent = formatearCOP(resumen.facturas_proveedores);

  const inputObservacion = document.getElementById('input-observacion-cierre');
  const alerta = document.getElementById('alerta-cierre');
  const textoAlerta = document.getElementById('texto-alerta-cierre');
  const formulario = document.getElementById('formulario-cierre');

  const modalConfirmar = document.getElementById('modal-confirmar-cierre');
  const resumenModal = document.getElementById('resumen-modal-cierre');
  const btnCancelarCierre = document.getElementById('boton-cancelar-cierre');
  const btnConfirmarCierre = document.getElementById('boton-confirmar-cierre');

  formulario.addEventListener('submit', (e) => {
    e.preventDefault();
    alerta.classList.add('oculto');

    resumenModal.innerHTML = `
      <div><span>Responsable:</span><strong>${turno.nombre_cajera}</strong></div>
      <div><span>Sede / Caja:</span><strong>${turno.nombre_sede} — ${turno.nombre_caja}</strong></div>
      <div><span>Base del dia:</span><strong class="campo-tabular">${formatearCOP(turno.base_inicial)}</strong></div>
      <div><span>Movimientos registrados:</span><strong class="campo-tabular">${resumen.total_registros}</strong></div>
    `;
    modalConfirmar.classList.remove('oculto');
  });

  btnCancelarCierre.addEventListener('click', () => {
    modalConfirmar.classList.add('oculto');
  });

  btnConfirmarCierre.addEventListener('click', async () => {
    btnConfirmarCierre.disabled = true;
    btnConfirmarCierre.textContent = 'Cerrando turno...';

    try {
      const cierreGuardado = await cerrarTurnoActivo({
        observacion_cierre: inputObservacion.value.trim()
      });

      modalConfirmar.classList.add('oculto');
      document.getElementById('vista-arqueo').classList.add('oculto');
      document.getElementById('vista-comprobante').classList.remove('oculto');

      document.getElementById('resumen-comprobante-final').innerHTML = `
        <div class="fila-concepto"><dt>Estado</dt><dd class="texto-verde">Pendiente de arqueo</dd></div>
        <div class="fila-concepto"><dt>Responsable</dt><dd>${turno.nombre_cajera}</dd></div>
        <div class="fila-concepto"><dt>Sede / Caja</dt><dd>${turno.nombre_sede} — ${turno.nombre_caja}</dd></div>
        <div class="fila-concepto"><dt>Hora de cierre</dt><dd class="campo-tabular">${formatearFechaHora(cierreGuardado.fecha_cierre)}</dd></div>
        <div class="fila-concepto"><dt>Movimientos</dt><dd class="campo-tabular">${resumen.total_registros} registros</dd></div>
      `;
    } catch (error) {
      modalConfirmar.classList.add('oculto');
      textoAlerta.textContent = error.message || 'No se pudo finalizar el cierre.';
      alerta.classList.remove('oculto');
      btnConfirmarCierre.disabled = false;
      btnConfirmarCierre.textContent = 'Confirmar Cierre';
    }
  });

  const modalSalir = document.getElementById('modal-cerrar-sesion');
  document.getElementById('boton-abrir-salir')?.addEventListener('click', () => {
    modalSalir.classList.remove('oculto');
  });
  document.getElementById('boton-cancelar-salir')?.addEventListener('click', () => {
    modalSalir.classList.add('oculto');
  });
  document.getElementById('boton-confirmar-salir')?.addEventListener('click', () => {
    cerrarSesion();
    window.location.href = '../auth/login.html';
  });
  document.getElementById('boton-salir-final')?.addEventListener('click', () => {
    cerrarSesion();
    window.location.href = '../auth/login.html';
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', inicializarCierreTurno);
} else {
  inicializarCierreTurno();
}