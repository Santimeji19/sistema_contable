import {
  obtenerSesionActiva,
  cerrarSesion
} from '../../services/autenticacion_service.js';
import {
  obtenerTurnoActivo,
  cerrarTurnoActivo
} from '../../services/turno_service.js';
import { calcularResumenTurno } from '../../services/movimientos_service.js';

function formatearCOP(valor) {
  return `$ ${new Intl.NumberFormat('es-CO').format(Number(valor || 0))}`;
}

function formatearFechaHora(isoString) {
  if (!isoString) return '—';
  const fecha = new Date(isoString);
  return fecha.toLocaleString('es-CO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true
  });
}

function inicializarCierreTurno() {
  const sesion = obtenerSesionActiva();
  if (!sesion?.usuario || sesion.usuario.rol !== 'Cajero') {
    window.location.href = '../auth/login.html';
    return;
  }

  const turno = obtenerTurnoActivo();
  if (!turno || turno.id_usuario !== sesion.usuario.id_usuario) {
    window.location.href = './apertura_turno.html';
    return;
  }

  const resumen = calcularResumenTurno(turno);

  // Información del turno
  document.getElementById('cierre-cajera').textContent = turno.nombre_cajera;
  document.getElementById('cierre-sede-caja').textContent = `${turno.nombre_sede} — ${turno.nombre_caja}`;
  document.getElementById('cierre-fecha-apertura').textContent = formatearFechaHora(turno.fecha_apertura);
  document.getElementById('cierre-cantidad-movimientos').textContent = `${resumen.total_registros} registros`;

  // Resumen de movimientos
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
        resumen_movimientos: resumen,
        observacion_cierre: inputObservacion.value.trim()
      });

      modalConfirmar.classList.add('oculto');
      document.getElementById('vista-arqueo').classList.add('oculto');
      document.getElementById('vista-comprobante').classList.remove('oculto');

      document.getElementById('resumen-comprobante-final').innerHTML = `
        <div class="fila-concepto"><dt>Estado</dt><dd class="texto-verde">Pendiente de arqueo</dd></div>
        <div class="fila-concepto"><dt>Responsable</dt><dd>${cierreGuardado.nombre_cajera}</dd></div>
        <div class="fila-concepto"><dt>Sede / Caja</dt><dd>${cierreGuardado.nombre_sede} — ${cierreGuardado.nombre_caja}</dd></div>
        <div class="fila-concepto"><dt>Hora de cierre</dt><dd class="campo-tabular">${formatearFechaHora(cierreGuardado.fecha_cierre)}</dd></div>
        <div class="fila-concepto"><dt>Movimientos</dt><dd class="campo-tabular">${resumen.total_registros} registros</dd></div>
      `;
    } catch {
      modalConfirmar.classList.add('oculto');
      textoAlerta.textContent = 'No se pudo finalizar el cierre. Intenta nuevamente.';
      alerta.classList.remove('oculto');
      btnConfirmarCierre.disabled = false;
      btnConfirmarCierre.textContent = 'Confirmar Cierre';
    }
  });

  // Cerrar sesión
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