# 14 - Diccionario de datos (MVP)

> Diseño lógico. Tipos MySQL/SQLite son recomendación para migraciones futuras. No se crean migraciones en JF-004.

## Convenciones

- `PK`: primary key. `FK`: foreign key. `UQ`: unique. `IDX`: index.
- Todas las tablas de dominio JustFit incluyen `ulid CHAR(26)` único (salvo pivotes puras donde no aporta).
- `user_id` referencia `users.id` (BIGINT) del starter kit.

## Identity

### `user_profiles`

- **Módulo:** Identity. **Propósito:** datos de perfil deportivo. **Propietario:** user. **Etapa:** MVP.

| Columna               | Tipo lógico  | SQLite  | MySQL           | Null | Default | Clave/Índice | Descripción    |
| --------------------- | ------------ | ------- | --------------- | ---- | ------- | ------------ | -------------- |
| id                    | bigint       | INTEGER | BIGINT UNSIGNED | no   | AI      | PK           | PK interna     |
| ulid                  | char(26)     | TEXT    | CHAR(26)        | no   | app     | UQ           | ID estable     |
| user_id               | bigint       | INTEGER | BIGINT UNSIGNED | no   | -       | FK,UQ        | Dueño          |
| display_name          | string(100)  | TEXT    | VARCHAR(100)    | sí   | null    | -            | Nombre visible |
| birth_year            | smallint     | INTEGER | SMALLINT        | sí   | null    | -            | Año nacimiento |
| sex                   | enum         | TEXT    | VARCHAR(20)     | sí   | null    | -            | Opcional       |
| height_cm             | decimal(5,2) | NUMERIC | DECIMAL(5,2)    | sí   | null    | -            | Altura         |
| bio                   | text         | TEXT    | TEXT            | sí   | null    | -            | Nota breve     |
| created_at/updated_at | datetime     | TEXT    | TIMESTAMP       | no   | now     | -            | Auditoría      |

### `user_preferences`

- **Módulo:** Identity. **Propósito:** preferencias operativas. **Propietario:** user. **Etapa:** MVP.

| Columna               | Tipo lógico | SQLite  | MySQL           | Null | Default | Clave/Índice | Descripción     |
| --------------------- | ----------- | ------- | --------------- | ---- | ------- | ------------ | --------------- |
| id                    | bigint      | INTEGER | BIGINT UNSIGNED | no   | AI      | PK           | PK              |
| ulid                  | char(26)    | TEXT    | CHAR(26)        | no   | app     | UQ           | ID estable      |
| user_id               | bigint      | INTEGER | BIGINT UNSIGNED | no   | -       | FK,UQ        | Dueño           |
| timezone              | string(64)  | TEXT    | VARCHAR(64)     | no   | UTC     | -            | IANA timezone   |
| locale                | string(10)  | TEXT    | VARCHAR(10)     | no   | es      | -            | Idioma          |
| week_starts_on        | tinyint     | INTEGER | TINYINT         | no   | 1       | -            | 1=lunes ISO     |
| weight_unit           | enum        | TEXT    | VARCHAR(10)     | no   | kg      | -            | kg/lb           |
| distance_unit         | enum        | TEXT    | VARCHAR(10)     | no   | km      | -            | km/mi           |
| body_weight_unit      | enum        | TEXT    | VARCHAR(10)     | no   | kg      | -            | kg/lb           |
| show_seconds          | bool        | INTEGER | TINYINT(1)      | no   | 1       | -            | Mostrar tiempos |
| created_at/updated_at | datetime    | TEXT    | TIMESTAMP       | no   | now     | -            | Auditoría       |

## ExerciseCatalog

### `exercises`

- **Módulo:** ExerciseCatalog. **Propósito:** ejercicio propiedad del usuario. **Etapa:** MVP.

