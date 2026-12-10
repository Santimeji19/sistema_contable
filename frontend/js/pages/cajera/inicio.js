import {
  obtenerSesionActiva,
  cerrarSesion
} from '../../services/autenticacion_service.js';
import { obtenerTurnoActivo } from '../../services/turno_service.js';
import {
  registrarMovimientoTurno,
  calcularResumenTurno
} from '../../services/movimientos_service.js';
import {
  obtenerTrasladosPendientes,
  confirmarTraslado,
  reportarNovedadTraslado,
  obtenerNotificacionesCarne,
  registrarNotificacionCarne,
  marcarTodasNotificacionesLeidas
} from '../../services/notificaciones_carne_service.js';

function formatearCOP(valor) {
  return `$ ${new Intl.NumberFormat('es-CO').format(Number(valor || 0))}`;
}

function extraerNumero(texto) {
  const digitos = String(texto || '').replace(/\D/g, '');
  return digitos ? Number(digitos) : 0;
}

function resolverModalPorId(idSolicitado) {
  if (!idSolicitado) return null;
  const directo = document.getElementById(idSolicitado);
  if (directo) return directo;

  // Tolerancia ante singular/plural en Transferencia(s)
  const alias = {
    'modal-transferencia': 'modal-transferencias',
    'modal-transferencias': 'modal-transferencia'
  };
  return alias[idSolicitado] ? document.getElementById(alias[idSolicitado]) : null;
}

function abrirModal(modal) {
  if (!modal) return;
  modal.classList.remove('oculto');
  modal.style.display = 'flex';
  const primerCampo = modal.querySelector('input, select, textarea');
  if (primerCampo) primerCampo.focus();
}

function cerrarModal(modal) {
  if (!modal) return;
  modal.classList.add('oculto');
  modal.style.display = '';
  const errorPrevio = modal.querySelector('.error-inline-modal');
  if (errorPrevio) errorPrevio.remove();
}

function mostrarErrorEnFormulario(formulario, mensaje) {
  let alerta = formulario.querySelector('.error-inline-modal');
  if (!alerta) {
    alerta = document.createElement('p');
    alerta.className = 'error-inline-modal';
    alerta.style.cssText =
      'background:#FEE2E2;color:#B91C1C;border:1px solid #FECACA;border-radius:8px;padding:0.55rem 0.75rem;font-size:0.8rem;font-weight:600;margin:0;';
    formulario.prepend(alerta);
  }
  alerta.textContent = mensaje;
}

function limpiarErrorEnFormulario(formulario) {
  formulario.querySelector('.error-inline-modal')?.remove();
}

