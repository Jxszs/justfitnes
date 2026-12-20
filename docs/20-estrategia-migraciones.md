# 20 - Estrategia de migraciones (futura)

> Documento de planificación. **No crear migraciones en JF-004.** No ejecutar comandos destructivos.

## Reglas

- Respetar tablas existentes del starter kit.
- Crear primero catálogos/identidad de dominio, luego planificación, luego ejecución/asistencia.
- Todas las migraciones de dominio deben ser reversibles cuando sea seguro.
- No usar `migrate:fresh` en entorno local con datos.
- Validar en SQLite y MySQL antes de aprobar cada lote.

## Orden propuesto

| Lote | Migración futura                                                                  | Depende de                                      | Notas                                                                                          |
| ---- | --------------------------------------------------------------------------------- | ----------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| 1    | `add_justfit_fields_to_users_or_profiles_table` (solo si se decide ampliar users) | users                                           | Preferir `user_profiles/user_preferences` separadas                                            |
| 1    | `create_user_profiles_table`                                                      | users                                           | 1:1                                                                                            |
| 1    | `create_user_preferences_table`                                                   | users                                           | 1:1                                                                                            |
| 2    | `create_muscle_groups_table`                                                      | -                                               | catálogo                                                                                       |
| 2    | `create_equipment_table`                                                          | -                                               | catálogo                                                                                       |
| 2    | `create_exercises_table`                                                          | users                                           | owner                                                                                          |
| 2    | `create_exercise_variants_table`                                                  | exercises                                       |                                                                                                |
| 2    | `create_exercise_muscle_group_table`                                              | exercises,muscle_groups                         | pivote                                                                                         |
| 2    | `create_exercise_equipment_table`                                                 | exercises,equipment                             | pivote                                                                                         |
| 3    | `create_training_splits_table`                                                    | users                                           | opcional                                                                                       |
| 3    | `create_routines_table`                                                           | users,training_splits                           |                                                                                                |
| 3    | `create_routine_versions_table`                                                   | routines,users                                  |                                                                                                |
| 3    | `create_session_templates_table`                                                  | routine_versions                                |                                                                                                |
| 3    | `create_template_exercises_table`                                                 | session_templates,exercises                     |                                                                                                |
| 3    | `create_template_sets_table`                                                      | template_exercises                              |                                                                                                |
| 4    | `create_training_periods_table`                                                   | routines,routine_versions                       |                                                                                                |
| 4    | `create_training_goals_table`                                                     | training_periods                                |                                                                                                |
| 4    | `create_weekly_plans_table`                                                       | training_periods                                |                                                                                                |
| 4    | `create_scheduled_sessions_table`                                                 | weekly_plans,training_periods,session_templates |                                                                                                |
| 4    | `create_schedule_exceptions_table`                                                | scheduled_sessions,weekly_plans                 |                                                                                                |
| 4    | `create_reschedule_events_table`                                                  | scheduled_sessions                              |                                                                                                |
| 5    | `create_workout_sessions_table`                                                   | users,scheduled_sessions                        |                                                                                                |
| 5    | `create_workout_exercises_table`                                                  | workout_sessions,exercises                      |                                                                                                |
| 5    | `create_workout_sets_table`                                                       | workout_exercises                               |                                                                                                |
| 6    | `create_attendance_records_table`                                                 | scheduled_sessions,workout_sessions             |                                                                                                |
| 6    | `create_attendance_recoveries_table`                                              | attendance_records,workout_sessions             | incluir constraints DB-005 (una recuperacion activa por ausencia y por ejecucion recuperadora) |
| 6b   | `create_scheduled_session_exercises_table`                                        | scheduled_sessions,template_exercises,exercises | DB-007 planificacion efectiva por sesion/scope                                                 |
| 7    | `create_workout_revisions_table`                                                  | workout_sessions,users                          |                                                                                                |
| 8    | `create_device_registrations_table`                                               | users                                           | sync futuro                                                                                    |
| 8    | `create_sync_operations_table`                                                    | users,device_registrations                      | sync futuro                                                                                    |

## Reglas de seguridad adicionales DB-001/003/005/008

- Para DB-001 (purga) usar transaccion: registrar revision `purge` -> borrar detalle -> borrar workout. Nunca borrar por cascade desde usuario.
- Para DB-003/DB-012/DB-012 no migrar cargas a FLOAT/DECIMAL; usar `*_weight_milli` INTEGER/BIGINT escalado x1000 + `*_weight_unit`. Parseo decimal textual, máx 3 decimales.
- Para DB-008 validar duplicados activos antes de crear indices unicos parciales/compuestos.
- Para DB-005 crear unicidades parciales/validacion transaccional para recuperaciones activas.

## DB-013 (purga definitiva)

- La purga de workout es transaccional y ordenada por FKs: resolver attendance_recoveries -> borrar workout_sets -> borrar workout_exercises -> borrar workout_revisions sensibles/payloads -> borrar/anular sync payloads sensibles -> borrar workout_sessions.
- `workout_revisions.workout_session_id` debe ser nullable con `ON DELETE SET NULL` solo como salvaguarda; la lógica de negocio elimina payload sensible antes.
- No conservar pesos/reps/notas/antes-después tras purga. Solo tombstone/auditoría mínima no personal si se justifica.
- Restauración solo antes de purga: limpia `deleted_at/purge_after_at/deleted_by_user_id` y recalcula indicadores.

## Estrategia de rollback

- Rollback por lote inverso.
- Pivotes antes de tablas padre.
- `sync_operations`/`workout_revisions` antes de `workout_sessions` solo si se acepta pérdida (no en prod).
- En producción: migraciones forward-only para datos sensibles.

## Datos semilla

- `muscle_groups` y `equipment`: seeders idempotentes.
- No seed de datos personales.
- Factories solo para pruebas.

## Checklist previa a implementar JF-004 físico

- [ ] Aprobación de Jesús al modelo.
- [ ] Confirmar convención de enums (string/DB CHECK/app).
- [ ] Confirmar estrategia de unicidad con soft-delete.
- [ ] Confirmar política de retención 30 días.
- [ ] Definir pruebas Pest para integridad y ownership.

## Notas DB-011 (sync)

- `sync_operations` requiere `UNIQUE(user_id, client_operation_id)` para idempotencia.
- Conflictos por borrado/restauracion se resuelven por ultima intencion explicita + auditoria (`workout_revisions`/`sync_operations`).
