import { inicializarSidebar } from '../../components/sidebar.js';
import { obtenerSesionActiva } from '../../services/autenticacion_service.js';
import {
  obtenerDashboardContadora,
  aprobarArqueoRemesa,
  registrarAbonoFactura
} from '../../services/contadora_service.js';
import { escaparHtml, bloquearEmojisEnInputs } from '../../utils/formato.js';

let facturasCache = [];
let auditoriasCache = [];
let remesaSeleccionada = null;
let facturaSeleccionada = null;

function formatearCOP(valor) {
  const num = Number(valor || 0);
  const signo = num < 0 ? '-' : '';
  return `${signo}$${new Intl.NumberFormat('es-CO').format(Math.abs(num))}`;
}

function abrirModal(id) {
  document.getElementById(id)?.classList.remove('oculto');
}

function cerrarModal(id) {
  document.getElementById(id)?.classList.add('oculto');
}

function renderizarKpis(kpis) {
  document.getElementById('kpi-recaudado').textContent = formatearCOP(kpis.total_recaudado_hoy);
  document.getElementById('kpi-sedes').textContent = `CONSOLIDADO ${kpis.sedes_consolidadas} SEDES`;

  document.getElementById('kpi-descuadres').textContent = formatearCOP(kpis.descuadres_reportados);
  document.getElementById('kpi-turnos-dif').textContent =
    `${kpis.turnos_con_diferencia} ${kpis.turnos_con_diferencia === 1 ? 'TURNO' : 'TURNOS'} CON DIFERENCIA`;

  document.getElementById('kpi-pagos').textContent = formatearCOP(kpis.pagos_pendientes);
  document.getElementById('kpi-deudas-pagar').textContent = `${kpis.deudas_por_pagar} DEUDAS POR PAGAR`;

  document.getElementById('kpi-deudas-clientes').textContent = formatearCOP(kpis.deudas_clientes);
  document.getElementById('kpi-clientes-pagar').textContent = `${kpis.clientes_por_pagar} CLIENTES POR PAGAR`;
}

function renderizarCxp(lista) {
  const contenedor = document.getElementById('lista-cxp');
  if (!lista.length) {
    contenedor.innerHTML = '<p class="vacio-panel">No hay cuentas por pagar pendientes.</p>';
    return;
  }

  contenedor.innerHTML = lista.map((f) => {
    const abonado = Number(f.monto_abonado_acumulado || 0);
    const badge = abonado > 0
      ? `<span class="badge-estado badge-abonado">Abonado ${formatearCOP(abonado)}</span>`
      : '<span class="badge-estado badge-sin-abono">Sin abono</span>';

    return `
      <div class="fila-cxp">
        <div>
          <div class="cxp-titulo">${escaparHtml(f.proveedor)} ${badge}</div>
          <div class="cxp-sub">Guía: ${escaparHtml(f.numero_factura_remision)} • ${escaparHtml(f.nombre_sede)}</div>
        </div>
        <div class="cxp-derecha">
          <span class="cxp-sub">Saldo Pendiente</span>
          <strong class="texto-rojo">${formatearCOP(f.saldo_pendiente)}</strong>
          <button type="button" class="btn-accion-sm" data-abonar="${Number(f.id_factura_proveedor)}">Abonar</button>
        </div>
      </div>
    `;
  }).join('');
}

function renderizarAuditorias(lista) {
  const tbody = document.getElementById('cuerpo-auditorias');
  if (!lista.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="vacio-panel">No hay remesas registradas.</td></tr>';
    return;
  }

  tbody.innerHTML = lista.map((a) => {
    const estado = String(a.estado_verificacion || 'PENDIENTE').toUpperCase();
    let badge = '<span class="badge-estado badge-pendiente">Pendiente</span>';
    if (estado === 'EXACTO') badge = '<span class="badge-estado badge-exacto">Exacto</span>';
    if (estado === 'FALTANTE') badge = '<span class="badge-estado badge-falta">Falta</span>';
    if (estado === 'SOBRANTE') badge = '<span class="badge-estado badge-sobra">Sobra</span>';

    const declaradoNum = Number(a.monto_declarado || 0);
    const claseDeclarado = declaradoNum < 0 ? 'texto-rojo' : 'texto-verde';
    const contadoTexto = a.monto_recibido !== null ? formatearCOP(a.monto_recibido) : '—';
    const claseContado = Number(a.monto_diferencia_remesa || 0) < 0 ? 'texto-rojo' : 'texto-verde';

    const accion = estado === 'PENDIENTE'
      ? `<button type="button" class="btn-accion-sm" data-verificar="${Number(a.id_turno_caja)}">Verificar</button>`
      : '<span class="texto-verde">✓ Auditado</span>';

    return `
      <tr>
        <td><strong>${escaparHtml(a.nombre_sede)}</strong><br><small>${escaparHtml(a.cajero)}</small></td>
        <td class="${claseDeclarado}">${formatearCOP(declaradoNum)}</td>
        <td class="${claseContado}">${contadoTexto}</td>
        <td>${badge}</td>
        <td>${accion}</td>
      </tr>
    `;
  }).join('');
}

function actualizarDiferenciaModal() {
  if (!remesaSeleccionada) return;
  const declarado = Number(remesaSeleccionada.monto_declarado || 0);
  const contado = Number(document.getElementById('arqueo-contado').value || 0);
  const diferencia = contado - declarado;

  const caja = document.getElementById('caja-diferencia');
  const texto = document.getElementById('arqueo-diferencia');
  texto.textContent = formatearCOP(diferencia);

  caja.className = 'barra-diferencia';
  if (diferencia === 0) caja.classList.add('dif-exacta');
  else if (diferencia < 0) caja.classList.add('dif-falta');
  else caja.classList.add('dif-sobra');
}