| Columna               | Tipo lógico | SQLite  | MySQL           | Null | Default     | Clave/Índice  | Descripción                               |
| --------------------- | ----------- | ------- | --------------- | ---- | ----------- | ------------- | ----------------------------------------- |
| id                    | bigint      | INTEGER | BIGINT UNSIGNED | no   | AI          | PK            | PK                                        |
| ulid                  | char(26)    | TEXT    | CHAR(26)        | no   | app         | UQ            | ID estable                                |
| user_id               | bigint      | INTEGER | BIGINT UNSIGNED | no   | -           | FK,IDX        | Dueño                                     |
| name                  | string(120) | TEXT    | VARCHAR(120)    | no   | -           | IDX           | Nombre                                    |
| normalized_name       | string(140) | TEXT    | VARCHAR(140)    | no   | -           | UQ(user+name) | Búsqueda/duplicados                       |
| type                  | enum        | TEXT    | VARCHAR(30)     | no   | strength    | IDX           | strength/cardio/mobility/timed            |
| tracking_mode         | enum        | TEXT    | VARCHAR(30)     | no   | weight_reps | -             | weight_reps/reps/time/distance/bodyweight |
| default_weight_unit   | enum        | TEXT    | VARCHAR(10)     | sí   | null        | -             | kg/lb                                     |
| supports_weight       | bool        | INTEGER | TINYINT(1)      | no   | 1           | -             | Usa carga                                 |
| supports_reps         | bool        | INTEGER | TINYINT(1)      | no   | 1           | -             | Usa reps                                  |
| supports_duration     | bool        | INTEGER | TINYINT(1)      | no   | 0           | -             | Usa tiempo                                |
| supports_distance     | bool        | INTEGER | TINYINT(1)      | no   | 0           | -             | Usa distancia                             |
| is_unilateral         | bool        | INTEGER | TINYINT(1)      | no   | 0           | -             | Unilateral                                |
| is_bodyweight         | bool        | INTEGER | TINYINT(1)      | no   | 0           | -             | Peso corporal                             |
| notes                 | text        | TEXT    | TEXT            | sí   | null        | -             | Notas                                     |
| is_archived           | bool        | INTEGER | TINYINT(1)      | no   | 0           | IDX           | Archivado lógico                          |
| deleted_at            | datetime    | TEXT    | TIMESTAMP       | sí   | null        | IDX           | Soft delete                               |
| created_at/updated_at | datetime    | TEXT    | TIMESTAMP       | no   | now         | IDX updated   | Auditoría/sync                            |

### `exercise_variants`

| Columna                          | Tipo        | SQLite/MySQL               | Null  | Clave             | Descripción                      |
| -------------------------------- | ----------- | -------------------------- | ----- | ----------------- | -------------------------------- |
| id/ulid                          | PK/char26   | INTEGER/TEXT / BIGINT/CHAR | no    | PK,UQ             | Identidad                        |
| exercise_id                      | FK          | INTEGER/BIGINT             | no    | FK,IDX            | Ejercicio padre                  |
| user_id                          | FK          | INTEGER/BIGINT             | no    | FK,IDX            | Owner redundante para integridad |
| name                             | string(120) | TEXT/VARCHAR               | no    | UQ(exercise+name) | Variante (mancuerna, barra)      |
| notes                            | text        | TEXT                       | sí    | -                 | Notas                            |
| created_at/updated_at/deleted_at | datetime    | TEXT/TIMESTAMP             | según | IDX               | Auditoría                        |

### `muscle_groups`

Catálogo base (global sembrable). MVP sin personalización por usuario.

| Columna               | Tipo       | MySQL       | Null | Clave | Descripción        |
| --------------------- | ---------- | ----------- | ---- | ----- | ------------------ |
| id                    | bigint     | BIGINT      | no   | PK    | PK                 |
| slug                  | string(80) | VARCHAR(80) | no   | UQ    | clave estable      |
| name                  | string(80) | VARCHAR(80) | no   | -     | Nombre             |
| parent_id             | bigint     | BIGINT      | sí   | FK    | Jerarquía opcional |
| created_at/updated_at | datetime   | TIMESTAMP   | no   | -     | Auditoría          |

