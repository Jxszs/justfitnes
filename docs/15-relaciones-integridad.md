# 15 - Relaciones e integridad referencial

## Cardinalidades principales

| Origen             | Relación | Destino                          | Cardinalidad | Obligatoria                    |
| ------------------ | -------- | -------------------------------- | -----------: | ------------------------------ |
| users              | 1-1      | user_profiles                    |       1:0..1 | no                             |
| users              | 1-1      | user_preferences                 |       1:0..1 | no                             |
| users              | 1-N      | exercises                        |       1:0..N | sí (owner)                     |
| exercises          | 1-N      | exercise_variants                |       1:0..N | no                             |
| exercises          | N-N      | muscle_groups                    |          N:N | no (via pivote)                |
| exercises          | N-N      | equipment                        |          N:N | no (via pivote)                |
| users              | 1-N      | routines                         |       1:0..N | sí                             |
| routines           | 1-N      | routine_versions                 |       1:0..N | sí                             |
| routine_versions   | 1-N      | session_templates                |       1:0..N | sí                             |
| session_templates  | 1-N      | template_exercises               |       1:0..N | sí                             |
| template_exercises | 1-N      | template_sets                    |       1:0..N | no                             |
| routines           | 1-N      | training_periods                 |       1:0..N | sí                             |
| training_periods   | 1-N      | training_goals                   |       1:0..N | no                             |
| training_periods   | 1-N      | weekly_plans                     |       1:0..N | no                             |
| weekly_plans       | 1-N      | scheduled_sessions               |       1:0..N | sí                             |
| training_periods   | 1-N      | scheduled_sessions               |       1:0..N | sí                             |
| session_templates  | 1-N      | scheduled_sessions               |       1:0..N | no                             |
| scheduled_sessions | 1-0..1   | attendance_records               |       1:0..1 | no                             |
| scheduled_sessions | 1-N      | workout_sessions                 |       1:0..N | no (normalmente 0..1 efectiva) |
| workout_sessions   | 1-N      | workout_exercises                |       1:0..N | no                             |
| workout_exercises  | 1-N      | workout_sets                     |       1:0..N | no                             |
| workout_sessions   | 1-N      | workout_revisions                |       1:0..N | no                             |
| attendance_records | 1-0..1   | attendance_recoveries (original) |       1:0..1 | no                             |

## Claves foráneas y reglas

