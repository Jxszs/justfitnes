# 10 - Seguridad y permisos

## Principio

Toda información personal y de entrenamiento pertenece al titular (`owner_user_id`). La seguridad se diseña por defecto: sin acceso salvo propiedad explícita o autorización futura revocable.

## Autenticación (estado actual)

- Se mantiene la autenticación existente del starter kit (Laravel Fortify).
- JF-003 no modifica rutas, guards, providers ni configuración de auth.
- La autorización de dominio se añadirá en capas posteriores (Policies/Gates/Form Requests) sin reemplazar Fortify.

## Modelo de autorización

### Propiedad

- Cada registro de dominio MVP tiene dueño directo (`user_id`) o dueño heredado por relación padre.
- Toda consulta debe filtrar por titular en la capa de consulta/acción, no solo en UI.
- Los IDs recibidos por URL/request no son confiables sin verificación de propiedad.

### Policies (futuro de implementación)

Políticas previstas por agregado:

| Policy                 | Recurso                                       | Regla base                                      |
| ---------------------- | --------------------------------------------- | ----------------------------------------------- |
| `ExercisePolicy`       | Exercise                                      | Solo owner puede ver/editar/archivar/restaurar. |
| `RoutinePolicy`        | Routine / RoutineVersion                      | Solo owner.                                     |
| `TrainingPeriodPolicy` | TrainingPeriod / ScheduledSession             | Solo owner.                                     |
| `WorkoutSessionPolicy` | WorkoutSession / WorkoutExercise / WorkoutSet | Solo owner.                                     |
| `AttendancePolicy`     | AttendanceRecord                              | Solo owner.                                     |
| `ProfilePolicy`        | Perfil/preferencias                           | Solo el propio usuario.                         |

Regla: controllers delegan autorización (`authorize`, `can`, middleware/policies) y nunca confían en datos del cliente.

### Validación de relaciones

Toda acción debe validar coherencia de pertenencia:

- `ScheduledSession` pertenece al `TrainingPeriod` y al usuario autenticado.
- `WorkoutSession` (si referencia agenda) pertenece a una `ScheduledSession` del mismo usuario.
- `WorkoutExercise`/`WorkoutSet` pertenecen al `WorkoutSession` del usuario.
- `TemplateExercise` referencia un `Exercise` permitido para ese usuario.
- No permitir "cross-tenant binding" (IDs válidos de otro usuario).

## Protección de rutas y UI

- Rutas de aplicación bajo autenticación (`auth`) y verificación cuando aplique (mantener comportamiento actual del starter).
- Acciones sensibles de cuenta ya protegidas por Fortify/password confirmation según starter.
- Endpoints futuros de dominio: `auth` + autorización por policy + validación de ownership.
- Inertia: no exponer props de otros usuarios; serializar solo lo necesario.

## Aislamiento de datos

- Consultas por defecto con scope por usuario.
- Tests de autorización con mínimo dos usuarios (A03/A14).
- Índices futuros por `user_id` + campos de consulta (JF-004).
- Logs/errores sin volcar datos sensibles innecesarios.

## Roles futuros (no implementar en JF-003)

### Coaching (D12)

- Cuenta única puede actuar como deportista y entrenador.
- Relación coach-atleta explícita, con consentimiento del titular.
- Acceso revocable, auditado y limitado al alcance otorgado.
- El coach puede **proponer** correcciones/cambios; el titular aprueba o rechaza (D07).
- Revocar acceso no elimina historial del atleta.

### Administration

- Rol futuro separado para operación/soporte.
- Acceso mínimo necesario y auditable.
- Sin acceso a datos privados por defecto; solo políticas explícitas.

## Amenazas y controles

| Riesgo                     | Control                                                          |
| -------------------------- | ---------------------------------------------------------------- |
| IDOR (acceso por ID ajeno) | Policies + scopes por owner + tests de acceso cruzado.           |
| Masassignment              | Form Requests/DTOs + `$fillable`/`$guarded` coherente (JF-004+). |
| Pérdida de trazabilidad    | Revisiones append-only para correcciones (D07).                  |
| Conflictos de sync         | IDs estables, idempotencia, versionado de registro (D10).        |
| Fuga de datos en cliente   | Props mínimas, paginación, filtros server-side.                  |
| Acceso coaching indebido   | Consentimiento explícito, revocación, alcance por vínculo.       |

## Privacidad

- Datos de salud/rendimiento tratados como sensibles.
- No registrar motivos personales de falta (D05.4).
- Exportación/borrado/retención: decisión futura, pero el modelo debe permitirlo.

## Decisiones pendientes

- Matriz fina de permisos coach (solo lectura / planificar / proponer correcciones).
- Política de retención para papelera y revisiones (D07).
- Requisitos legales/locales de privacidad al publicar producto.