async function cargarDatos() {
  try {
    const datos = await obtenerDashboardContadora();
    facturasCache = datos.cuentas_por_pagar || [];
    auditoriasCache = datos.auditorias || [];
    renderizarKpis(datos.kpis);
    renderizarCxp(facturasCache);
    renderizarAuditorias(auditoriasCache);
  } catch (error) {
    document.getElementById('lista-cxp').innerHTML =
      `<p class="vacio-panel texto-rojo">${escaparHtml(error.message)}</p>`;
  }
}

async function inicializar() {
  const sesion = obtenerSesionActiva();
  const rol = sesion?.usuario?.rol;
  if (!sesion?.usuario || (rol !== 'Contadora' && rol !== 'Administrador')) {
    window.location.href = '../auth/login.html';
    return;
  }

  inicializarSidebar('inicio');
  bloquearEmojisEnInputs();

  document.getElementById('nombre-usuario-contadora').textContent =
    (sesion.usuario.nombre_completo || sesion.usuario.nombre_usuario || 'CONTADORA').toUpperCase();

  document.querySelectorAll('[data-cerrar]').forEach((btn) => {
    btn.addEventListener('click', () => cerrarModal(btn.dataset.cerrar));
  });

  // Delegación de eventos para botón Abonar (CXP)
  document.getElementById('lista-cxp').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-abonar]');
    if (!btn) return;
    facturaSeleccionada = facturasCache.find(
      (f) => Number(f.id_factura_proveedor) === Number(btn.dataset.abonar)
    );
    if (!facturaSeleccionada) return;

    document.getElementById('abono-id-factura').value = facturaSeleccionada.id_factura_proveedor;
    document.getElementById('abono-proveedor').textContent = facturaSeleccionada.proveedor;
    document.getElementById('abono-factura').textContent = facturaSeleccionada.numero_factura_remision;
    document.getElementById('abono-saldo').textContent = formatearCOP(facturaSeleccionada.saldo_pendiente);
    document.getElementById('abono-monto').value = '';
    document.getElementById('abono-monto').max = facturaSeleccionada.saldo_pendiente;
    document.getElementById('error-abono').classList.add('oculto');
    abrirModal('modal-abono');
  });

  // Delegación de eventos para botón Verificar (Arqueo)
  document.getElementById('cuerpo-auditorias').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-verificar]');
    if (!btn) return;
    remesaSeleccionada = auditoriasCache.find(
      (a) => Number(a.id_turno_caja) === Number(btn.dataset.verificar)
    );
    if (!remesaSeleccionada) return;

    const declaradoNum = Number(remesaSeleccionada.monto_declarado || 0);
    document.getElementById('arqueo-id-remesa').value = remesaSeleccionada.id_remesa_efectivo || 0;
    document.getElementById('arqueo-identificador').textContent = remesaSeleccionada.identificador;
    document.getElementById('arqueo-sede-cajero').textContent =
      `${remesaSeleccionada.nombre_sede} — ${remesaSeleccionada.cajero}`;
    document.getElementById('arqueo-declarado').textContent = formatearCOP(declaradoNum);
    // Nunca precargar un valor negativo en un sobre físico
    document.getElementById('arqueo-contado').value = Math.max(0, declaradoNum);
    document.getElementById('arqueo-nota').value = '';
    document.getElementById('error-arqueo').classList.add('oculto');
    actualizarDiferenciaModal();
    abrirModal('modal-arqueo');
  });

  document.getElementById('arqueo-contado').addEventListener('input', actualizarDiferenciaModal);

  // Submit Arqueo
  document.getElementById('form-arqueo').addEventListener('submit', async (e) => {
    e.preventDefault();
    const errEl = document.getElementById('error-arqueo');
    const btn = document.getElementById('btn-submit-arqueo');
    errEl.classList.add('oculto');
    btn.disabled = true;

    try {
      await aprobarArqueoRemesa({
        id_remesa_efectivo: remesaSeleccionada?.id_remesa_efectivo || 0,
        id_turno_caja: remesaSeleccionada?.id_turno_caja || 0,
        monto_recibido: document.getElementById('arqueo-contado').value,
        observacion_auditoria: document.getElementById('arqueo-nota').value.trim()
      });
      cerrarModal('modal-arqueo');
      await cargarDatos();
    } catch (error) {
      errEl.textContent = error.message;
      errEl.classList.remove('oculto');
    } finally {
      btn.disabled = false;
    }
  });

  // Submit Abono CXP
  document.getElementById('form-abono').addEventListener('submit', async (e) => {
    e.preventDefault();
    const errEl = document.getElementById('error-abono');
    const btn = document.getElementById('btn-submit-abono');
    errEl.classList.add('oculto');
    btn.disabled = true;

    try {
      await registrarAbonoFactura({
        id_factura_proveedor: document.getElementById('abono-id-factura').value,
        monto_abonar: document.getElementById('abono-monto').value,
        medio_pago: document.getElementById('abono-medio').value
      });
      cerrarModal('modal-abono');
      await cargarDatos();
    } catch (error) {
      errEl.textContent = error.message;
      errEl.classList.remove('oculto');
    } finally {
      btn.disabled = false;
    }
  });

  await cargarDatos();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', inicializar);
} else {
  inicializar();
}