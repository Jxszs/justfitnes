# 16 - Índices y rendimiento

> Índices propuestos para migraciones futuras. No crear índices ahora. No afirmar rendimiento sin medición.

## Principios

- Indexar por consultas reales del MVP.
- Priorizar `(user_id, ...)` en tablas multiusuario.
- Evitar duplicar índices cubiertos por unique/PK.
- Revisar con `EXPLAIN` al implementar en MySQL y SQLite.

## Índices propuestos

| Tabla                 | Índice                      | Columnas                                        | Tipo          | Consulta que beneficia          | Justificación          |
| --------------------- | --------------------------- | ----------------------------------------------- | ------------- | ------------------------------- | ---------------------- |
| user_profiles         | uq_user_profiles_user       | user_id                                         | UNIQUE        | cargar perfil                   | 1:1                    |
| user_preferences      | uq_user_preferences_user    | user_id                                         | UNIQUE        | preferencias por usuario        | 1:1                    |
| exercises             | idx_exercises_user_name     | (user_id, normalized_name)                      | UNIQUE lógico | buscar/validar duplicado        | catálogo personal      |
| exercises             | idx_exercises_user_archived | (user_id, is_archived)                          | INDEX         | listar activos                  | filtro común           |
| exercise_variants     | idx_ex_variants_exercise    | (exercise_id)                                   | INDEX         | listar variantes                | FK                     |
| training_splits       | idx_splits_user             | (user_id, is_archived)                          | INDEX         | listar splits                   | catálogo               |
| routines              | idx_routines_user_status    | (user_id, status)                               | INDEX         | rutina principal/activas        | dashboard/planificador |
| routines              | idx_routines_user_main      | (user_id, is_main)                              | INDEX         | rutina principal                | acceso rápido          |
| routine_versions      | uq_rv_routine_version       | (routine_id, version_number)                    | UNIQUE        | versionado                      | D03.2                  |
| routine_versions      | idx_rv_routine_status       | (routine_id, status)                            | INDEX         | versión publicada               | consulta actual        |
| session_templates     | uq_st_version_order         | (routine_version_id, order_index)               | UNIQUE        | orden plantilla                 | editor                 |
| template_exercises    | uq_te_template_order        | (session_template_id, order_index)              | UNIQUE        | orden ejercicios                | editor                 |
| template_exercises    | idx_te_exercise             | (exercise_id)                                   | INDEX         | impacto por ejercicio           | validación/uso         |
| template_sets         | uq_ts_exercise_set          | (template_exercise_id, set_number)              | UNIQUE        | series objetivo                 | editor                 |
| training_periods      | idx_tp_user_status_dates    | (user_id, status, starts_on)                    | INDEX         | período activo/futuro           | D02/D03                |
| weekly_plans          | uq_wp_user_week_period      | (user_id, week_start_date, training_period_id)  | UNIQUE        | evitar duplicado semana         | T07                    |
| weekly_plans          | idx_wp_user_dates           | (user_id, week_start_date)                      | INDEX         | calendario semanal              | agenda                 |
| scheduled_sessions    | idx_ss_user_date_order      | (user_id, scheduled_date, order_index)          | INDEX         | entrenamientos de hoy/semana    | dashboard/agenda       |
| scheduled_sessions    | idx_ss_week                 | (weekly_plan_id, scheduled_date)                | INDEX         | vista semanal                   | calendario             |
| scheduled_sessions    | idx_ss_status_date          | (user_id, planning_status, scheduled_date)      | INDEX         | pendientes                      | D05/T07                |
| scheduled_sessions    | idx_ss_template             | (session_template_id)                           | INDEX         | sesiones por plantilla          | replanificación        |
| schedule_exceptions   | idx_se_user_date            | (user_id, effective_from_date)                  | INDEX         | excepciones por fecha           | agenda                 |
| reschedule_events     | idx_re_user_created         | (user_id, created_at)                           | INDEX         | auditoría movimientos           | historial              |
| workout_sessions      | idx_ws_user_date            | (user_id, started_on_local_date)                | INDEX         | historial por fecha             | T10                    |
| workout_sessions      | idx_ws_user_status          | (user_id, status, started_at)                   | INDEX         | borradores/pausadas             | D06.4                  |
| workout_sessions      | idx_ws_scheduled            | (scheduled_session_id)                          | INDEX         | sesión por cita                 | vínculo agenda         |
| workout_sessions      | idx_ws_purge                | (purge_after_at)                                | INDEX         | papelera 30 días                | D07                    |
| workout_exercises     | idx_we_session_order        | (workout_session_id, order_index)               | INDEX         | render sesión                   | registro               |
| workout_exercises     | idx_we_exercise             | (user_id, exercise_id, created_at)              | INDEX         | última sesión comparable        | D08/T10                |
| workout_exercises     | idx_we_template             | (template_exercise_id)                          | INDEX         | comparables por plantilla       | precarga               |
| workout_sets          | idx_wset_exercise           | (workout_exercise_id, set_number)               | INDEX         | series de ejercicio             | registro               |
| workout_sets          | idx_wset_user_completed     | (user_id, completed_at)                         | INDEX         | métricas/recientes              | rendimiento futuro     |
| workout_sets          | uq_wset_client_op           | (user_id, client_operation_id)                  | UNIQUE        | idempotencia sync               | D10                    |
| attendance_records    | uq_ar_session               | (scheduled_session_id)                          | UNIQUE        | una asistencia vigente por cita | D05                    |
| attendance_records    | idx_ar_user_date            | (user_id, recorded_for_date)                    | INDEX         | calendario mensual/semanal      | dashboard              |
| attendance_records    | idx_ar_status               | (user_id, attendance_status, recorded_for_date) | INDEX         | pendientes confirmación         | D05.2                  |
| attendance_recoveries | uq_ar_original              | (original_attendance_record_id)                 | UNIQUE        | una recuperación por falta      | D05.5                  |
| workout_revisions     | idx_wr_session_created      | (workout_session_id, created_at)                | INDEX         | historial de revisión           | D07                    |
| workout_revisions     | idx_wr_entity               | (entity_type, entity_id)                        | INDEX         | auditoría por entidad           | corrección             |
| sync_operations       | uq_sync_client_op           | (user_id, client_operation_id)                  | UNIQUE        | idempotencia                    | D10                    |
| sync_operations       | idx_sync_status             | (user_id, status, occurred_at)                  | INDEX         | cola pendiente                  | sync                   |

## Consultas objetivo

- **Entrenamientos de hoy:** `scheduled_sessions` por `(user_id, scheduled_date)` + join estado/asistencia.
- **Último comparable:** `workout_exercises` por `(user_id, exercise_id)` + `workout_sessions.started_on_local_date` desc, filtrando plantilla/variante cuando corresponda.
- **Calendario mensual:** `scheduled_sessions`/`attendance_records` por rango de fechas de usuario.
- **Borradores pendientes:** `workout_sessions` por `(user_id, status in draft/in_progress/paused)`.
- **Papelera:** `workout_sessions` por `deleted_at not null` y `purge_after_at`.
