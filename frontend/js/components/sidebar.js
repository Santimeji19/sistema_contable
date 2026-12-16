import { cerrarSesion } from '../services/autenticacion_service.js';

const OPCIONES_SIDEBAR = [
  {
    id: 'inicio',
    texto: 'INICIO',
    href: './panel.html',
    icono: '<svg viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5v-6H9v6H4a1 1 0 01-1-1v-9.5z"/></svg>'
  },
  {
    id: 'cuadres_caja',
    texto: 'CUADRES CAJA',
    href: './cuadre_sede.html',
    icono: '<svg viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8M8 11h2M12 11h2M16 11h.01M8 15h2M12 15h2M16 15h.01"/></svg>'
  },
  {
    id: 'pagos_cxp',
    texto: 'PAGOS CXP',
    href: './cxp.html',
    icono: '<svg viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v9m0 0c-1.5 0-2.5-.7-2.5-1.8S10.5 8.5 12 8.5s2.5-.7 2.5-1.8S13.5 5 12 5M3 17h4l3 2h7a2 2 0 002-2v-1h-5l-2-1H3v2z"/></svg>'
  },
  {
    id: 'deudas_cxc',
    texto: 'DEUDAS CXC',
    href: './cartera_clientes.html',
    icono: '<svg viewBox="0 0 24 24"><rect x="3" y="5" width="14" height="12" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M10 9v4m-1.5-3h3m4.5 9l4-4-2-2-4 4v2h2z"/></svg>'
  },
  {
    id: 'gastos_nomina',
    texto: 'GASTOS/NÓMINA',
    href: './gastos_administrativos.html',
    icono: '<svg viewBox="0 0 24 24"><circle cx="9" cy="7" r="3"/><path stroke-linecap="round" stroke-linejoin="round" d="M3 19a6 6 0 0112 0M18 11v6m-1.5-4.5c0-.8.7-1.5 1.5-1.5s1.5.7 1.5 1.5-.7 1.5-1.5 1.5-1.5.7-1.5 1.5.7 1.5 1.5 1.5 1.5-.7 1.5-1.5"/></svg>'
  },
  {
    id: 'entre_sede',
    texto: 'ENTRE SEDE',
    href: './traslados.html',
    icono: '<svg viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 12a8 8 0 0113.66-5.66L20 8.5M20 4v4.5h-4.5M20 12a8 8 0 01-13.66 5.66L4 15.5M4 20v-4.5h4.5"/></svg>'
  },
  {
    id: 'administracion',
    texto: 'ADMINISTRACIÓN',
    href: './auditoria_reporte.html',
    icono: '<svg viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 20V5a1 1 0 011-1h6v16M11 9h8a1 1 0 011 1v10M2 20h20M7 8h1M7 12h1M7 16h1M15 13h1M15 17h1"/></svg>'
  }
];

export function inicializarSidebar(moduloActivo) {
  const contenedor = document.getElementById('sidebar-root');
  if (!contenedor) return;

  const itemsHtml = OPCIONES_SIDEBAR.map((item) => {
    const claseActivo = item.id === moduloActivo ? ' activo' : '';
    return `
      <li>
        <a href="${item.href}" class="sidebar-link${claseActivo}">
          ${item.icono}
          <span>${item.texto}</span>
        </a>
      </li>
    `;
  }).join('');

  contenedor.innerHTML = `
    <button type="button" id="btn-toggle-sidebar" class="btn-menu-movil" aria-label="Abrir menú">☰</button>
    <div id="sidebar-overlay" class="sidebar-overlay"></div>
    <aside id="sidebar-nav" class="sidebar-definitivo" aria-label="Menú principal">
      <div class="sidebar-marca">
        <img src="../../images/naranja_carro.png" alt="Carnes Rebarato">
      </div>
      <ul class="sidebar-lista">${itemsHtml}</ul>
      <div class="sidebar-footer">
        <button type="button" id="btn-sidebar-salir" class="sidebar-link sidebar-btn-salir">
          CERRAR SESIÓN
        </button>
      </div>
    </aside>
  `;

  const nav = document.getElementById('sidebar-nav');
  const overlay = document.getElementById('sidebar-overlay');
  const btnToggle = document.getElementById('btn-toggle-sidebar');

  const cerrarMenuMovil = () => {
    nav?.classList.remove('abierto');
    overlay?.classList.remove('visible');
  };

  btnToggle?.addEventListener('click', () => {
    nav?.classList.toggle('abierto');
    overlay?.classList.toggle('visible');
  });

  overlay?.addEventListener('click', cerrarMenuMovil);

  document.getElementById('btn-sidebar-salir')?.addEventListener('click', () => {
    cerrarSesion();
    window.location.href = '../auth/login.html';
  });
}