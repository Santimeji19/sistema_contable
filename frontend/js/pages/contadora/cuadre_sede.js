import { inicializarSidebar } from '../../components/sidebar.js';
import { obtenerSesionActiva } from '../../services/autenticacion_service.js';
import { peticionApi } from '../../services/api_client.js';
import { escaparHtml, bloquearEmojisEnInputs } from '../../utils/formato.js';

const MONTO_MAXIMO_POS = 50000000;
let turnosCache = [];
let turnoSeleccionado = null;

function formatearCOP(valor) {
  const num = Number(valor || 0);
  const signo = num < 0 ? '-' : '';
  return `${signo}$ ${new Intl.NumberFormat('es-CO').format(Math.abs(num))}`;
}

function extraerNumero(texto) {
  const digitos = String(texto || '').replace(/\D/g, '');
  return digitos ? Number(digitos) : 0;
}

function abrirModal(id) {
  document.getElementById(id)?.classList.remove('oculto');
}

function cerrarModal(id) {
  document.getElementById(id)?.classList.add('oculto');
}

function calcularTotalOperativo(t) {
  return (
    Number(t.remesa_verificada || 0) +
    Number(t.transferencias || 0) +
    Number(t.fiados_cxc || 0) +
    Number(t.salidas || 0)
  );
}

function renderizarTabla(lista) {
  const tbody = document.getElementById('cuerpo-cuadres');
  if (!lista.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="vacio-panel">No hay turnos para liquidar con estos filtros.</td></tr>';
    return;
  }

  tbody.innerHTML = lista.map((t) => {
    const estadoLiq = String(t.estado_liquidacion || 'PENDIENTE').toUpperCase();
    let badgeLiq = '<span class="badge-liq-pendiente">Pendiente</span>';
    if (estadoLiq === 'CUADRADA') badgeLiq = '<span class="badge-liq-cuadrada">Cuadrada</span>';
    if (estadoLiq === 'DESCUADRE') badgeLiq = '<span class="badge-liq-descuadre">Descuadre</span>';

    const accion = estadoLiq === 'PENDIENTE'
      ? `<button type="button" class="btn-liquidar-rojo" data-liquidar="${Number(t.id_turno_caja)}">🧮 Liquidar Turno</button>`
      : `<button type="button" class="btn-liquidar-rojo" data-resumen="${Number(t.id_turno_caja)}">Ver Resumen</button>`;

    const badgeRemesa = String(t.estado_remesa || 'PENDIENTE').toUpperCase() === 'PENDIENTE'
      ? '<span class="badge-liq-pendiente">Pendiente</span>'
      : '<span class="badge-remesa-ok">Verificada</span>';

    return `
      <tr>
        <td><strong>${escaparHtml(t.fecha_cierre_corta || t.fecha_apertura_corta)}</strong><br><small>${escaparHtml(t.nombre_caja)}</small></td>
        <td><strong>${escaparHtml(t.nombre_sede)}</strong><br><small>${escaparHtml(t.cajero)}</small></td>
        <td>${badgeRemesa}</td>
        <td>${badgeLiq}</td>
        <td>${accion}</td>
      </tr>
    `;
  }).join('');
}

function aplicarFiltros() {
  const texto = (document.getElementById('filtro-cajero')?.value || '').trim().toLowerCase();
  const fecha = document.getElementById('filtro-fecha')?.value || '';

  const filtrados = turnosCache.filter((t) => {
    const coincideTexto = !texto || String(t.cajero || '').toLowerCase().includes(texto);
    const coincideFecha = !fecha || String(t.fecha_cierre_iso || t.fecha_apertura_iso || '').startsWith(fecha);
    return coincideTexto && coincideFecha;
  });

  renderizarTabla(filtrados);
}