### `exercise_muscle_group` (pivote)

| Columna               | Tipo     | Null | Clave      | Descripción       |
| --------------------- | -------- | ---- | ---------- | ----------------- |
| exercise_id           | FK       | no   | PK comp/FK | Ejercicio         |
| muscle_group_id       | FK       | no   | PK comp/FK | Grupo muscular    |
| role                  | enum     | no   | PK comp    | primary/secondary |
| created_at/updated_at | datetime | no   | -          | Auditoría         |

### `equipment` y `exercise_equipment`

- `equipment`: `id`, `slug` UQ, `name`, timestamps.
- `exercise_equipment`: `exercise_id`, `equipment_id`, timestamps, PK compuesta.

## WorkoutPlans

### `training_splits`

| Columna                | Tipo lógico | Null  | Clave    | Descripción          |
| ---------------------- | ----------- | ----- | -------- | -------------------- |
| id/ulid/user_id        | ids         | no    | PK/UQ/FK | Identidad y dueño    |
| name                   | string(100) | no    | IDX      | Ej. PPL, Upper/Lower |
| split_type             | enum        | no    | IDX      | fixed/cyclic/custom  |
| days_per_cycle         | tinyint     | sí    | -        | Días del ciclo       |
| description            | text        | sí    | -        | Nota                 |
| is_archived/deleted_at | bool/date   | sí/no | IDX      | Archivo              |
| timestamps             | datetime    | no    | -        | Auditoría            |

### `routines`

| Columna                  | Tipo lógico | Null | Clave    | Descripción                           |
| ------------------------ | ----------- | ---- | -------- | ------------------------------------- |
| id/ulid/user_id          | ids         | no   | PK/UQ/FK | Identidad                             |
| training_split_id        | FK          | sí   | FK       | División base                         |
| name                     | string(120) | no   | IDX      | Nombre                                |
| goal                     | string(120) | sí   | -        | Objetivo general                      |
| status                   | enum        | no   | IDX      | draft/active/scheduled/archived/ended |
| is_main                  | bool        | no   | IDX      | Marcador rápido                       |
| starts_on/ends_on        | date        | sí   | IDX      | Vigencia                              |
| activated_at/archived_at | datetime    | sí   | -        | Eventos                               |
| deleted_at               | datetime    | sí   | IDX      | Soft delete                           |
| timestamps               | datetime    | no   | -        | Auditoría                             |

Restricción lógica: máximo una rutina `is_main=true` activa por `user_id`.

### `routine_versions`

| Columna                    | Tipo lógico | Null  | Clave                         | Descripción                            |
| -------------------------- | ----------- | ----- | ----------------------------- | -------------------------------------- |
| id/ulid/routine_id/user_id | ids         | no    | PK/UQ/FK                      | Identidad                              |
| version_number             | int         | no    | UQ(routine_id,version_number) | Versión incremental                    |
| status                     | enum        | no    | IDX                           | draft/published/historical/discarded   |
| source_version_id          | FK self     | sí    | FK                            | Restaurada desde                       |
| published_at               | datetime    | sí    | IDX                           | Publicación                            |
| change_scope               | enum        | sí    | -                             | day/week/rest_plan (origen del cambio) |
| notes                      | text        | sí    | -                             | Nota de versión                        |
| created_by_user_id         | FK users    | no    | FK                            | Autor                                  |
| timestamps/deleted_at      | datetime    | según | -                             | Auditoría                              |

### `session_templates`

