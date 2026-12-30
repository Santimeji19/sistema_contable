import {
  obtenerSesionActiva,
  cerrarSesion
} from '../../services/autenticacion_service.js';
import { obtenerTurnoActivoRemoto } from '../../services/turno_service.js';
import {
  generarCodigoTransaccion,
  obtenerResumenYHistorialTurno,
  registrarCxc,
  registrarMovimientoCaja,
  registrarFacturaProveedor
} from '../../services/movimientos_service.js';
import {
  obtenerTrasladosPendientes,
  registrarMovimientoCarne,
  confirmarTraslado,
  reportarNovedadTraslado,
  obtenerNotificacionesCarne,
  obtenerResumenNotificaciones,
  marcarTodasNotificacionesLeidas
} from '../../services/notificaciones_carne_service.js';
import {
  escaparHtml,
  bloquearEmojisEnInputs,
  contieneEmojis,
  esReferenciaValida
} from '../../utils/formato.js';

const INTERVALO_POLLING_MS = 30000;
const MONTO_MAXIMO_COP = 50000000;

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
  const formulario = modal.querySelector('form');
  if (formulario) {
    formulario.dataset.codigoTx = generarCodigoTransaccion();
    limpiarErrorEnFormulario(formulario);
  }
  const primerCampo = modal.querySelector('input, select, textarea');
  if (primerCampo) primerCampo.focus();
}

function cerrarModal(modal) {
  if (!modal) return;
  modal.classList.add('oculto');
  modal.style.display = 'none';
  modal.querySelector('.error-inline-modal')?.remove();
}

function mostrarToastExito(mensaje) {
  let toast = document.getElementById('toast-confirmacion-global');
  if (!toast) {
    toast = document.createElement('div');
    toast.id = 'toast-confirmacion-global';
    toast.style.cssText =
      'position:fixed;bottom:20px;left:50%;transform:translateX(-50%);background:#15803D;color:#FFFFFF;padding:0.75rem 1.25rem;border-radius:10px;font-size:0.875rem;font-weight:600;box-shadow:0 8px 24px rgba(0,0,0,0.2);z-index:9999;transition:opacity 0.25s ease;';
    document.body.appendChild(toast);
  }
  toast.textContent = mensaje;
  toast.style.opacity = '1';
  clearTimeout(toast._timer);
  toast._timer = setTimeout(() => {
    toast.style.opacity = '0';
  }, 2800);
}

function mostrarErrorEnFormulario(formulario, mensaje) {
  let alerta = formulario.querySelector('.error-inline-modal');
  if (!alerta) {
    alerta = document.createElement('p');
    alerta.className = 'error-inline-modal';
    alerta.style.cssText =
      'background:#FEE2E2;color:#B91C1C;border:1px solid #FECACA;border-radius:8px;padding:0.55rem 0.75rem;font-size:0.8rem;font-weight:600;margin:0 0 0.75rem 0;';
    formulario.prepend(alerta);
  }
  alerta.textContent = mensaje;
}

function limpiarErrorEnFormulario(formulario) {
  formulario.querySelector('.error-inline-modal')?.remove();
}

function alternarEstadoEnvio(formulario, cargando) {
  const boton = formulario.querySelector('button[type="submit"]');
  if (!boton) return;

  if (cargando) {
    if (!boton.dataset.textoOriginal) {
      boton.dataset.textoOriginal = boton.textContent.trim();
    }
    boton.disabled = true;
    boton.textContent = 'Guardando...';
  } else {
    boton.disabled = false;
    if (boton.dataset.textoOriginal) {
      boton.textContent = boton.dataset.textoOriginal;
    }
  }
}

async function ejecutarEnvioFormulario(formulario, accionGuardar, mensajeExito, callbackPostExito) {
  if (formulario.dataset.enviando === '1') return;

  limpiarErrorEnFormulario(formulario);
  formulario.dataset.enviando = '1';
  alternarEstadoEnvio(formulario, true);

  const codigoTx = formulario.dataset.codigoTx || generarCodigoTransaccion();
  formulario.dataset.codigoTx = codigoTx;

  try {
    await accionGuardar(codigoTx);
    formulario.reset();
    delete formulario.dataset.codigoTx;

    const modalContenedor = formulario.closest('.fondo-modal') || formulario.closest('[id^="modal-"]');
    cerrarModal(modalContenedor);
    mostrarToastExito(mensajeExito);

    if (callbackPostExito) {
      await callbackPostExito();
    }
  } catch (error) {
    mostrarErrorEnFormulario(formulario, error.message || 'No se pudo guardar el registro.');
  } finally {
    formulario.dataset.enviando = '0';
    alternarEstadoEnvio(formulario, false);
  }
}

