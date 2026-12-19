# RF-04, RF-05 y RF-06: Vehículos de uso público

**Rama:** practicante
**Estado:** En progreso

## 1. Qué piden los requerimientos

- RF-04: el Supervisor puede habilitar o deshabilitar un vehículo para uso público.
- RF-05: el usuario solo ve y solicita los vehículos autorizados para uso público.
- RF-06: "Solicitar Vehículo" muestra únicamente los vehículos de uso público.

## 2. Estado antes del cambio

La tabla `vehicles` no tenía ningún campo de uso público. "Solicitar Vehículo"
mostraba todos los vehículos que no estuvieran en mantención o fuera de servicio.

## 3. Cambios realizados

1. Migración nueva: agrega la columna `is_public` (booleana) a `vehicles`.
   Valor por defecto: verdadero, para que los vehículos existentes sigan
   disponibles hasta que el supervisor decida lo contrario.
2. `app/Models/Vehicle.php`: `is_public` agregado a `$fillable` y a `casts()`.
3. `VehicleRequestController@create`: los usuarios que no son supervisor solo
   reciben vehículos con `is_public = true`.
4. `VehicleRequestController@store`: si el vehículo no es público y el usuario
   no es supervisor, responde 403. Es la validación real en el backend, porque
   ocultar el vehículo en pantalla no basta.
5. (pendiente) Interruptor en el formulario de vehículos para que el supervisor
   active o desactive el uso público.

## 4. Cómo probarlo

1. Marcar un vehículo como no público.
2. Como usuario común, abrir "Solicitar Vehículo": el vehículo no debe aparecer.
3. Como supervisor, el vehículo sí aparece.
4. Marcarlo como público: el usuario común vuelve a verlo.

## 5. Resultado de las pruebas

| Prueba | Resultado |
|---|---|
| Vehículo no público, usuario común | ✔ No aparece |
| Vehículo no público, supervisor | ✔ Aparece |
| Vehículo público, usuario común | (pendiente) |

## 6. Para quien reciba estos cambios

Ejecutar `php artisan migrate` para crear la columna `is_public`.

## 7. Pendientes y dudas

- Confirmar si los vehículos existentes deben quedar públicos por defecto.
- Confirmar si el supervisor debe ver todos los vehículos al solicitar.
- El acceso de los usuarios al módulo depende de `users.authorized_modules`;
  consultar si la "asignación" del Panel de Vehículos usa ese campo.