function inicializarInicioCajera() {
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

  // Contexto del turno
  const elSede = document.getElementById('nombre-sede');
  const elCaja = document.getElementById('nombre-caja');
  const elCajera = document.getElementById('nombre-cajera');
  const elBase = document.getElementById('monto-base-inicial');

  if (elSede) elSede.textContent = (turno.nombre_sede || '—').toUpperCase();
  if (elCaja) elCaja.textContent = turno.nombre_caja || '—';
  if (elCajera) elCajera.textContent = turno.nombre_cajera || '—';
  if (elBase) elBase.textContent = formatearCOP(turno.base_inicial);

  let trasladoSeleccionadoId = null;

  // Formateo COP automático en todos los inputs con clase .campo-cop
  document.querySelectorAll('.campo-cop').forEach((input) => {
    input.addEventListener('input', () => {
      const numero = extraerNumero(input.value);
      input.value = numero ? formatearCOP(numero) : '';
    });
  });

  // Delegación global de clics para abrir y cerrar cualquier modal
  document.addEventListener('click', (evento) => {
    const botonAbrir = evento.target.closest('[data-modal]');
    if (botonAbrir) {
      const idModal = botonAbrir.dataset.modal;
      const modal = resolverModalPorId(idModal);
      if (modal) {
        abrirModal(modal);
      } else {
        console.warn(`[Inicio] No se encontró el modal con id="${idModal}" en inicio.html.`);
      }
      return;
    }

    const botonCerrar = evento.target.closest('[data-cerrar-modal]');
    if (botonCerrar) {
      cerrarModal(botonCerrar.closest('.fondo-modal'));
      return;
    }

    // Cerrar al hacer clic en el fondo oscuro del modal
    if (evento.target.classList.contains('fondo-modal')) {
      cerrarModal(evento.target);
    }
  });

  // Cerrar modales abiertos con la tecla Escape
  document.addEventListener('keydown', (evento) => {
    if (evento.key !== 'Escape') return;
    document.querySelectorAll('.fondo-modal:not(.oculto)').forEach((modal) => cerrarModal(modal));
  });

  // Campana de notificaciones de carne
  const btnCampana = document.getElementById('boton-notificaciones-carne');
  const modalNotificaciones = document.getElementById('modal-notificaciones-carne');
  const btnMarcarLeidas = document.getElementById('boton-marcar-leidas');

  btnCampana?.addEventListener('click', () => {
    renderizarNotificacionesCarne();
    abrirModal(modalNotificaciones);
  });

  btnMarcarLeidas?.addEventListener('click', () => {
    marcarTodasNotificacionesLeidas();
    renderizarNotificacionesCarne();
    actualizarContadorCampana();
  });

  // Cerrar sesión
  const modalSalir = document.getElementById('modal-cerrar-sesion');
  document.getElementById('boton-abrir-salir')?.addEventListener('click', () => {
    abrirModal(modalSalir);
  });
  document.getElementById('boton-confirmar-salir')?.addEventListener('click', () => {
    cerrarSesion();
    window.location.href = '../auth/login.html';
  });

  // 1. Formulario CXC
  const formCxc = document.getElementById('form-cxc');
  formCxc?.addEventListener('submit', (e) => {
    e.preventDefault();
    limpiarErrorEnFormulario(formCxc);

    const cliente = document.getElementById('cxc-cliente')?.value.trim() || '';
    const factura = document.getElementById('cxc-factura')?.value.trim() || '';
    const monto = extraerNumero(document.getElementById('cxc-monto')?.value);
    const saldoFavor = extraerNumero(document.getElementById('cxc-saldo-favor')?.value);

    if (!cliente || !factura || monto <= 0) {
      mostrarErrorEnFormulario(formCxc, 'Completa cliente, número de factura y un monto mayor a $0.');
      return;
    }

    registrarMovimientoTurno({
      id_turno: turno.id_turno,
      tipo: 'CXC',
      cliente,
      factura,
      monto,
      saldo_favor: saldoFavor
    });

    formCxc.reset();
    cerrarModal(formCxc.closest('.fondo-modal'));
    actualizarResumen();
  });

  // 2. Formulario Transferencia
  const formTransferencia = document.getElementById('form-transferencia');
  formTransferencia?.addEventListener('submit', (e) => {
    e.preventDefault();
    limpiarErrorEnFormulario(formTransferencia);

    const plataforma = document.getElementById('transf-banco')?.value || '';
    const monto = extraerNumero(document.getElementById('transf-monto')?.value);
    const observacion = document.getElementById('transf-obs')?.value.trim() || '';

    if (!plataforma || monto <= 0) {
      mostrarErrorEnFormulario(formTransferencia, 'Selecciona la plataforma destino e ingresa un monto mayor a $0.');
      return;
    }

    registrarMovimientoTurno({
      id_turno: turno.id_turno,
      tipo: 'TRANSFERENCIA',
      plataforma,
      monto,
      observacion
    });

    formTransferencia.reset();
    cerrarModal(formTransferencia.closest('.fondo-modal'));
    actualizarResumen();
  });

  // 3. Formulario Efectivo
  const formEfectivo = document.getElementById('form-efectivo');
  formEfectivo?.addEventListener('submit', (e) => {
    e.preventDefault();
    limpiarErrorEnFormulario(formEfectivo);

    const concepto = document.getElementById('efec-concepto')?.value || '';
    const monto = extraerNumero(document.getElementById('efec-monto')?.value);
    const observacion = document.getElementById('efec-obs')?.value.trim() || '';

    if (!concepto || monto <= 0) {
      mostrarErrorEnFormulario(formEfectivo, 'Selecciona el concepto e ingresa un monto mayor a $0.');
      return;
    }

    registrarMovimientoTurno({
      id_turno: turno.id_turno,
      tipo: 'EFECTIVO',
      concepto,
      monto,
      observacion
    });

    formEfectivo.reset();
    cerrarModal(formEfectivo.closest('.fondo-modal'));
    actualizarResumen();
  });

  // 4. Formulario Salidas
  const formSalidas = document.getElementById('form-salidas');
  formSalidas?.addEventListener('submit', (e) => {
    e.preventDefault();
    limpiarErrorEnFormulario(formSalidas);

    const categoria = document.getElementById('salida-categoria')?.value || '';
    const beneficiario = document.getElementById('salida-beneficiario')?.value.trim() || '';
    const monto = extraerNumero(document.getElementById('salida-monto')?.value);
    const observacion = document.getElementById('salida-obs')?.value.trim() || '';

    if (!categoria || !beneficiario || monto <= 0) {
      mostrarErrorEnFormulario(formSalidas, 'Completa categoría, beneficiario y un monto mayor a $0.');
      return;
    }

    registrarMovimientoTurno({
      id_turno: turno.id_turno,
      tipo: 'SALIDA',
      categoria,
      beneficiario,
      monto,
      observacion
    });

    formSalidas.reset();
    cerrarModal(formSalidas.closest('.fondo-modal'));
    actualizarResumen();
  });

  // 5. Formulario Entrada y salida (Movimientos de carne)
  const formEntradaSalida = document.getElementById('form-entrada-salida');
  formEntradaSalida?.addEventListener('submit', (e) => {
    e.preventDefault();
    limpiarErrorEnFormulario(formEntradaSalida);

    const tipoMov = document.getElementById('carne-tipo')?.value || '';
    const sedeDestino = document.getElementById('carne-sede')?.value || '';
    const peso = document.getElementById('carne-peso')?.value.trim() || '';
    const corte = document.getElementById('carne-corte')?.value.trim() || '';
    const obs = document.getElementById('carne-obs')?.value.trim() || '';

    if (!sedeDestino || !peso || !corte) {
      mostrarErrorEnFormulario(formEntradaSalida, 'Completa sede destino, peso y corte de carne.');
      return;
    }

    registrarNotificacionCarne({
      tipo: tipoMov,
      producto: corte,
      cantidad: peso,
      detalle: `Destino: ${sedeDestino}${obs ? ` — ${obs}` : ''}`
    });

    formEntradaSalida.reset();
    cerrarModal(formEntradaSalida.closest('.fondo-modal'));
    actualizarContadorCampana();
  });

  // 6. Formulario Factura Proveedores
  const formFacturaProv = document.getElementById('form-factura-proveedores');
  formFacturaProv?.addEventListener('submit', (e) => {
    e.preventDefault();
    limpiarErrorEnFormulario(formFacturaProv);

    const proveedor = document.getElementById('prov-nombre')?.value.trim() || '';
    const factura = document.getElementById('prov-factura')?.value.trim() || '';
    const monto = extraerNumero(document.getElementById('prov-monto')?.value);

    if (!proveedor || !factura || monto <= 0) {
      mostrarErrorEnFormulario(formFacturaProv, 'Completa proveedor, número de factura y monto.');
      return;
    }

    registrarMovimientoTurno({
      id_turno: turno.id_turno,
      tipo: 'FACTURA_PROVEEDORES',
      proveedor,
      factura,
      monto
    });

    formFacturaProv.reset();
    cerrarModal(formFacturaProv.closest('.fondo-modal'));
    actualizarResumen();
  });

  // Formulario Reportar Novedad
  const formNovedad = document.getElementById('form-reportar-novedad');
  formNovedad?.addEventListener('submit', (e) => {
    e.preventDefault();
    if (!trasladoSeleccionadoId) return;

    const observacion = document.getElementById('novedad-observacion')?.value.trim() || '';
    if (!observacion) {
      mostrarErrorEnFormulario(formNovedad, 'Describe la novedad encontrada.');
      return;
    }

    reportarNovedadTraslado(trasladoSeleccionadoId, observacion);
    trasladoSeleccionadoId = null;
    formNovedad.reset();
    cerrarModal(formNovedad.closest('.fondo-modal'));
    renderizarTrasladosPendientes();
    actualizarContadorCampana();
  });

  function actualizarResumen() {
    const resumen = calcularResumenTurno(turno);
    const mapa = {
      'resumen-cxc': resumen.cxc,
      'resumen-transferencias': resumen.transferencias,
      'resumen-salidas': resumen.salidas,
      'resumen-efectivo': resumen.efectivo,
      'resumen-total': resumen.total_cuadre
    };

    Object.entries(mapa).forEach(([id, valor]) => {
      const el = document.getElementById(id);
      if (el) el.textContent = formatearCOP(valor);
    });
  }

  function renderizarTrasladosPendientes() {
    const seccion = document.getElementById('seccion-traslados');
    const lista = document.getElementById('lista-traslados-pendientes');
    const badge = document.getElementById('badge-pendientes-traslado');
    if (!seccion || !lista || !badge) return;

    const pendientes = obtenerTrasladosPendientes();
    if (pendientes.length === 0) {
      seccion.classList.add('oculto');
      return;
    }

    seccion.classList.remove('oculto');
    badge.textContent = `${pendientes.length} Pendiente${pendientes.length > 1 ? 's' : ''}`;
    lista.innerHTML = '';

    pendientes.forEach((t) => {
      const card = document.createElement('div');
      card.className = 'item-traslado';
      card.innerHTML = `
        <div class="fila-superior-traslado">
          <span><strong>${t.producto}</strong> — <span class="peso-rojo">${t.cantidad}</span></span>
          <span class="pill-origen">DESDE ${t.sede_origen}</span>
        </div>
        <p class="meta-traslado">Despachado: ${t.fecha_hora} por ${t.despachado_por}</p>
        <div class="acciones-traslado">
          <button type="button" class="btn-traslado-rechazar" aria-label="Reportar novedad">✕</button>
          <button type="button" class="btn-traslado-aprobar" aria-label="Confirmar recepción">✓</button>
        </div>
      `;

      card.querySelector('.btn-traslado-rechazar').addEventListener('click', () => {
        trasladoSeleccionadoId = t.id_traslado;
        const detalleEl = document.getElementById('detalle-traslado-novedad');
        if (detalleEl) {
          detalleEl.innerHTML = `
            <div><strong>${t.producto}</strong> — <span class="peso-rojo">${t.cantidad}</span> (${t.sede_origen})</div>
            <div>Despachado: ${t.fecha_hora} por ${t.despachado_por}</div>
          `;
        }
        abrirModal(document.getElementById('modal-reportar-novedad'));
      });

      card.querySelector('.btn-traslado-aprobar').addEventListener('click', () => {
        confirmarTraslado(t.id_traslado);
        renderizarTrasladosPendientes();
        actualizarContadorCampana();
      });

      lista.appendChild(card);
    });
  }

  function renderizarNotificacionesCarne() {
    const contenedor = document.getElementById('lista-notificaciones-carne');
    if (!contenedor) return;

    const notificaciones = obtenerNotificacionesCarne();
    if (notificaciones.length === 0) {
      contenedor.innerHTML = '<p class="texto-confirmacion">No hay movimientos de carne registrados.</p>';
      return;
    }

    contenedor.innerHTML = notificaciones
      .map(
        (n) => `
        <article class="item-notificacion ${n.leida ? 'leida' : ''}">
          <div class="noti-cabecera">
            <span>${n.tipo}</span>
            <span>${n.fecha_hora}</span>
          </div>
          <p class="noti-producto">${n.producto} — ${n.cantidad}</p>
          <p class="noti-detalle">${n.detalle}</p>
        </article>
      `
      )
      .join('');
  }

  function actualizarContadorCampana() {
    const contador = document.getElementById('contador-campana');
    if (!contador) return;

    const sinLeer = obtenerNotificacionesCarne().filter((n) => !n.leida).length;
    contador.textContent = String(sinLeer);
    contador.classList.toggle('oculto', sinLeer === 0);
  }

  actualizarResumen();
  renderizarTrasladosPendientes();
  actualizarContadorCampana();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', inicializarInicioCajera);
} else {
  inicializarInicioCajera();
}