| Tabla origen          | Columna                       | Tabla destino         | ON DELETE | ON UPDATE | Justificación                                                |
| --------------------- | ----------------------------- | --------------------- | --------- | --------- | ------------------------------------------------------------ |
| user_profiles         | user_id                       | users.id              | CASCADE   | RESTRICT  | Perfil depende de cuenta.                                    |
| user_preferences      | user_id                       | users.id              | CASCADE   | RESTRICT  | Preferencias dependen de cuenta.                             |
| exercises             | user_id                       | users.id              | RESTRICT  | RESTRICT  | No borrar usuario con historial sin proceso.                 |
| exercise_variants     | exercise_id                   | exercises.id          | CASCADE   | RESTRICT  | Variante no existe sin ejercicio.                            |
| exercise_variants     | user_id                       | users.id              | RESTRICT  | RESTRICT  | Ownership explícito.                                         |
| exercise_muscle_group | exercise_id                   | exercises.id          | CASCADE   | RESTRICT  | Pivote.                                                      |
| exercise_muscle_group | muscle_group_id               | muscle_groups.id      | RESTRICT  | RESTRICT  | No romper catálogo.                                          |
| exercise_equipment    | exercise_id                   | exercises.id          | CASCADE   | RESTRICT  | Pivote.                                                      |
| exercise_equipment    | equipment_id                  | equipment.id          | RESTRICT  | RESTRICT  | Catálogo.                                                    |
| routines              | user_id                       | users.id              | RESTRICT  | RESTRICT  | Historial propietario.                                       |
| routines              | training_split_id             | training_splits.id    | SET NULL  | RESTRICT  | Split opcional.                                              |
| routine_versions      | routine_id                    | routines.id           | RESTRICT  | RESTRICT  | No perder versiones.                                         |
| routine_versions      | source_version_id             | routine_versions.id   | SET NULL  | RESTRICT  | Trazabilidad opcional.                                       |
| session_templates     | routine_version_id            | routine_versions.id   | RESTRICT  | RESTRICT  | Versionado histórico.                                        |
| template_exercises    | session_template_id           | session_templates.id  | CASCADE   | RESTRICT  | Solo dentro de versión/plantilla.                            |
| template_exercises    | exercise_id                   | exercises.id          | RESTRICT  | RESTRICT  | No borrar ejercicio usado en plantilla; archivar.            |
| template_sets         | template_exercise_id          | template_exercises.id | CASCADE   | RESTRICT  | Detalle de plantilla.                                        |
| training_periods      | routine_id                    | routines.id           | RESTRICT  | RESTRICT  | Historial de planificación.                                  |
| training_periods      | routine_version_id            | routine_versions.id   | RESTRICT  | RESTRICT  | Congela versión usada.                                       |
| weekly_plans          | training_period_id            | training_periods.id   | RESTRICT  | RESTRICT  | Planificación histórica.                                     |
| scheduled_sessions    | weekly_plan_id                | weekly_plans.id       | RESTRICT  | RESTRICT  | Agenda histórica.                                            |
| scheduled_sessions    | session_template_id           | session_templates.id  | SET NULL  | RESTRICT  | Plantilla puede archivarse; sesión conserva snapshot mínimo. |
| scheduled_sessions    | moved_from_session_id         | scheduled_sessions.id | SET NULL  | RESTRICT  | Trazabilidad opcional.                                       |
| workout_sessions      | scheduled_session_id          | scheduled_sessions.id | SET NULL  | RESTRICT  | Permite workout libre.                                       |
| workout_sessions      | session_template_id           | session_templates.id  | SET NULL  | RESTRICT  | No dependencia destructiva.                                  |
| workout_exercises     | workout_session_id            | workout_sessions.id   | CASCADE   | RESTRICT  | Hijos de sesión (soft-delete a nivel sesión).                |
| workout_exercises     | exercise_id                   | exercises.id          | RESTRICT  | RESTRICT  | **No borrar ejercicio con historial**.                       |
| workout_exercises     | original_exercise_id          | exercises.id          | SET NULL  | RESTRICT  | Sustitución conserva referencia si existe.                   |
| workout_exercises     | template_exercise_id          | template_exercises.id | SET NULL  | RESTRICT  | Plantilla puede evolucionar.                                 |
| workout_sets          | workout_exercise_id           | workout_exercises.id  | CASCADE   | RESTRICT  | Hijos de ejercicio realizado.                                |
| attendance_records    | scheduled_session_id          | scheduled_sessions.id | SET NULL  | RESTRICT  | Permite registro manual excepcional.                         |
| attendance_records    | workout_session_id            | workout_sessions.id   | SET NULL  | RESTRICT  | Asistencia sin detalle posible.                              |
| attendance_recoveries | original_attendance_record_id | attendance_records.id | RESTRICT  | RESTRICT  | No perder falta original.                                    |
| attendance_recoveries | recovery_attendance_record_id | attendance_records.id | SET NULL  | RESTRICT  | Vínculo opcional.                                            |
| attendance_recoveries | recovery_workout_session_id   | workout_sessions.id   | SET NULL  | RESTRICT  | Puede haber recuperación manual.                             |
| workout_revisions     | workout_session_id            | workout_sessions.id   | RESTRICT  | RESTRICT  | Auditoría no huérfana.                                       |
| workout_revisions     | changed_by_user_id            | users.id              | RESTRICT  | RESTRICT  | Autoría.                                                     |
| reschedule_events     | source_scheduled_session_id   | scheduled_sessions.id | SET NULL  | RESTRICT  | Evento histórico.                                            |
| reschedule_events     | target_scheduled_session_id   | scheduled_sessions.id | SET NULL  | RESTRICT  | Evento histórico.                                            |

## Reglas anti-cascada destructiva

- No usar `CASCADE` desde `users` hacia datos de entrenamiento/rutinas/historial.
- No usar `CASCADE` desde `exercises` hacia `workout_exercises` o `template_exercises`.
- No usar `CASCADE` desde `session_templates` hacia `workout_sessions/workout_exercises`.
- `CASCADE` permitido solo en detalles internos sin valor histórico independiente (`template_sets`, `exercise_muscle_group`, pivotes) o hijos estrictos de borrador estructural.

## Integridad por aplicación (además de FK)

- Validar que todos los IDs relacionados pertenecen al mismo `user_id`.
- Validar que `scheduled_session.user_id == training_period.user_id == weekly_plan.user_id`.
- Validar que no existan dos rutinas principales activas por usuario.
- Validar que una serie completada tenga `completed_at` y datos mínimos según `tracking_mode`.
- Validar que `attendance_recovered` conserve referencia a ausencia original.
- Validar transiciones de estado según `docs/09-estados-y-transiciones.md`.

## Restricciones únicas recomendadas

- `user_profiles.user_id` único.
- `user_preferences.user_id` único.
- `exercises (user_id, normalized_name)` único donde `deleted_at IS NULL` (lógica app; índice parcial si motor lo soporta).
- `routine_versions (routine_id, version_number)` único.
- `session_templates (routine_version_id, order_index)` único.
- `template_exercises (session_template_id, order_index)` único.
- `template_sets (template_exercise_id, set_number)` único.
- `weekly_plans (user_id, week_start_date, training_period_id)` único.
- `scheduled_sessions (user_id, scheduled_date, order_index)` único para slots activos.
- `attendance_records (scheduled_session_id)` único cuando se use 1 registro vigente por cita.
- `attendance_recoveries (original_attendance_record_id)` único.
- `workout_* .client_operation_id` único por usuario para idempotencia.
