// Datos simulados temporales (Mock Data) basados en el Seeder SQL y SRS v2.1.
// Cuando se conecte el backend, este archivo dejará de usarse en los servicios.

export const SEDES_PRUEBA = [
  { id_sede: 1, nombre_sede: 'Sede 26', cuota_fija_operativa: 700000 },
  { id_sede: 2, nombre_sede: 'Sede 27', cuota_fija_operativa: 910000 }
];

export const CAJAS_PRUEBA = [
  { id_caja: 1, id_sede: 1, nombre_caja: 'Caja Principal 26' },
  { id_caja: 2, id_sede: 2, nombre_caja: 'Caja 4' },
  { id_caja: 3, id_sede: 2, nombre_caja: 'Caja 6' },
  { id_caja: 4, id_sede: 2, nombre_caja: 'Caja 7' }
];

export const USUARIOS_PRUEBA = [
  {
    id_usuario: 1,
    nombre_completo: 'Santiago (Dueño/Admin)',
    nombre_usuario: 'santiago_admin',
    contrasena_prueba: '123456',
    id_rol: 1,
    rol: 'Administrador',
    id_sede: 1,
    nombre_sede: 'Sede 26',
    usuario_activo: true
  },
  {
    id_usuario: 2,
    nombre_completo: 'Yiver (Contadora)',
    nombre_usuario: 'yiver_conta',
    contrasena_prueba: '123456',
    id_rol: 2,
    rol: 'Contadora',
    id_sede: 1,
    nombre_sede: 'Sede 26',
    usuario_activo: true
  },
  {
    id_usuario: 3,
    nombre_completo: 'Yessan (Cajero)',
    nombre_usuario: 'yessan_caja',
    contrasena_prueba: '123456',
    id_rol: 3,
    rol: 'Cajero',
    id_sede: 1,
    nombre_sede: 'Sede 26',
    usuario_activo: true
  },
  {
    id_usuario: 4,
    nombre_completo: 'Dayanna Lozano',
    nombre_usuario: 'dayanna_caja',
    contrasena_prueba: '123456',
    id_rol: 3,
    rol: 'Cajero',
    id_sede: 2,
    nombre_sede: 'Sede 27',
    usuario_activo: true
  }
];