# JF-025 · MVP de entrenador

## Invitaciones

Cada cuenta tiene un ID de JustFit que puede compartir desde Coaching. El entrenador usa ese ID para invitar a una cuenta existente. Si la persona todavía no tiene cuenta, puede reservar la invitación por correo y compartirle el enlace de registro. Tras registrarse y verificar ese correo, el deportista verá la invitación dentro de JustFit. La invitación vence en siete días.

El deportista decide si acepta o rechaza y qué permisos otorga. La misma cuenta puede invitar a sus deportistas y aceptar vínculos con sus propios entrenadores. Cada vínculo tiene permisos propios.

## Permisos y propuestas

| Permiso    | Qué habilita                                                                                                                                                    |
| ---------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Calendario | Consultar citas de la semana seleccionada.                                                                                                                      |
| Historial  | Consultar sesiones finalizadas, ejercicios y series confirmadas de la cuenta vinculada.                                                                         |
| Propuestas | Compartir una copia de una rutina propia. Con el permiso de calendario, también proponer el traslado de una cita pendiente a otro día libre de la misma semana. |

El entrenador consulta el historial en modo lectura. Las consultas de coaching excluyen la papelera, las notas personales y las preferencias deportivas. El acceso queda condicionado al vínculo activo y a sus permisos en el servidor. Véase la [guía de autorización de Laravel](https://laravel.com/docs/13.x/authorization).

- El deportista puede aprobar o rechazar cada propuesta. La rutina se comparte con los objetivos que tenía al enviarse. Al aprobarla, recibe un borrador propio y se incorporan los ejercicios y variantes necesarios a su catálogo. Si hay una coincidencia incompatible en el catálogo, se solicita resolverla antes de aprobar.
- El cambio de agenda se aplica únicamente si la revisión de la semana coincide y el destino sigue libre. La reprogramación la ejecutan las mismas reglas que en Calendario.
- El deportista puede cambiar los permisos. Cualquiera de las dos partes puede finalizar el vínculo. Esto cancela propuestas pendientes y corta el acceso en solicitudes posteriores. Las rutinas aprobadas y el historial siguen en la cuenta del deportista.

## Uso en local

Aplicar `php artisan migrate`, ejecutar `npm run build` y abrir Coaching en el menú. En local, Laravel puede registrar el enlace de verificación en el log si está configurado el transporte `log`. JF-022 mantiene pendiente la puesta en marcha del correo real para las cuentas que se registren en el hosting.