| Columna                            | Tipo lógico | Null  | Clave             | Descripción    |
| ---------------------------------- | ----------- | ----- | ----------------- | -------------- |
| id/ulid/routine_version_id/user_id | ids         | no    | PK/UQ/FK          | Identidad      |
| name                               | string(120) | no    | -                 | Push A, Pull B |
| slug                               | string(140) | sí    | IDX               | clave interna  |
| order_index                        | smallint    | no    | UQ(version,order) | Orden          |
| day_label                          | string(30)  | sí    | -                 | Lunes/Día 1    |
| estimated_duration_min             | smallint    | sí    | -                 | Estimación     |
| notes                              | text        | sí    | -                 | Notas          |
| is_archived                        | bool        | no    | IDX               | Archivo        |
| timestamps/deleted_at              | datetime    | según | -                 | Auditoría      |

### `template_exercises`

| Columna                                         | Tipo lógico  | Null  | Clave              | Descripción                    |
| ----------------------------------------------- | ------------ | ----- | ------------------ | ------------------------------ |
| id/ulid/session_template_id/user_id/exercise_id | ids          | no    | PK/UQ/FK           | Identidad                      |
| exercise_variant_id                             | FK           | sí    | FK                 | Variante                       |
| order_index                                     | smallint     | no    | UQ(template,order) | Orden                          |
| block_type                                      | enum         | no    | -                  | warmup/main/accessory/cooldown |
| target_sets_count                               | smallint     | sí    | -                  | Resumen                        |
| target_reps_min/max                             | smallint     | sí    | -                  | Rango reps                     |
| target_weight_value                             | decimal(8,3) | sí    | -                  | Carga objetivo                 |
| target_weight_unit                              | enum         | sí    | -                  | kg/lb                          |
| target_duration_seconds                         | int          | sí    | -                  | Tiempo objetivo                |
| rest_seconds                                    | smallint     | sí    | -                  | Descanso                       |
| notes                                           | text         | sí    | -                  | Notas                          |
| is_optional                                     | bool         | no    | -                  | Opcional                       |
| timestamps/deleted_at                           | datetime     | según | -                  | Auditoría                      |

### `template_sets`

| Columna                              | Tipo lógico  | Null | Clave                            | Descripción                      |
| ------------------------------------ | ------------ | ---- | -------------------------------- | -------------------------------- |
| id/ulid/template_exercise_id/user_id | ids          | no   | PK/UQ/FK                         | Identidad                        |
| set_number                           | smallint     | no   | UQ(template_exercise,set_number) | Orden serie                      |
| set_type                             | enum         | no   | -                                | warmup/work/dropset/failure/time |
| target_reps_min/max                  | smallint     | sí   | -                                | Reps                             |
| target_weight_value                  | decimal(8,3) | sí   | -                                | Carga                            |
| target_weight_unit                   | enum         | sí   | -                                | kg/lb                            |
| target_duration_seconds              | int          | sí   | -                                | Tiempo                           |
| target_rpe                           | decimal(3,1) | sí   | -                                | RPE objetivo (futuro)            |
| is_completed_by_default              | bool         | no   | default false                    | Siempre false en precarga        |
| notes                                | text         | sí   | -                                | Nota                             |
| timestamps                           | datetime     | no   | -                                | Auditoría                        |

### `training_periods`

| Columna                                       | Tipo lógico | Null  | Clave    | Descripción                        |
| --------------------------------------------- | ----------- | ----- | -------- | ---------------------------------- |
| id/ulid/user_id/routine_id/routine_version_id | ids         | no/sí | PK/UQ/FK | Identidad                          |
| name                                          | string(120) | sí    | -        | Mes 1, Q1                          |
| planning_mode                                 | enum        | no    | IDX      | weekly_fixed/hybrid/cycle          |
| status                                        | enum        | no    | IDX      | planned/active/completed/cancelled |
| starts_on/ends_on                             | date        | no/sí | IDX      | Vigencia                           |
| auto_activate                                 | bool        | no    | -        | Activación automática              |
| requires_confirmation                         | bool        | no    | -        | Confirmación manual                |
| activated_at                                  | datetime    | sí    | -        | Activación                         |
| is_main                                       | bool        | no    | IDX      | Principal                          |
| notes                                         | text        | sí    | -        | Nota                               |
| timestamps/deleted_at                         | datetime    | según | -        | Auditoría                          |

