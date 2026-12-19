# RF-01: Control de acceso por rol y permisos

**Rama:** practicante
**Autora:** Barbara Yañez
**Fecha:** 2026-12-18
**Estado:** En progreso

## 1. Qué pide el requerimiento

Solo el Supervisor puede acceder a Gestión de Vehículos y Gestión de Solicitudes.
Los administradores y los usuarios comunes no deben entrar, ni escribiendo la URL
ni enviando peticiones HTTP directas.

## 2. Cómo funciona el acceso hoy

El acceso se controla con el middleware `CheckRole` (alias `role`), que compara
el campo `users.role` con los roles permitidos en cada ruta y responde 403
("Acceso denegado.") si no coincide.

Algunas acciones, como aprobar y rechazar solicitudes, además validan el rol
dentro del controlador.

## 3. Estado antes del cambio

| Ruta | Protección | Resultado |
|---|---|---|
| `/vehiculos*` y `papelera/vehiculos*` | `role:admin,supervisor` | El administrador podía entrar |
| `/requests/{id}/approve` y `/reject` | Solo validación en el controlador | Sin filtro en la ruta |
| `/gestion-solicitudes` | `role:supervisor` | Correcto |

## 4. Cambios realizados

Archivo modificado: `routes/web.php`

1. El grupo de rutas de vehículos (listado, creación, edición, papelera) pasó de
   `role:admin,supervisor` a `role:supervisor`.
2. Los conductores se separaron en un grupo propio que conserva
   `role:admin,supervisor`, porque el PDF lo deja "por definir".
3. Las rutas `requests/{id}/approve` y `requests/{id}/reject` se movieron al grupo
   `role:supervisor`. Antes solo las protegía el controlador; ahora también la ruta.
4. Menú lateral (`resources/views/layouts/sidebar.blade.php`): se verificó que
   Gestión de Vehículos, Gestión de Solicitudes, Conductores y Personas Externas
   ya se muestran solo al supervisor. No requirió cambios.

## 5. Cómo probarlo

1. Iniciar sesión como supervisor y abrir `/vehiculos`: debe abrir.
2. Iniciar sesión como administrador y abrir `/vehiculos`: debe mostrar "Acceso denegado".
3. Iniciar sesión como usuario común y abrir `/vehiculos`: debe mostrar "Acceso denegado".

## 6. Resultado de las pruebas
| Prueba | Resultado |
|---|---|
| Administrador en `/vehiculos` | ✔ "Acceso denegado" (403) |
| Administrador en `/papelera/vehiculos` | ✔ "Acceso denegado" (403) |
| Administrador en `/gestion-solicitudes` | ✔ "Acceso denegado" (403) |
| Usuario común en `/vehiculos`, `/papelera/vehiculos` y `/gestion-solicitudes` | ✔ "Acceso denegado" (403) |
| Supervisor en `/vehiculos` y `/gestion-solicitudes` | ✔ Entra normalmente |

## 7. Pendientes y dudas

- Confirmar si el Panel de Vehículos debe ocultarse al administrador.
- Confirmar si el historial de uso (`/historial-uso-vehiculos`) es solo del supervisor.
- La ruta `vehiculos/conductores/{id}/historial` no tiene filtro de rol.
- Conductores y Personas Externas: permisos "por definir" en el PDF.
- La ruta `maintenance/requests/{id}/accept` solo exige sesión iniciada; falta revisar si debe ser exclusiva del supervisor.
- Conductores: el menú los oculta al administrador, pero la ruta aún permite `admin,supervisor`.
- Panel de Vehículos: visible para todos los roles; las tarjetas enlazan a Gestión de Vehículos (403 para quien no es supervisor).