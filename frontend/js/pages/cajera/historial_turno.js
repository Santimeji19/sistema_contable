import {
  obtenerSesionActiva,
  cerrarSesion
} from '../../services/autenticacion_service.js';
import { obtenerTurnoActivoRemoto } from '../../services/turno_service.js';
import { obtenerResumenYHistorialTurno } from '../../services/movimientos_service.js';

const ETIQUETAS_TIPO = {
  CXC: 'CXC',
  TRANSFERENCIA: 'Transferencia',
  EFECTIVO: 'Efectivo',
  SALIDA: 'Salidas',
  FACTURA_PROVEEDORES: 'Factura Prov.'
};

function formatearCOP(valor) {
  return `$${new Intl.NumberFormat('es-CO').format(Number(valor || 0))}`;
}

function formatearHora(fechaTexto) {
  if (!fechaTexto) return '—';
  const fecha = new Date(String(fechaTexto).replace(' ', 'T'));
  if (Number.isNaN(fecha.getTime())) return String(fechaTexto).slice(11, 16) || '—';

  return fecha.toLocaleTimeString('es-CO', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false
  });
}

function obtenerDetalleMovimiento(mov) {
  if (mov.cliente) return mov.cliente;
  if (mov.proveedor) return mov.proveedor;
  if (mov.categoria) {
    const extra = mov.beneficiario || mov.observacion;
    return extra ? `${mov.categoria} - ${extra}` : mov.categoria;
  }
  return mov.observacion || '—';
}

async function inicializarHistorial() {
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

  const cuerpoTabla = document.getElementById('cuerpo-tabla-historial');
  const contadorRegistros = document.getElementById('contador-registros');
  const estadoVacio = document.getElementById('estado-vacio');
  const envoltorioTabla = document.querySelector('.envoltorio-tabla');
  const inputBusqueda = document.getElementById('filtro-busqueda');
  const selectTipo = document.getElementById('filtro-tipo');

  let todosLosMovimientos = [];

  try {
    const { movimientos } = await obtenerResumenYHistorialTurno();
    todosLosMovimientos = movimientos || [];
  } catch (error) {
    estadoVacio.querySelector('p').textContent = error.message;
    envoltorioTabla.classList.add('oculto');
    estadoVacio.classList.remove('oculto');
  }

  function renderizarTabla() {
    const texto = inputBusqueda.value.trim().toLowerCase();
    const tipoFiltro = selectTipo.value;

    const filtrados = todosLosMovimientos.filter((mov) => {
      const coincideTipo = tipoFiltro === 'TODOS' || mov.tipo === tipoFiltro;
      if (!coincideTipo) return false;

      if (!texto) return true;
      const detalle = obtenerDetalleMovimiento(mov).toLowerCase();
      const factura = String(mov.factura || '').toLowerCase();
      const tipoTexto = (ETIQUETAS_TIPO[mov.tipo] || mov.tipo).toLowerCase();

      return detalle.includes(texto) || factura.includes(texto) || tipoTexto.includes(texto);
    });

    contadorRegistros.textContent = `${filtrados.length} ${filtrados.length === 1 ? 'Registro' : 'Registros'}`;

    if (filtrados.length === 0) {
      cuerpoTabla.innerHTML = '';
      envoltorioTabla.classList.add('oculto');
      estadoVacio.classList.remove('oculto');
      return;
    }

    envoltorioTabla.classList.remove('oculto');
    estadoVacio.classList.add('oculto');

    cuerpoTabla.innerHTML = filtrados
      .map((mov) => {
        const hora = formatearHora(mov.fecha_hora);
        const tipo = ETIQUETAS_TIPO[mov.tipo] || mov.tipo;
        const detalle = obtenerDetalleMovimiento(mov);
        const factura = mov.factura || '—';
        const monto = formatearCOP(mov.monto);

        return `
          <tr>
            <td class="campo-tabular">${hora}</td>
            <td>${tipo}</td>
            <td class="celda-detalle">${detalle}</td>
            <td class="campo-tabular">${factura}</td>
            <td class="texto-derecha campo-tabular">${monto}</td>
          </tr>
        `;
      })
      .join('');
  }

  inputBusqueda.addEventListener('input', renderizarTabla);
  selectTipo.addEventListener('change', renderizarTabla);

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

  renderizarTabla();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', inicializarHistorial);
} else {
  inicializarHistorial();
}