### `training_goals`

| Columna                            | Tipo lógico   | Null | Clave    | Descripción                                 |
| ---------------------------------- | ------------- | ---- | -------- | ------------------------------------------- |
| id/ulid/training_period_id/user_id | ids           | no   | PK/UQ/FK | Identidad                                   |
| goal_type                          | enum          | no   | IDX      | strength/hypertrophy/endurance/habit/custom |
| title                              | string(120)   | no   | -        | Objetivo                                    |
| description                        | text          | sí   | -        | Detalle                                     |
| target_metric                      | string(50)    | sí   | -        | peso/reps/sesiones                          |
| target_value                       | decimal(10,3) | sí   | -        | Valor                                       |
| target_unit                        | string(20)    | sí   | -        | Unidad                                      |
| status                             | enum          | no   | IDX      | active/achieved/cancelled                   |
| timestamps                         | datetime      | no   | -        | Auditoría                                   |

## Scheduling

### `weekly_plans`

| Columna                            | Tipo lógico | Null  | Clave                           | Descripción                                        |
| ---------------------------------- | ----------- | ----- | ------------------------------- | -------------------------------------------------- |
| id/ulid/user_id/training_period_id | ids         | no    | PK/UQ/FK                        | Identidad                                          |
| week_start_date                    | date        | no    | UQ(user,week_start_date,period) | Inicio semana                                      |
| week_end_date                      | date        | no    | IDX                             | Fin semana                                         |
| week_kind                          | enum        | no    | IDX                             | habitual/adapted                                   |
| adaptation_reason                  | string(50)  | sí    | -                               | voluntary_reduction/division_change/mixed_routines |
| is_locked                          | bool        | no    | -                               | Bloqueo opcional                                   |
| notes                              | text        | sí    | -                               | Nota                                               |
| timestamps/deleted_at              | datetime    | según | -                               | Auditoría                                          |

### `scheduled_sessions`

| Columna                                                                                  | Tipo lógico | Null  | Clave    | Descripción                                                          |
| ---------------------------------------------------------------------------------------- | ----------- | ----- | -------- | -------------------------------------------------------------------- |
| id/ulid/user_id/training_period_id/weekly_plan_id/session_template_id/routine_version_id | ids         | no/sí | PK/UQ/FK | Identidad y origen                                                   |
| original_scheduled_date                                                                  | date        | no    | IDX      | Fecha plan original                                                  |
| scheduled_date                                                                           | date        | no    | IDX      | Fecha vigente                                                        |
| scheduled_time                                                                           | time        | sí    | -        | Hora opcional                                                        |
| order_index                                                                              | smallint    | no    | IDX      | Orden día                                                            |
| duration_estimate_min                                                                    | smallint    | sí    | -        | Duración                                                             |
| planning_status                                                                          | enum        | no    | IDX      | planned/rescheduled/completed/skipped/cancelled/pending_confirmation |
| session_kind                                                                             | enum        | no    | IDX      | planned/extra/recovery/free                                          |
| is_extraordinary                                                                         | bool        | no    | IDX      | Extra                                                                |
| is_recovery_slot                                                                         | bool        | no    | -        | Recuperación                                                         |
| source_type                                                                              | enum        | no    | -        | routine/manual/recovery/adelanto                                     |
| moved_from_session_id                                                                    | FK self     | sí    | FK       | Trazabilidad simple                                                  |
| notes                                                                                    | text        | sí    | -        | Nota                                                                 |
| completed_at                                                                             | datetime    | sí    | IDX      | Cierre planificación                                                 |
| timestamps/deleted_at                                                                    | datetime    | según | -        | Auditoría/sync                                                       |

Índice clave: `(user_id, scheduled_date, order_index)`.