async function inicializarInicioCajera() {
  const sesion = obtenerSesionActiva();
  if (!sesion?.usuario || sesion.usuario.rol !== 'Cajero') {
    window.location.href = '../auth/login.html';
    return;
  }

  let turno;
  try {
    turno = await obtenerTurnoActivoRemoto();
  } catch {
    return;
  }

  if (!turno) {
    window.location.href = './apertura_turno.html';
    return;
  }

  // Bloquear emojis en tiempo real en todos los campos de texto y textareas
  bloquearEmojisEnInputs();

  const elSede = document.getElementById('nombre-sede');
  const elCaja = document.getElementById('nombre-caja');
  const elCajera = document.getElementById('nombre-cajera');
  const elBase = document.getElementById('monto-base-inicial');

  if (elSede) elSede.textContent = (turno.nombre_sede || '—').toUpperCase();
  if (elCaja) elCaja.textContent = turno.nombre_caja || '—';
  if (elCajera) elCajera.textContent = turno.nombre_cajera || '—';
  if (elBase) elBase.textContent = formatearCOP(turno.base_inicial);

  let trasladoSeleccionadoId = null;
  let pollingEnCurso = false;

  // Formato COP con tope máximo en vivo
  document.querySelectorAll('.campo-cop').forEach((input) => {
    input.addEventListener('input', () => {
      let numero = extraerNumero(input.value);
      if (numero > MONTO_MAXIMO_COP) {
        numero = MONTO_MAXIMO_COP;
      }
      input.value = numero ? formatearCOP(numero) : '';
    });
  });

  document.addEventListener('click', (evento) => {
    const botonAbrir = evento.target.closest('[data-modal]');
    if (botonAbrir) {
      const modal = resolverModalPorId(botonAbrir.dataset.modal);
      if (modal) abrirModal(modal);
      return;
    }

    const botonCerrar = evento.target.closest('[data-cerrar-modal]');
    if (botonCerrar) {
      cerrarModal(botonCerrar.closest('.fondo-modal') || botonCerrar.closest('[id^="modal-"]'));
      return;
    }

    if (evento.target.classList.contains('fondo-modal')) {
      cerrarModal(evento.target);
    }
  });

  document.addEventListener('keydown', (evento) => {
    if (evento.key !== 'Escape') return;
    document.querySelectorAll('.fondo-modal:not(.oculto)').forEach((modal) => cerrarModal(modal));
  });

  // Campana de notificaciones
  const btnCampana = document.getElementById('boton-notificaciones-carne');
  const modalNotificaciones = document.getElementById('modal-notificaciones-carne');
  const btnMarcarLeidas = document.getElementById('boton-marcar-leidas');

  btnCampana?.addEventListener('click', async () => {
    abrirModal(modalNotificaciones);
    await cargarYRenderizarNotificaciones();
  });

  btnMarcarLeidas?.addEventListener('click', async () => {
    try {
      await marcarTodasNotificacionesLeidas();
      await cargarYRenderizarNotificaciones();
      actualizarBadgeCampana(0);
    } catch (error) {
      console.error(error);
    }
  });

  // Cerrar sesión (conserva el turno abierto en BD)
  const modalSalir = document.getElementById('modal-cerrar-sesion');
  document.getElementById('boton-abrir-salir')?.addEventListener('click', () => abrirModal(modalSalir));
  document.getElementById('boton-confirmar-salir')?.addEventListener('click', () => {
    cerrarSesion();
    window.location.href = '../auth/login.html';
  });

  // 1. CXC
  const formCxc = document.getElementById('form-cxc');
  formCxc?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const cliente = document.getElementById('cxc-cliente')?.value.trim() || '';
    const factura = document.getElementById('cxc-factura')?.value.trim() || '';
    const monto = extraerNumero(document.getElementById('cxc-monto')?.value);
    const saldo_favor = extraerNumero(document.getElementById('cxc-saldo-favor')?.value);

    if (!cliente || !factura || monto <= 0) {
      mostrarErrorEnFormulario(formCxc, 'Completa cliente, número de factura y un monto mayor a $0.');
      return;
    }
    if (contieneEmojis(cliente) || !esReferenciaValida(factura)) {
      mostrarErrorEnFormulario(formCxc, 'No se permiten emojis ni caracteres especiales en cliente o N° de factura.');
      return;
    }
    if (monto > MONTO_MAXIMO_COP || saldo_favor > MONTO_MAXIMO_COP) {
      mostrarErrorEnFormulario(formCxc, `El monto no puede superar ${formatearCOP(MONTO_MAXIMO_COP)}.`);
      return;
    }

    await ejecutarEnvioFormulario(
      formCxc,
      (codigoTx) => registrarCxc({ cliente, factura, monto, saldo_favor, codigo_transaccion_local: codigoTx }),
      'CXC registrado correctamente.',
      actualizarResumen
    );
  });

  // 2. Transferencia
  const formTransferencia = document.getElementById('form-transferencia');
  formTransferencia?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const plataforma = document.getElementById('transf-banco')?.value || '';
    const monto = extraerNumero(document.getElementById('transf-monto')?.value);
    const observacion = document.getElementById('transf-obs')?.value.trim() || '';

    if (!plataforma || monto <= 0) {
      mostrarErrorEnFormulario(formTransferencia, 'Selecciona la plataforma destino e ingresa un monto mayor a $0.');
      return;
    }
    if (contieneEmojis(observacion)) {
      mostrarErrorEnFormulario(formTransferencia, 'No se permiten emojis en la observación.');
      return;
    }
    if (monto > MONTO_MAXIMO_COP) {
      mostrarErrorEnFormulario(formTransferencia, `El monto no puede superar ${formatearCOP(MONTO_MAXIMO_COP)}.`);
      return;
    }

    await ejecutarEnvioFormulario(
      formTransferencia,
      (codigoTx) =>
        registrarMovimientoCaja({
          tipo: 'TRANSFERENCIA',
          plataforma,
          monto,
          observacion,
          codigo_transaccion_local: codigoTx
        }),
      'Transferencia registrada correctamente.',
      actualizarResumen
    );
  });

  // 3. Efectivo
  const formEfectivo = document.getElementById('form-efectivo');
  formEfectivo?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const concepto = document.getElementById('efec-concepto')?.value || '';
    const monto = extraerNumero(document.getElementById('efec-monto')?.value);
    const observacion = document.getElementById('efec-obs')?.value.trim() || '';

    if (!concepto || monto <= 0) {
      mostrarErrorEnFormulario(formEfectivo, 'Selecciona el concepto e ingresa un monto mayor a $0.');
      return;
    }
    if (contieneEmojis(observacion)) {
      mostrarErrorEnFormulario(formEfectivo, 'No se permiten emojis en la observación.');
      return;
    }
    if (monto > MONTO_MAXIMO_COP) {
      mostrarErrorEnFormulario(formEfectivo, `El monto no puede superar ${formatearCOP(MONTO_MAXIMO_COP)}.`);
      return;
    }

    await ejecutarEnvioFormulario(
      formEfectivo,
      (codigoTx) =>
        registrarMovimientoCaja({
          tipo: 'EFECTIVO',
          concepto,
          monto,
          observacion,
          codigo_transaccion_local: codigoTx
        }),
      'Movimiento de efectivo registrado.',
      actualizarResumen
    );
  });

  // 4. Salidas
  const formSalidas = document.getElementById('form-salidas');
  formSalidas?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const categoria = document.getElementById('salida-categoria')?.value || '';
    const beneficiario = document.getElementById('salida-beneficiario')?.value.trim() || '';
    const monto = extraerNumero(document.getElementById('salida-monto')?.value);
    const observacion = document.getElementById('salida-obs')?.value.trim() || '';

    if (!categoria || !beneficiario || monto <= 0) {
      mostrarErrorEnFormulario(formSalidas, 'Completa categoría, beneficiario y un monto mayor a $0.');
      return;
    }
    if (contieneEmojis(beneficiario) || contieneEmojis(observacion)) {
      mostrarErrorEnFormulario(formSalidas, 'No se permiten emojis en beneficiario u observación.');
      return;
    }
    if (monto > MONTO_MAXIMO_COP) {
      mostrarErrorEnFormulario(formSalidas, `El monto no puede superar ${formatearCOP(MONTO_MAXIMO_COP)}.`);
      return;
    }

    await ejecutarEnvioFormulario(
      formSalidas,
      (codigoTx) =>
        registrarMovimientoCaja({
          tipo: 'SALIDA',
          categoria,
          beneficiario,
          monto,
          observacion,
          codigo_transaccion_local: codigoTx
        }),
      'Salida registrada correctamente.',
      actualizarResumen
    );
  });

  // 5. Entrada y salida (Movimientos de carne)
  const formEntradaSalida = document.getElementById('form-entrada-salida');
  formEntradaSalida?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const tipo = document.getElementById('carne-tipo')?.value || 'Traslado de carne';
    const sede_destino = document.getElementById('carne-sede')?.value || '';
    const peso = document.getElementById('carne-peso')?.value.trim() || '';
    const corte = document.getElementById('carne-corte')?.value.trim() || '';
    const observacion = document.getElementById('carne-obs')?.value.trim() || '';

    if (!sede_destino || !peso || !corte) {
      mostrarErrorEnFormulario(formEntradaSalida, 'Completa sede destino, peso y corte de carne.');
      return;
    }
    if (contieneEmojis(peso) || contieneEmojis(corte) || contieneEmojis(observacion)) {
      mostrarErrorEnFormulario(formEntradaSalida, 'No se permiten emojis en estos campos.');
      return;
    }

    await ejecutarEnvioFormulario(
      formEntradaSalida,
      () => registrarMovimientoCarne({ tipo, sede_destino, peso, corte, observacion }),
      'Traslado de carne registrado.',
      sincronizarAlertasEnSegundoPlano
    );
  });

  // 6. Factura Proveedores
  const formFacturaProv = document.getElementById('form-factura-proveedores');
  formFacturaProv?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const proveedor = document.getElementById('prov-nombre')?.value.trim() || '';
    const factura = document.getElementById('prov-factura')?.value.trim() || '';
    const monto = extraerNumero(document.getElementById('prov-monto')?.value);

    if (!proveedor || !factura || monto <= 0) {
      mostrarErrorEnFormulario(formFacturaProv, 'Completa proveedor, número de factura y monto.');
      return;
    }
    if (contieneEmojis(proveedor) || !esReferenciaValida(factura)) {
      mostrarErrorEnFormulario(formFacturaProv, 'No se permiten emojis ni caracteres especiales en proveedor o factura.');
      return;
    }
    if (monto > MONTO_MAXIMO_COP) {
      mostrarErrorEnFormulario(formFacturaProv, `El monto no puede superar ${formatearCOP(MONTO_MAXIMO_COP)}.`);
      return;
    }

    await ejecutarEnvioFormulario(
      formFacturaProv,
      () => registrarFacturaProveedor({ proveedor, factura, monto }),
      'Factura de proveedor registrada.',
      actualizarResumen
    );
  });

  // Reportar Novedad en traslado
  const formNovedad = document.getElementById('form-reportar-novedad');
  formNovedad?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!trasladoSeleccionadoId) return;

    const observacion = document.getElementById('novedad-observacion')?.value.trim() || '';
    if (!observacion) {
      mostrarErrorEnFormulario(formNovedad, 'Describe la novedad encontrada.');
      return;
    }
    if (contieneEmojis(observacion)) {
      mostrarErrorEnFormulario(formNovedad, 'No se permiten emojis en la observación.');
      return;
    }

    await ejecutarEnvioFormulario(
      formNovedad,
      () => reportarNovedadTraslado(trasladoSeleccionadoId, observacion),
      'Novedad reportada correctamente.',
      async () => {
        trasladoSeleccionadoId = null;
        await sincronizarAlertasEnSegundoPlano();
      }
    );
  });

  async function actualizarResumen() {
    try {
      const { resumen } = await obtenerResumenYHistorialTurno();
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
    } catch (error) {
      console.error('Error al actualizar resumen:', error.message);
    }
  }

  async function renderizarTrasladosPendientes() {
    const seccion = document.getElementById('seccion-traslados');
    const lista = document.getElementById('lista-traslados-pendientes');
    const badge = document.getElementById('badge-pendientes-traslado');
    if (!seccion || !lista || !badge) return;

    try {
      const pendientes = await obtenerTrasladosPendientes();
      if (!pendientes || pendientes.length === 0) {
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
            <span><strong>${escaparHtml(t.producto)}</strong> — <span class="peso-rojo">${escaparHtml(t.cantidad)}</span></span>
            <span class="pill-origen">DESDE ${escaparHtml(t.sede_origen)}</span>
          </div>
          <p class="meta-traslado">Despachado: ${escaparHtml(t.fecha_hora)} por ${escaparHtml(t.despachado_por)}</p>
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
              <div><strong>${escaparHtml(t.producto)}</strong> — <span class="peso-rojo">${escaparHtml(t.cantidad)}</span> (${escaparHtml(t.sede_origen)})</div>
              <div>Despachado: ${escaparHtml(t.fecha_hora)} por ${escaparHtml(t.despachado_por)}</div>
            `;
          }
          abrirModal(document.getElementById('modal-reportar-novedad'));
        });

        card.querySelector('.btn-traslado-aprobar').addEventListener('click', async (ev) => {
          const btn = ev.currentTarget;
          btn.disabled = true;
          try {
            await confirmarTraslado(t.id_traslado);
            mostrarToastExito('Traslado confirmado.');
            await sincronizarAlertasEnSegundoPlano();
          } catch (error) {
            btn.disabled = false;
            console.error(error.message);
          }
        });

        lista.appendChild(card);
      });
    } catch (error) {
      console.error('Error al cargar traslados pendientes:', error.message);
    }
  }

  async function cargarYRenderizarNotificaciones() {
    const contenedor = document.getElementById('lista-notificaciones-carne');
    if (!contenedor) return;

    contenedor.innerHTML = '<p class="texto-confirmacion">Cargando notificaciones...</p>';

    try {
      const { sin_leer, notificaciones } = await obtenerNotificacionesCarne();
      actualizarBadgeCampana(sin_leer);

      if (!notificaciones || notificaciones.length === 0) {
        contenedor.innerHTML = '<p class="texto-confirmacion">No hay notificaciones registradas.</p>';
        return;
      }

      contenedor.innerHTML = notificaciones
        .map((n) => {
          const leida = Boolean(Number(n.leida));
          return `
            <article class="item-notificacion ${leida ? 'leida' : ''}">
              <div class="noti-cabecera">
                <span>${escaparHtml(n.titulo)}</span>
                <span>${escaparHtml(n.fecha_hora)}</span>
              </div>
              <p class="noti-producto">${escaparHtml(n.detalle)}</p>
              <p class="noti-detalle">Registrado por: ${escaparHtml(n.usuario_origen)}</p>
            </article>
          `;
        })
        .join('');
    } catch (error) {
      contenedor.innerHTML = `<p class="texto-confirmacion">${escaparHtml(error.message)}</p>`;
    }
  }

  function actualizarBadgeCampana(cantidad) {
    const contador = document.getElementById('contador-campana');
    if (!contador) return;
    const total = Number(cantidad || 0);
    contador.textContent = String(total);
    contador.classList.toggle('oculto', total === 0);
  }

  async function sincronizarAlertasEnSegundoPlano() {
    if (document.hidden || !navigator.onLine || pollingEnCurso) return;
    pollingEnCurso = true;

    try {
      const [resumenNotis] = await Promise.all([
        obtenerResumenNotificaciones(),
        renderizarTrasladosPendientes()
      ]);
      actualizarBadgeCampana(resumenNotis?.sin_leer || 0);
    } catch {
      // Silencioso en polling
    } finally {
      pollingEnCurso = false;
    }
  }

  await Promise.all([actualizarResumen(), sincronizarAlertasEnSegundoPlano()]);
  setInterval(sincronizarAlertasEnSegundoPlano, INTERVALO_POLLING_MS);
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) sincronizarAlertasEnSegundoPlano();
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', inicializarInicioCajera);
} else {
  inicializarInicioCajera();
}