function actualizarDiferenciaLiquidacion() {
  if (!turnoSeleccionado) return;
  const inputPos = document.getElementById('liq-venta-pos');
  const ventaPos = extraerNumero(inputPos.value);
  const barra = document.getElementById('liq-barra-diferencia');
  const textoDif = document.getElementById('liq-diferencia');

  if (!inputPos.value) {
    barra.className = 'barra-diferencia-cuadre dif-neutro';
    textoDif.textContent = '----';
    return;
  }

  const totalOperativo = calcularTotalOperativo(turnoSeleccionado);
  const diferencia = totalOperativo - ventaPos;
  textoDif.textContent = formatearCOP(diferencia);

  barra.className = 'barra-diferencia-cuadre';
  if (diferencia === 0) barra.classList.add('dif-exacta');
  else if (diferencia < 0) barra.classList.add('dif-falta');
  else barra.classList.add('dif-sobra');
}

async function cargarMovimientosTurno(idTurno) {
  const contenedor = document.getElementById('liq-lista-movs');
  const contador = document.getElementById('liq-total-movs');
  contenedor.innerHTML = '<small>Cargando movimientos...</small>';
  try {
    const data = await peticionApi(`/api/contadora/cuadres/detalle?id_turno_caja=${Number(idTurno)}`);
    const movs = data?.movimientos || [];
    contador.textContent = String(movs.length);
    if (!movs.length) {
      contenedor.innerHTML = '<small>Sin movimientos registrados en este turno.</small>';
      return;
    }
    contenedor.innerHTML = movs.map((m) => `
      <div class="fila-mov-mini">
        <span><strong>${escaparHtml(m.tipo_movimiento)}</strong> — ${escaparHtml(m.detalle || '')}</span>
        <strong>${formatearCOP(m.monto_movimiento)}</strong>
      </div>
    `).join('');
  } catch (err) {
    contenedor.innerHTML = `<small>${escaparHtml(err.message)}</small>`;
  }
}

async function cargarTurnos() {
  try {
    const datos = await peticionApi('/api/contadora/cuadres');
    turnosCache = Array.isArray(datos) ? datos : [];
    aplicarFiltros();
  } catch (error) {
    document.getElementById('cuerpo-cuadres').innerHTML =
      `<tr><td colspan="5" class="vacio-panel">${escaparHtml(error.message)}</td></tr>`;
  }
}