### `schedule_exceptions`

| Columna                                             | Tipo lógico | Null  | Clave    | Descripción                                                                                              |
| --------------------------------------------------- | ----------- | ----- | -------- | -------------------------------------------------------------------------------------------------------- |
| id/ulid/user_id/scheduled_session_id/weekly_plan_id | ids         | no/sí | PK/UQ/FK | Identidad                                                                                                |
| exception_type                                      | enum        | no    | IDX      | move/swap/advance_as_extra/advance_and_free/voluntary_reduction/temporary_division_change/mixed_routines |
| effective_from_date                                 | date        | no    | IDX      | Inicio                                                                                                   |
| effective_to_date                                   | date        | sí    | -        | Fin                                                                                                      |
| metadata_json                                       | json        | sí    | -        | Detalle estructurado                                                                                     |
| created_by_user_id                                  | FK          | no    | FK       | Autor                                                                                                    |
| timestamps                                          | datetime    | no    | -        | Auditoría                                                                                                |

### `reschedule_events`

| Columna                     | Tipo lógico | Null | Clave    | Descripción                                                    |
| --------------------------- | ----------- | ---- | -------- | -------------------------------------------------------------- |
| id/ulid/user_id             | ids         | no   | PK/UQ/FK | Identidad                                                      |
| source_scheduled_session_id | FK          | sí   | FK       | Origen                                                         |
| target_scheduled_session_id | FK          | sí   | FK       | Destino                                                        |
| event_type                  | enum        | no   | IDX      | move_to_rest_day/swap/advance/convert_to_extra/manual_reassign |
| reason_code                 | string(50)  | sí   | -        | Código técnico                                                 |
| before_date/after_date      | date        | sí   | -        | Fechas                                                         |
| metadata_json               | json        | sí   | -        | Detalle                                                        |
| created_by_user_id          | FK          | no   | FK       | Actor                                                          |
| created_at                  | datetime    | no   | IDX      | Evento                                                         |

## Workouts

### `workout_sessions`

| Columna                                                                     | Tipo lógico | Null  | Clave                        | Descripción                                          |
| --------------------------------------------------------------------------- | ----------- | ----- | ---------------------------- | ---------------------------------------------------- |
| id/ulid/user_id/scheduled_session_id/routine_version_id/session_template_id | ids         | no/sí | PK/UQ/FK                     | Identidad/origen                                     |
| status                                                                      | enum        | no    | IDX                          | draft/in_progress/paused/completed/partial/discarded |
| execution_kind                                                              | enum        | no    | IDX                          | planned/extra/free/recovery                          |
| started_at                                                                  | datetime    | sí    | IDX                          | Inicio real                                          |
| paused_at                                                                   | datetime    | sí    | -                            | Pausa                                                |
| resumed_at                                                                  | datetime    | sí    | -                            | Reanudación                                          |
| finished_at                                                                 | datetime    | sí    | IDX                          | Fin                                                  |
| duration_seconds                                                            | int         | sí    | -                            | Duración                                             |
| local_timezone                                                              | string(64)  | no    | -                            | TZ local inicio                                      |
| started_on_local_date                                                       | date        | no    | IDX                          | Día local de inicio (D11)                            |
| perceived_effort                                                            | tinyint     | sí    | -                            | RPE sesión                                           |
| notes                                                                       | text        | sí    | -                            | Observaciones                                        |
| is_legacy_detail_missing                                                    | bool        | no    | default false                | Asistencia sin detalle                               |
| completion_declared_by_user                                                 | enum        | sí    | -                            | complete/partial/pending                             |
| sync_status                                                                 | enum        | no    | IDX                          | local_pending/synced/conflict/manual_review          |
| source_device_id                                                            | FK/ulid ref | sí    | IDX                          | Dispositivo origen                                   |
| client_operation_id                                                         | char(36/26) | sí    | UQ(user,client_operation_id) | Idempotencia                                         |
| last_synced_at                                                              | datetime    | sí    | -                            | Sync                                                 |
| version                                                                     | int         | no    | default 1                    | Control concurrencia                                 |
| deleted_at                                                                  | datetime    | sí    | IDX                          | Papelera                                             |
| purge_after_at                                                              | datetime    | sí    | IDX                          | Purga 30 días                                        |
| deleted_by_user_id                                                          | FK          | sí    | FK                           | Quién eliminó                                        |
| timestamps                                                                  | datetime    | no    | -                            | Auditoría                                            |

### `workout_exercises`

| Columna                                                             | Tipo lógico | Null  | Clave             | Descripción           |
| ------------------------------------------------------------------- | ----------- | ----- | ----------------- | --------------------- |
| id/ulid/user_id/workout_session_id/exercise_id/template_exercise_id | ids         | no/sí | PK/UQ/FK          | Identidad             |
| exercise_variant_id                                                 | FK          | sí    | FK                | Variante ejecutada    |
| original_exercise_id                                                | FK          | sí    | FK                | Ejercicio previsto    |
| name_snapshot                                                       | string(120) | no    | -                 | Snapshot nombre       |
| order_index                                                         | smallint    | no    | UQ(session,order) | Orden                 |
| block_type                                                          | enum        | no    | -                 | warmup/main/accessory |
| is_extra                                                            | bool        | no    | IDX               | Ejercicio adicional   |
| is_substitution                                                     | bool        | no    | IDX               | Sustitución temporal  |
| substitution_reason                                                 | string(120) | sí    | -                 | Motivo breve          |
| notes                                                               | text        | sí    | -                 | Notas                 |
| sync_status/client_operation_id/version                             | sync        | según | IDX/UQ            | Sync                  |
| timestamps/deleted_at                                               | datetime    | según | -                 | Auditoría             |

### `workout_sets`

| Columna                             | Tipo lógico  | Null  | Clave                        | Descripción                                          |
| ----------------------------------- | ------------ | ----- | ---------------------------- | ---------------------------------------------------- |
| id/ulid/user_id/workout_exercise_id | ids          | no    | PK/UQ/FK                     | Identidad                                            |
| set_number                          | smallint     | no    | UQ(exercise,set_number)      | Número                                               |
| set_type                            | enum         | no    | IDX                          | warmup/work/dropset/failure/time/bodyweight/assisted |
| planned_reps_min/max                | smallint     | sí    | -                            | Snapshot objetivo                                    |
| actual_reps                         | smallint     | sí    | -                            | Reps reales                                          |
| planned_weight_value                | decimal(8,3) | sí    | -                            | Objetivo                                             |
| actual_weight_value                 | decimal(8,3) | sí    | -                            | Carga real                                           |
| weight_unit                         | enum         | sí    | -                            | kg/lb                                                |
| load_type                           | enum         | sí    | -                            | external/bodyweight/assisted                         |
| is_unilateral                       | bool         | no    | default false                | Unilateral                                           |
| side                                | enum         | sí    | -                            | left/right/both                                      |
| load_scope                          | enum         | sí    | -                            | per_dumbbell/total                                   |
| duration_seconds                    | int          | sí    | -                            | Tiempo                                               |
| rest_seconds_actual                 | smallint     | sí    | -                            | Descanso                                             |
| rpe                                 | decimal(3,1) | sí    | -                            | RPE                                                  |
| is_completed                        | bool         | no    | default false                | Confirmada                                           |
| completed_at                        | datetime     | sí    | IDX                          | Marca temporal                                       |
| is_extra                            | bool         | no    | IDX                          | Serie adicional                                      |
| is_precopied                        | bool         | no    | default false                | Vino de precarga UI                                  |
| notes                               | text         | sí    | -                            | Nota                                                 |
| sync_status                         | enum         | no    | IDX                          | Sync                                                 |
| client_operation_id                 | char(36/26)  | sí    | UQ(user,client_operation_id) | Idempotencia                                         |
| version                             | int          | no    | default 1                    | Concurrencia                                         |
| timestamps/deleted_at               | datetime     | según | -                            | Auditoría                                            |