async function inicializar() {
  const sesion = obtenerSesionActiva();
  const rol = sesion?.usuario?.rol;
  if (!sesion?.usuario || (rol !== 'Contadora' && rol !== 'Administrador')) {
    window.location.href = '../auth/login.html';
    return;
  }

  inicializarSidebar('cuadres');
  bloquearEmojisEnInputs();

  document.querySelectorAll('[data-cerrar]').forEach((btn) => {
    btn.addEventListener('click', () => cerrarModal(btn.dataset.cerrar));
  });

  document.getElementById('filtro-cajero')?.addEventListener('input', aplicarFiltros);
  document.getElementById('filtro-fecha')?.addEventListener('change', aplicarFiltros);

  const inputPos = document.getElementById('liq-venta-pos');
  inputPos?.addEventListener('input', () => {
    let numero = extraerNumero(inputPos.value);
    if (numero > MONTO_MAXIMO_POS) numero = MONTO_MAXIMO_POS;
    inputPos.value = numero ? formatearCOP(numero) : '';
    actualizarDiferenciaLiquidacion();
  });

  document.getElementById('cuerpo-cuadres').addEventListener('click', async (e) => {
    const btnLiq = e.target.closest('[data-liquidar]');
    const btnRes = e.target.closest('[data-resumen]');

    if (btnLiq) {
      turnoSeleccionado = turnosCache.find((t) => Number(t.id_turno_caja) === Number(btnLiq.dataset.liquidar));
      if (!turnoSeleccionado) return;

      document.getElementById('liq-id-turno').value = turnoSeleccionado.id_turno_caja;
      document.getElementById('liq-id-remesa').value = turnoSeleccionado.id_remesa_efectivo || 0;
      document.getElementById('liq-subtitulo').textContent =
        `${turnoSeleccionado.nombre_sede} - Cajera: ${turnoSeleccionado.cajero} (${turnoSeleccionado.nombre_caja})`;
      document.getElementById('liq-remesa').textContent = formatearCOP(turnoSeleccionado.remesa_verificada);
      document.getElementById('liq-base').textContent = formatearCOP(turnoSeleccionado.base_inicial);
      document.getElementById('liq-salidas').textContent = formatearCOP(turnoSeleccionado.salidas);
      document.getElementById('liq-transferencias').textContent = formatearCOP(turnoSeleccionado.transferencias);
      document.getElementById('liq-cxc').textContent = formatearCOP(turnoSeleccionado.fiados_cxc);
      document.getElementById('liq-total-efectivo').textContent = formatearCOP(
        Number(turnoSeleccionado.remesa_verificada || 0) + Number(turnoSeleccionado.base_inicial || 0)
      );
      inputPos.value = '';
      document.getElementById('error-liquidar').classList.add('oculto');
      actualizarDiferenciaLiquidacion();
      abrirModal('modal-liquidar');
      await cargarMovimientosTurno(turnoSeleccionado.id_turno_caja);
      return;
    }

    if (btnRes) {
      const t = turnosCache.find((x) => Number(x.id_turno_caja) === Number(btnRes.dataset.resumen));
      if (!t) return;

      document.getElementById('res-subtitulo').textContent =
        `${t.nombre_sede} - Cajera: ${t.cajero} (${t.nombre_caja})`;
      document.getElementById('res-remesa').textContent = formatearCOP(t.remesa_verificada);
      document.getElementById('res-base').textContent = formatearCOP(t.base_inicial);
      document.getElementById('res-salidas').textContent = formatearCOP(t.salidas);
      document.getElementById('res-transferencias').textContent = formatearCOP(t.transferencias);
      document.getElementById('res-cxc').textContent = formatearCOP(t.fiados_cxc);
      document.getElementById('res-total-efectivo').textContent = formatearCOP(
        Number(t.remesa_verificada || 0) + Number(t.base_inicial || 0)
      );
      document.getElementById('res-venta-pos').textContent = formatearCOP(t.venta_bruta_pos || 0);

      const dif = Number(t.diferencia_liquidacion || 0);
      const barra = document.getElementById('res-barra-diferencia');
      document.getElementById('res-diferencia').textContent = formatearCOP(dif);
      barra.className = 'barra-diferencia-cuadre';
      if (dif === 0) barra.classList.add('dif-exacta');
      else if (dif < 0) barra.classList.add('dif-falta');
      else barra.classList.add('dif-sobra');

      abrirModal('modal-resumen');
    }
  });

  document.getElementById('form-liquidar').addEventListener('submit', async (e) => {
    e.preventDefault();
    const errEl = document.getElementById('error-liquidar');
    const btn = document.getElementById('btn-aprobar-arqueo');
    errEl.classList.add('oculto');

    const ventaPos = extraerNumero(inputPos.value);
    if (ventaPos <= 0 || ventaPos > MONTO_MAXIMO_POS) {
      errEl.textContent = `Ingresa una Venta Bruta POS válida (entre $1 y ${formatearCOP(MONTO_MAXIMO_POS)}).`;
      errEl.classList.remove('oculto');
      return;
    }

    btn.disabled = true;
    try {
      await peticionApi('/api/contadora/cuadres/liquidar', {
        metodo: 'POST',
        cuerpo: {
          id_turno_caja: Number(document.getElementById('liq-id-turno').value),
          id_remesa_efectivo: Number(document.getElementById('liq-id-remesa').value || 0),
          venta_bruta_pos: ventaPos
        }
      });
      cerrarModal('modal-liquidar');
      await cargarTurnos();
    } catch (error) {
      errEl.textContent = error.message;
      errEl.classList.remove('oculto');
    } finally {
      btn.disabled = false;
    }
  });

  await cargarTurnos();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', inicializar);
} else {
  inicializar();
}