## Attendance

### `attendance_records`

| Columna                                                 | Tipo lógico | Null  | Clave         | Descripción                                                     |
| ------------------------------------------------------- | ----------- | ----- | ------------- | --------------------------------------------------------------- |
| id/ulid/user_id/scheduled_session_id/workout_session_id | ids         | no/sí | PK/UQ/FK      | Identidad                                                       |
| attendance_status                                       | enum        | no    | IDX           | pending_confirmation/present/absent/present_no_detail/recovered |
| source                                                  | enum        | no    | -             | manual/system/user_confirmation                                 |
| recorded_for_date                                       | date        | no    | IDX           | Fecha planificada asociada                                      |
| recorded_at                                             | datetime    | sí    | -             | Cuándo se registró                                              |
| confirmed_at                                            | datetime    | sí    | -             | Confirmación                                                    |
| absence_confirmed                                       | bool        | no    | default false | Ausencia confirmada                                             |
| has_detail                                              | bool        | no    | default false | Tiene workout detallado                                         |
| notes                                                   | text        | sí    | -             | Nota                                                            |
| sync_status/client_operation_id/version                 | sync        | según | IDX/UQ        | Sync                                                            |
| timestamps/deleted_at                                   | datetime    | según | -             | Auditoría                                                       |

### `attendance_recoveries`

| Columna                       | Tipo lógico | Null | Clave    | Descripción                                  |
| ----------------------------- | ----------- | ---- | -------- | -------------------------------------------- |
| id/ulid/user_id               | ids         | no   | PK/UQ/FK | Identidad                                    |
| original_attendance_record_id | FK          | no   | FK,UQ    | Falta original                               |
| recovery_attendance_record_id | FK          | sí   | FK       | Asistencia recuperadora                      |
| recovery_workout_session_id   | FK          | sí   | FK       | Workout que recupera                         |
| recovered_on_date             | date        | no   | IDX      | Fecha recuperación                           |
| strategy                      | enum        | no   | -        | reschedule/retrospective_link/extra_recovery |
| notes                         | text        | sí   | -        | Nota                                         |
| timestamps                    | datetime    | no   | -        | Auditoría                                    |

## History / Sync

### `workout_revisions`

| Columna                            | Tipo lógico | Null | Clave    | Descripción                                             |
| ---------------------------------- | ----------- | ---- | -------- | ------------------------------------------------------- |
| id/ulid/user_id/workout_session_id | ids         | no   | PK/UQ/FK | Identidad                                               |
| entity_type                        | string(50)  | no   | IDX      | workout_session/workout_exercise/workout_set/attendance |
| entity_id                          | bigint      | no   | IDX      | ID afectado                                             |
| action                             | enum        | no   | IDX      | create/update/delete/restore/merge_conflict             |
| reason                             | string(255) | sí   | -        | Motivo                                                  |
| before_json                        | json        | sí   | -        | Antes                                                   |
| after_json                         | json        | sí   | -        | Después                                                 |
| changed_by_user_id                 | FK          | no   | FK       | Actor                                                   |
| source                             | enum        | no   | -        | web/mobile/sync/manual                                  |
| created_at                         | datetime    | no   | IDX      | Inmutable                                               |

### `sync_operations` (futuro cercano)

Registra operaciones idempotentes por entidad/dispositivo. Campos: `id, ulid, user_id, device_id, entity_type, entity_ulid, operation_type, client_operation_id UQ, payload_json, status, conflict_reason, occurred_at, processed_at, timestamps`.

### `device_registrations` (futuro cercano)

Campos: `id, ulid, user_id, device_name, platform, app_version, last_seen_at, is_active, timestamps`.
