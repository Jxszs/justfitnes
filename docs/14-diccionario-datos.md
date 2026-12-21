# 14 - Diccionario de datos (MVP)

> Diseño lógico JF-004.1 (corregido). Tipos MySQL/SQLite son recomendación para migraciones futuras. No se crean migraciones en esta etapa.

## Convenciones

- Cada columna se documenta en una fila independiente (DB-002).
- `PK`: primary key. `FK`: foreign key. `UQ`: unique. `IDX`: índice.
- Tablas de dominio usan `id` BIGINT interno y `ulid` CHAR(26) único estable (excepto pivotes globales sin sync).
- `user_id` referencia `users.id` (BIGINT).
- Cargas de entrenamiento: enteros escalados (`*_weight_milli`, factor 1000, INTEGER/BIGINT) + unidad (`*_weight_unit`). No `FLOAT` ni `DECIMAL/NUMERIC` como representación principal de cargas en SQLite (DB-003, DB-012).
- Timestamps en UTC. Soft delete con `deleted_at` cuando aplica.
- Restricciones compuestas se indican explícitamente en notas/integridad; no se marcan columnas individuales como UNIQUE si solo participan en UNIQUE compuesta.

## Resumen de tablas

| Tabla                         | Módulo          | Estado          | Propósito                                                                                                       | Propietario |
| ----------------------------- | --------------- | --------------- | --------------------------------------------------------------------------------------------------------------- | ----------- |
| `users`                       | Identity        | existente       | Cuenta autenticación/titular.                                                                                   | sistema     |
| `password_reset_tokens`       | Identity        | existente       | Tokens reset password.                                                                                          | sistema     |
| `sessions`                    | Identity        | existente       | Sesión web auth (NO entrenamiento).                                                                             | sistema     |
| `passkeys`                    | Identity        | existente       | Passkeys WebAuthn.                                                                                              | user        |
| `user_profiles`               | Identity        | MVP             | Perfil deportivo.                                                                                               | user        |
| `user_preferences`            | Identity        | MVP             | Preferencias de uso.                                                                                            | user        |
| `exercises`                   | ExerciseCatalog | MVP             | Ejercicio personalizado.                                                                                        | user        |
| `exercise_variants`           | ExerciseCatalog | MVP             | Variante de ejercicio.                                                                                          | user        |
| `muscle_groups`               | ExerciseCatalog | MVP             | Catálogo grupos musculares.                                                                                     | global      |
| `exercise_muscle_group`       | ExerciseCatalog | MVP             | Pivote ejercicio-músculo.                                                                                       | heredado    |
| `equipment`                   | ExerciseCatalog | MVP             | Catálogo equipamiento.                                                                                          | global      |
| `exercise_equipment`          | ExerciseCatalog | MVP             | Pivote ejercicio-equipamiento.                                                                                  | heredado    |
| `training_splits`             | WorkoutPlans    | MVP             | Split/división.                                                                                                 | user        |
| `routines`                    | WorkoutPlans    | MVP             | Rutina contenedora.                                                                                             | user        |
| `routine_versions`            | WorkoutPlans    | MVP             | Versión inmutable de rutina.                                                                                    | user        |
| `session_templates`           | WorkoutPlans    | MVP             | Plantilla de sesión.                                                                                            | user        |
| `template_exercises`          | WorkoutPlans    | MVP             | Ejercicio planificado.                                                                                          | user        |
| `template_sets`               | WorkoutPlans    | MVP             | Serie objetivo.                                                                                                 | user        |
| `training_periods`            | WorkoutPlans    | MVP             | Período de aplicación.                                                                                          | user        |
| `training_goals`              | WorkoutPlans    | MVP             | Objetivo de período.                                                                                            | user        |
| `weekly_plans`                | Scheduling      | MVP             | Semana planificada.                                                                                             | user        |
| `scheduled_sessions`          | Scheduling      | MVP             | Sesión programada.                                                                                              | user        |
| `scheduled_session_exercises` | Scheduling      | MVP (necesaria) | Snapshot/override de ejercicios por sesión programada; soporta cambios solo día/semana/resto antes de ejecutar. | user        |
| `schedule_exceptions`         | Scheduling      | MVP             | Excepción de planificación.                                                                                     | user        |
| `reschedule_events`           | Scheduling      | MVP             | Evento de reprogramación.                                                                                       | user        |
| `workout_sessions`            | Workouts        | MVP             | Entrenamiento real/borrador.                                                                                    | user        |
| `workout_exercises`           | Workouts        | MVP             | Ejercicio ejecutado dentro de workout.                                                                          | user        |
| `workout_sets`                | Workouts        | MVP             | Serie ejecutada/planificada en ejecución.                                                                       | user        |
| `attendance_records`          | Attendance      | MVP             | Registro de asistencia/ausencia por sesión programada.                                                          | user        |
| `attendance_recoveries`       | Attendance      | MVP             | Vincula ausencia original con recuperación.                                                                     | user        |
| `workout_revisions`           | History         | MVP             | Auditoría append-only de cambios de entrenamientos.                                                             | user        |
| `sync_operations`             | Sync            | futuro cercano  | Cola/registro idempotente de operaciones sync.                                                                  | user        |
| `device_registrations`        | Sync            | futuro cercano  | Dispositivos registrados para sync.                                                                             | user        |

## `users`

- **Módulo:** Identity
- **Estado:** existente
- **Propósito:** Cuenta autenticación/titular.
- **Propietario:** sistema
- **Relaciones:** 1:1 profiles/preferences; 1:N dominio.
- **Reglas de eliminación:** No borrado físico desde dominio.
- **Reglas de integridad:** PK BIGINT; email único.

| Columna           | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción        | Ejemplo ficticio    |
| ----------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | ------- | --- | --- | ------ | ------ | ------------------ | ------------------ | ------------------- |
| id                | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI      | Sí  |     |        |        |                    | PK                 | 1                   |
| name              | string      | TEXT               | VARCHAR(255)      |                255 | no       |         |     |     |        |        |                    | Nombre             | Jesús               |
| email             | string      | TEXT               | VARCHAR(255)      |                255 | no       |         |     |     | Sí     | Sí     |                    | Email único        | jesus@example.com   |
| email_verified_at | datetime    | TEXT               | TIMESTAMP         |                    | yes      | NULL    |     |     |        |        |                    | Verificación email | NULL                |
| password          | string      | TEXT               | VARCHAR(255)      |                255 | no       |         |     |     |        |        |                    | Hash password      | $2y$...             |
| remember_token    | string      | TEXT               | VARCHAR(100)      |                100 | yes      | NULL    |     |     |        |        |                    | Remember token     | NULL                |
| created_at        | datetime    | TEXT               | TIMESTAMP         |                    | yes      | NULL    |     |     |        |        |                    | Creación           | 2026-12-19 10:00:00 |
| updated_at        | datetime    | TEXT               | TIMESTAMP         |                    | yes      | NULL    |     |     |        |        |                    | Actualización      | 2026-12-19 10:00:00 |

## `password_reset_tokens`

- **Módulo:** Identity
- **Estado:** existente
- **Propósito:** Tokens reset password.
- **Propietario:** sistema
- **Relaciones:** Lógico por email.
- **Reglas de eliminación:** Se elimina por uso/expiración.
- **Reglas de integridad:** PK email.

| Columna    | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción | Ejemplo ficticio    |
| ---------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | ------- | --- | --- | ------ | ------ | ------------------ | ----------- | ------------------- |
| email      | string      | TEXT               | VARCHAR(255)      |                255 | no       |         | Sí  |     |        |        |                    | Email       | jesus@example.com   |
| token      | string      | TEXT               | VARCHAR(255)      |                255 | no       |         |     |     |        |        |                    | Token       | hash...             |
| created_at | datetime    | TEXT               | TIMESTAMP         |                    | yes      | NULL    |     |     |        |        |                    | Creación    | 2026-12-19 10:00:00 |

## `sessions`

- **Módulo:** Identity
- **Estado:** existente
- **Propósito:** Sesión web auth (NO entrenamiento).
- **Propietario:** sistema
- **Relaciones:** user_id -> users.id nullable.
- **Reglas de eliminación:** Expira/logout.
- **Reglas de integridad:** No confundir con sesiones de entrenamiento.

| Columna       | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción           | Ejemplo ficticio |
| ------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | ------- | --- | --- | ------ | ------ | ------------------ | --------------------- | ---------------- |
| id            | string      | TEXT               | VARCHAR(255)      |                255 | no       |         | Sí  |     |        |        |                    | ID sesión navegador   | sessabc          |
| user_id       | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL    |     | Sí  |        | Sí     | users.id           | Usuario               | 1                |
| ip_address    | string      | TEXT               | VARCHAR(45)       |                 45 | yes      | NULL    |     |     |        |        |                    | IP                    | 127.0.0.1        |
| user_agent    | text        | TEXT               | TEXT              |                    | yes      | NULL    |     |     |        |        |                    | User agent            | Mozilla/5.0      |
| payload       | longtext    | TEXT               | LONGTEXT          |                    | no       |         |     |     |        |        |                    | Payload               | ...              |
| last_activity | integer     | INTEGER            | INTEGER           |                    | no       |         |     |     |        | Sí     |                    | Última actividad unix | 1760000000       |

## `passkeys`

- **Módulo:** Identity
- **Estado:** existente
- **Propósito:** Passkeys WebAuthn.
- **Propietario:** user
- **Relaciones:** N:1 users.
- **Reglas de eliminación:** Cascade por cuenta (starter).
- **Reglas de integridad:** credential_id único.

| Columna       | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción     | Ejemplo ficticio    |
| ------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | ------- | --- | --- | ------ | ------ | ------------------ | --------------- | ------------------- |
| id            | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI      | Sí  |     |        |        |                    | PK              | 1                   |
| user_id       | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |         |     | Sí  |        | Sí     | users.id           | Usuario         | 1                   |
| name          | string      | TEXT               | VARCHAR(255)      |                255 | no       |         |     |     |        |        |                    | Nombre          | Laptop              |
| credential_id | string      | TEXT               | VARCHAR(255)      |                255 | no       |         |     |     | Sí     |        |                    | Credential ID   | cred_123            |
| credential    | json        | TEXT               | JSON              |                    | no       |         |     |     |        |        |                    | Credential JSON | {"id":"..."}        |
| last_used_at  | datetime    | TEXT               | TIMESTAMP         |                    | yes      | NULL    |     |     |        |        |                    | Último uso      | NULL                |
| created_at    | datetime    | TEXT               | TIMESTAMP         |                    | yes      | NULL    |     |     |        |        |                    | Creación        | 2026-12-19 10:00:00 |
| updated_at    | datetime    | TEXT               | TIMESTAMP         |                    | yes      | NULL    |     |     |        |        |                    | Actualización   | 2026-12-19 10:00:00 |

## `user_profiles`

- **Módulo:** Identity
- **Estado:** MVP
- **Propósito:** Perfil deportivo.
- **Propietario:** user
- **Relaciones:** 1:1 users.
- **Reglas de eliminación:** Borrado controlado con cuenta.
- **Reglas de integridad:** user_id único.

| Columna      | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción                         | Ejemplo ficticio           |
| ------------ | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------ | ----------------------------------- | -------------------------- |
| id           | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                    | PK interna                          | 101                        |
| ulid         | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                    | Identificador estable para sync/API | 01J9Z8ULIDEXAMPLE000000    |
| user_id      | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id           | Usuario propietario (tenant)        | 1                          |
| display_name | string      | TEXT               | VARCHAR(100)      |                100 | yes      | NULL                  |     |     |        |        |                    | Nombre visible                      | Jesús                      |
| birth_year   | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                    | Año nacimiento                      | 1995                       |
| sex          | string      | TEXT               | VARCHAR(20)       |                 20 | yes      | NULL                  |     |     |        |        |                    | Sexo opcional                       | male                       |
| height_cm    | decimal     | NUMERIC            | DECIMAL(5,2)      |                5,2 | yes      | NULL                  |     |     |        |        |                    | Altura cm                           | 175.00                     |
| bio          | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                    | Bio                                 | Entreno fuerza             |
| created_at   | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha creación UTC                  | 2026-12-19 10:00:00.000000 |
| updated_at   | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha actualización UTC             | 2026-12-19 10:00:00.000000 |

## `user_preferences`

- **Módulo:** Identity
- **Estado:** MVP
- **Propósito:** Preferencias de uso.
- **Propietario:** user
- **Relaciones:** 1:1 users.
- **Reglas de eliminación:** Borrado controlado con cuenta.
- **Reglas de integridad:** user_id único.

| Columna                    | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción                         | Ejemplo ficticio           |
| -------------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------ | ----------------------------------- | -------------------------- |
| id                         | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                    | PK interna                          | 101                        |
| ulid                       | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                    | Identificador estable para sync/API | 01J9Z8ULIDEXAMPLE000000    |
| user_id                    | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id           | Usuario propietario (tenant)        | 1                          |
| timezone                   | string      | TEXT               | VARCHAR(64)       |                 64 | no       | UTC                   |     |     |        |        |                    | Zona horaria IANA                   | America/Santiago           |
| locale                     | string      | TEXT               | VARCHAR(10)       |                 10 | no       | es                    |     |     |        |        |                    | Locale                              | es                         |
| week_starts_on             | tinyint     | INTEGER            | TINYINT           |                    | no       | 1                     |     |     |        |        |                    | Inicio semana (1=lunes)             | 1                          |
| preferred_weight_unit      | string      | TEXT               | VARCHAR(10)       |                 10 | no       | kg                    |     |     |        |        |                    | Unidad preferida visual             | kg                         |
| preferred_distance_unit    | string      | TEXT               | VARCHAR(10)       |                 10 | no       | km                    |     |     |        |        |                    | Unidad distancia                    | km                         |
| preferred_body_weight_unit | string      | TEXT               | VARCHAR(10)       |                 10 | no       | kg                    |     |     |        |        |                    | Unidad peso corporal                | kg                         |
| show_seconds               | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 1                     |     |     |        |        |                    | Mostrar segundos                    | 1                          |
| created_at                 | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha creación UTC                  | 2026-12-19 10:00:00.000000 |
| updated_at                 | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha actualización UTC             | 2026-12-19 10:00:00.000000 |

## `exercises`

- **Módulo:** ExerciseCatalog
- **Estado:** MVP
- **Propósito:** Ejercicio personalizado.
- **Propietario:** user
- **Relaciones:** 1:N variants/template_exercises/workout_exercises.
- **Reglas de eliminación:** Soft delete; no físico si historial.
- **Reglas de integridad:** Unicidad activos por (user_id,normalized_name) con índice parcial/validación app (DB-008).

| Columna             | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción                         | Ejemplo ficticio           |
| ------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------ | ----------------------------------- | -------------------------- |
| id                  | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                    | PK interna                          | 101                        |
| ulid                | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                    | Identificador estable para sync/API | 01J9Z8ULIDEXAMPLE000000    |
| user_id             | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id           | Usuario propietario (tenant)        | 1                          |
| name                | string      | TEXT               | VARCHAR(120)      |                120 | no       |                       |     |     |        | Sí     |                    | Nombre                              | Press banca                |
| normalized_name     | string      | TEXT               | VARCHAR(140)      |                140 | no       |                       |     |     |        | Sí     |                    | Nombre normalizado                  | press banca                |
| type                | string      | TEXT               | VARCHAR(30)       |                 30 | no       | strength              |     |     |        | Sí     |                    | strength/cardio/mobility/timed      | strength                   |
| tracking_mode       | string      | TEXT               | VARCHAR(30)       |                 30 | no       | weight_reps           |     |     |        |        |                    | modo de registro                    | weight_reps                |
| default_weight_unit | string      | TEXT               | VARCHAR(10)       |                 10 | yes      | NULL                  |     |     |        |        |                    | Unidad sugerida                     | kg                         |
| supports_weight     | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 1                     |     |     |        |        |                    | Admite carga                        | 1                          |
| supports_reps       | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 1                     |     |     |        |        |                    | Admite reps                         | 1                          |
| supports_duration   | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                    | Admite duración                     | 0                          |
| supports_distance   | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                    | Admite distancia                    | 0                          |
| is_unilateral       | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                    | Unilateral                          | 0                          |
| is_bodyweight       | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                    | Peso corporal                       | 0                          |
| notes               | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                    | Notas                               | Barra olímpica             |
| is_archived         | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        | Sí     |                    | Archivado                           | 0                          |
| created_at          | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha creación UTC                  | 2026-12-19 10:00:00.000000 |
| updated_at          | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha actualización UTC             | 2026-12-19 10:00:00.000000 |
| deleted_at          | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                    | Borrado lógico/papelera             | NULL                       |

## `exercise_variants`

- **Módulo:** ExerciseCatalog
- **Estado:** MVP
- **Propósito:** Variante de ejercicio.
- **Propietario:** user
- **Relaciones:** N:1 exercises.
- **Reglas de eliminación:** Soft delete.
- **Reglas de integridad:** Unicidad por ejercicio+normalized_name activo.

| Columna         | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción                         | Ejemplo ficticio           |
| --------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------ | ----------------------------------- | -------------------------- |
| id              | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                    | PK interna                          | 101                        |
| ulid            | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                    | Identificador estable para sync/API | 01J9Z8ULIDEXAMPLE000000    |
| user_id         | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id           | Usuario propietario (tenant)        | 1                          |
| exercise_id     | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | exercises.id       | Ejercicio padre                     | 10                         |
| name            | string      | TEXT               | VARCHAR(120)      |                120 | no       |                       |     |     |        |        |                    | Nombre variante                     | Mancuernas                 |
| normalized_name | string      | TEXT               | VARCHAR(140)      |                140 | no       |                       |     |     |        |        |                    | Normalizado                         | mancuernas                 |
| notes           | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                    | Notas                               | NULL                       |
| created_at      | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha creación UTC                  | 2026-12-19 10:00:00.000000 |
| updated_at      | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha actualización UTC             | 2026-12-19 10:00:00.000000 |
| deleted_at      | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                    | Borrado lógico/papelera             | NULL                       |

## `muscle_groups`

- **Módulo:** ExerciseCatalog
- **Estado:** MVP
- **Propósito:** Catálogo grupos musculares.
- **Propietario:** global
- **Relaciones:** N:N exercises.
- **Reglas de eliminación:** No borrar si referenciado.
- **Reglas de integridad:** slug único.

| Columna    | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default           | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción   | Ejemplo ficticio    |
| ---------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | ----------------- | --- | --- | ------ | ------ | ------------------ | ------------- | ------------------- |
| id         | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                | Sí  |     |        |        |                    | PK            | 1                   |
| slug       | string      | TEXT               | VARCHAR(80)       |                 80 | no       |                   |     |     | Sí     |        |                    | Slug          | chest               |
| name       | string      | TEXT               | VARCHAR(80)       |                 80 | no       |                   |     |     |        |        |                    | Nombre        | Pecho               |
| parent_id  | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL              |     | Sí  |        | Sí     | muscle_groups.id   | Padre         | NULL                |
| created_at | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP |     |     |        |        |                    | Creación      | 2026-12-19 10:00:00 |
| updated_at | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP |     |     |        |        |                    | Actualización | 2026-12-19 10:00:00 |

## `exercise_muscle_group`

- **Módulo:** ExerciseCatalog
- **Estado:** MVP
- **Propósito:** Pivote ejercicio-músculo.
- **Propietario:** heredado
- **Relaciones:** FK exercises/muscle_groups.
- **Reglas de eliminación:** CASCADE al borrar ejercicio; RESTRICT grupo.
- **Reglas de integridad:** PK compuesta (exercise_id,muscle_group_id,role).

| Columna         | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default           | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción       | Ejemplo ficticio    |
| --------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | ----------------- | --- | --- | ------ | ------ | ------------------ | ----------------- | ------------------- |
| exercise_id     | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                   | Sí  | Sí  |        | Sí     | exercises.id       | Ejercicio         | 10                  |
| muscle_group_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                   | Sí  | Sí  |        | Sí     | muscle_groups.id   | Grupo muscular    | 1                   |
| role            | string      | TEXT               | VARCHAR(20)       |                 20 | no       | primary           | Sí  |     |        |        |                    | primary/secondary | primary             |
| created_at      | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP |     |     |        |        |                    | Creación          | 2026-12-19 10:00:00 |
| updated_at      | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP |     |     |        |        |                    | Actualización     | 2026-12-19 10:00:00 |

## `equipment`

- **Módulo:** ExerciseCatalog
- **Estado:** MVP
- **Propósito:** Catálogo equipamiento.
- **Propietario:** global
- **Relaciones:** N:N exercises.
- **Reglas de eliminación:** No borrar si referenciado.
- **Reglas de integridad:** slug único.

| Columna    | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción   | Ejemplo ficticio    |
| ---------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------ | ------------- | ------------------- |
| id         | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                    | PK            | 1                   |
| ulid       | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                    | ID estable    | 01J...              |
| slug       | string      | TEXT               | VARCHAR(80)       |                 80 | no       |                       |     |     | Sí     |        |                    | Slug          | barbell             |
| name       | string      | TEXT               | VARCHAR(80)       |                 80 | no       |                       |     |     |        |        |                    | Nombre        | Barra               |
| created_at | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Creación      | 2026-12-19 10:00:00 |
| updated_at | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Actualización | 2026-12-19 10:00:00 |

## `exercise_equipment`

- **Módulo:** ExerciseCatalog
- **Estado:** MVP
- **Propósito:** Pivote ejercicio-equipamiento.
- **Propietario:** heredado
- **Relaciones:** FK exercises/equipment.
- **Reglas de eliminación:** CASCADE al borrar ejercicio; RESTRICT equipment.
- **Reglas de integridad:** PK compuesta (exercise_id,equipment_id).

| Columna      | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default           | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción   | Ejemplo ficticio    |
| ------------ | ----------- | ------------------ | ----------------- | -----------------: | -------- | ----------------- | --- | --- | ------ | ------ | ------------------ | ------------- | ------------------- |
| exercise_id  | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                   | Sí  | Sí  |        | Sí     | exercises.id       | Ejercicio     | 10                  |
| equipment_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                   | Sí  | Sí  |        | Sí     | equipment.id       | Equipamiento  | 1                   |
| created_at   | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP |     |     |        |        |                    | Creación      | 2026-12-19 10:00:00 |
| updated_at   | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP |     |     |        |        |                    | Actualización | 2026-12-19 10:00:00 |

## `training_splits`

- **Módulo:** WorkoutPlans
- **Estado:** MVP
- **Propósito:** Split/división.
- **Propietario:** user
- **Relaciones:** 1:N routines.
- **Reglas de eliminación:** Soft delete.
- **Reglas de integridad:** Owner.

| Columna        | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción                         | Ejemplo ficticio           |
| -------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------ | ----------------------------------- | -------------------------- |
| id             | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                    | PK interna                          | 101                        |
| ulid           | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                    | Identificador estable para sync/API | 01J9Z8ULIDEXAMPLE000000    |
| user_id        | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id           | Usuario propietario (tenant)        | 1                          |
| name           | string      | TEXT               | VARCHAR(100)      |                100 | no       |                       |     |     |        | Sí     |                    | Nombre                              | PPL                        |
| split_type     | string      | TEXT               | VARCHAR(30)       |                 30 | no       | fixed                 |     |     |        | Sí     |                    | fixed/cyclic/custom                 | fixed                      |
| days_per_cycle | tinyint     | INTEGER            | TINYINT           |                    | yes      | NULL                  |     |     |        |        |                    | Días por ciclo                      | 6                          |
| description    | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                    | Descripción                         | Push Pull Legs             |
| is_archived    | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        | Sí     |                    | Archivado                           | 0                          |
| created_at     | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha creación UTC                  | 2026-12-19 10:00:00.000000 |
| updated_at     | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha actualización UTC             | 2026-12-19 10:00:00.000000 |
| deleted_at     | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                    | Borrado lógico/papelera             | NULL                       |

## `routines`

- **Módulo:** WorkoutPlans
- **Estado:** MVP
- **Propósito:** Rutina contenedora.
- **Propietario:** user
- **Relaciones:** 1:N routine_versions.
- **Reglas de eliminación:** Soft delete.
- **Reglas de integridad:** Máx 1 principal activa por usuario (app).

| Columna           | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción                           | Ejemplo ficticio           |
| ----------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------ | ------------------------------------- | -------------------------- |
| id                | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                    | PK interna                            | 101                        |
| ulid              | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                    | Identificador estable para sync/API   | 01J9Z8ULIDEXAMPLE000000    |
| user_id           | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id           | Usuario propietario (tenant)          | 1                          |
| training_split_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | training_splits.id | Split base                            | 1                          |
| name              | string      | TEXT               | VARCHAR(120)      |                120 | no       |                       |     |     |        | Sí     |                    | Nombre                                | PPL Hipertrofia            |
| goal              | string      | TEXT               | VARCHAR(120)      |                120 | yes      | NULL                  |     |     |        |        |                    | Objetivo                              | Hipertrofia                |
| status            | string      | TEXT               | VARCHAR(30)       |                 30 | no       | draft                 |     |     |        | Sí     |                    | draft/active/scheduled/archived/ended | active                     |
| is_main           | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        | Sí     |                    | Principal                             | 1                          |
| starts_on         | date        | TEXT               | DATE              |                    | yes      | NULL                  |     |     |        | Sí     |                    | Inicio                                | 2026-01-01                 |
| ends_on           | date        | TEXT               | DATE              |                    | yes      | NULL                  |     |     |        | Sí     |                    | Fin                                   | 2026-03-31                 |
| activated_at      | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        |        |                    | Activación                            | 2026-01-01 08:00:00        |
| archived_at       | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        |        |                    | Archivo                               | NULL                       |
| created_at        | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha creación UTC                    | 2026-12-19 10:00:00.000000 |
| updated_at        | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha actualización UTC               | 2026-12-19 10:00:00.000000 |
| deleted_at        | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                    | Borrado lógico/papelera               | NULL                       |

## `routine_versions`

- **Módulo:** WorkoutPlans
- **Estado:** MVP
- **Propósito:** Versión inmutable de rutina.
- **Propietario:** user
- **Relaciones:** N:1 routines; 1:N session_templates.
- **Reglas de eliminación:** No física; estados.
- **Reglas de integridad:** UQ(routine_id,version_number).

| Columna            | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino  | Descripción                          | Ejemplo ficticio           |
| ------------------ | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------- | ------------------------------------ | -------------------------- |
| id                 | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                     | PK interna                           | 101                        |
| ulid               | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                     | Identificador estable para sync/API  | 01J9Z8ULIDEXAMPLE000000    |
| user_id            | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id            | Usuario propietario (tenant)         | 1                          |
| routine_id         | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | routines.id         | Rutina                               | 1                          |
| source_version_id  | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | routine_versions.id | Versión origen                       | NULL                       |
| created_by_user_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id            | Autor                                | 1                          |
| version_number     | integer     | INTEGER            | INTEGER           |                    | no       |                       |     |     |        |        |                     | Número versión                       | 1                          |
| status             | string      | TEXT               | VARCHAR(30)       |                 30 | no       | draft                 |     |     |        | Sí     |                     | draft/published/historical/discarded | published                  |
| published_at       | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                     | Publicación                          | 2026-01-01 08:00:00        |
| change_scope       | string      | TEXT               | VARCHAR(30)       |                 30 | yes      | NULL                  |     |     |        |        |                     | day/week/rest_plan/origin            | rest_plan                  |
| notes              | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                     | Notas                                | Ajuste volumen             |
| created_at         | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Fecha creación UTC                   | 2026-12-19 10:00:00.000000 |
| updated_at         | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Fecha actualización UTC              | 2026-12-19 10:00:00.000000 |
| deleted_at         | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                     | Borrado lógico/papelera              | NULL                       |

## `session_templates`

- **Módulo:** WorkoutPlans
- **Estado:** MVP
- **Propósito:** Plantilla de sesión.
- **Propietario:** user
- **Relaciones:** N:1 routine_versions; 1:N template_exercises.
- **Reglas de eliminación:** No física; histórica.
- **Reglas de integridad:** UQ(routine_version_id,order_index).

| Columna                | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino  | Descripción                         | Ejemplo ficticio           |
| ---------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------- | ----------------------------------- | -------------------------- |
| id                     | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                     | PK interna                          | 101                        |
| ulid                   | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                     | Identificador estable para sync/API | 01J9Z8ULIDEXAMPLE000000    |
| user_id                | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id            | Usuario propietario (tenant)        | 1                          |
| routine_version_id     | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | routine_versions.id | Versión                             | 1                          |
| name                   | string      | TEXT               | VARCHAR(120)      |                120 | no       |                       |     |     |        |        |                     | Nombre                              | Push A                     |
| slug                   | string      | TEXT               | VARCHAR(140)      |                140 | yes      | NULL                  |     |     |        | Sí     |                     | Slug                                | push-a                     |
| order_index            | smallint    | INTEGER            | SMALLINT          |                    | no       | 0                     |     |     |        |        |                     | Orden                               | 1                          |
| day_label              | string      | TEXT               | VARCHAR(30)       |                 30 | yes      | NULL                  |     |     |        |        |                     | Etiqueta                            | Lunes                      |
| estimated_duration_min | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                     | Duración estimada                   | 75                         |
| notes                  | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                     | Notas                               | NULL                       |
| is_archived            | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        | Sí     |                     | Archivado                           | 0                          |
| created_at             | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Fecha creación UTC                  | 2026-12-19 10:00:00.000000 |
| updated_at             | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Fecha actualización UTC             | 2026-12-19 10:00:00.000000 |
| deleted_at             | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                     | Borrado lógico/papelera             | NULL                       |

## `template_exercises`

- **Módulo:** WorkoutPlans
- **Estado:** MVP
- **Propósito:** Ejercicio planificado.
- **Propietario:** user
- **Relaciones:** N:1 session_templates/exercises; 1:N template_sets.
- **Reglas de eliminación:** Cascade estructural desde template; exercise RESTRICT.
- **Reglas de integridad:** UQ(session_template_id,order_index).

| Columna                 | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino             | Descripción                                                                         | Ejemplo ficticio           |
| ----------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------------------ | ----------------------------------------------------------------------------------- | -------------------------- |
| id                      | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                                | PK interna                                                                          | 101                        |
| ulid                    | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                                | Identificador estable para sync/API                                                 | 01J9Z8ULIDEXAMPLE000000    |
| user_id                 | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id                       | Usuario propietario (tenant)                                                        | 1                          |
| session_template_id     | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | session_templates.id           | Plantilla                                                                           | 1                          |
| exercise_id             | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | exercises.id                   | Ejercicio                                                                           | 10                         |
| exercise_variant_id     | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | exercise_variants.id           | Variante                                                                            | NULL                       |
| order_index             | smallint    | INTEGER            | SMALLINT          |                    | no       | 0                     |     |     |        |        |                                | Orden                                                                               | 1                          |
| block_type              | string      | TEXT               | VARCHAR(30)       |                 30 | no       | main                  |     |     |        |        |                                | warmup/main/accessory/cooldown                                                      | main                       |
| target_sets_count       | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                                | Sets objetivo                                                                       | 4                          |
| target_reps_min         | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                                | Reps mín                                                                            | 8                          |
| target_reps_max         | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                                | Reps máx                                                                            | 12                         |
| target_weight_milli     | bigint      | INTEGER            | BIGINT            |                    | yes      | NULL                  |     |     |        |        | CHECK target_weight_milli >= 0 | Carga objetivo en milésimas de unidad (factor 1000; kg/lb según target_weight_unit) | 70000                      |
| target_weight_unit      | string      | TEXT               | VARCHAR(10)       |                 10 | yes      | NULL                  |     |     |        |        |                                | Unidad carga objetivo                                                               | kg                         |
| target_duration_seconds | integer     | INTEGER            | INTEGER           |                    | yes      | NULL                  |     |     |        |        |                                | Duración objetivo                                                                   | NULL                       |
| rest_seconds            | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                                | Descanso                                                                            | 120                        |
| notes                   | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                                | Notas                                                                               | RIR 2                      |
| is_optional             | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                                | Opcional                                                                            | 0                          |
| created_at              | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                                | Fecha creación UTC                                                                  | 2026-12-19 10:00:00.000000 |
| updated_at              | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                                | Fecha actualización UTC                                                             | 2026-12-19 10:00:00.000000 |
| deleted_at              | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                                | Borrado lógico/papelera                                                             | NULL                       |

## `template_sets`

- **Módulo:** WorkoutPlans
- **Estado:** MVP
- **Propósito:** Serie objetivo.
- **Propietario:** user
- **Relaciones:** N:1 template_exercises.
- **Reglas de eliminación:** Cascade desde template_exercise.
- **Reglas de integridad:** UQ(template_exercise_id,set_number).

| Columna                 | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino             | Descripción                                           | Ejemplo ficticio           |
| ----------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------------------ | ----------------------------------------------------- | -------------------------- |
| id                      | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                                | PK interna                                            | 101                        |
| ulid                    | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                                | Identificador estable para sync/API                   | 01J9Z8ULIDEXAMPLE000000    |
| user_id                 | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id                       | Usuario propietario (tenant)                          | 1                          |
| template_exercise_id    | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | template_exercises.id          | Ejercicio plantilla                                   | 1                          |
| set_number              | smallint    | INTEGER            | SMALLINT          |                    | no       | 1                     |     |     |        |        |                                | Número serie                                          | 1                          |
| set_purpose             | string      | TEXT               | VARCHAR(20)       |                 20 | no       | work                  |     |     |        |        |                                | warmup/work                                           | work                       |
| measurement_type        | string      | TEXT               | VARCHAR(20)       |                 20 | no       | reps                  |     |     |        |        |                                | reps/time/distance                                    | reps                       |
| target_reps_min         | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                                | Reps mín                                              | 8                          |
| target_reps_max         | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                                | Reps máx                                              | 12                         |
| target_weight_milli     | bigint      | INTEGER            | BIGINT            |                    | yes      | NULL                  |     |     |        |        | CHECK target_weight_milli >= 0 | Carga objetivo en milésimas de unidad (factor 1000)   | 70000                      |
| target_weight_unit      | string      | TEXT               | VARCHAR(10)       |                 10 | yes      | NULL                  |     |     |        |        |                                | Unidad carga objetivo                                 | kg                         |
| target_load_type        | string      | TEXT               | VARCHAR(30)       |                 30 | yes      | NULL                  |     |     |        |        |                                | external/bodyweight/weighted_bodyweight/assisted/none | external                   |
| target_load_scope       | string      | TEXT               | VARCHAR(30)       |                 30 | yes      | NULL                  |     |     |        |        |                                | total/per_side/per_dumbbell/not_applicable            | total                      |
| target_duration_seconds | integer     | INTEGER            | INTEGER           |                    | yes      | NULL                  |     |     |        |        |                                | Duración objetivo                                     | NULL                       |
| target_distance_value   | decimal     | NUMERIC            | DECIMAL(10,3)     |               10,3 | yes      | NULL                  |     |     |        |        |                                | Distancia objetivo                                    | NULL                       |
| target_distance_unit    | string      | TEXT               | VARCHAR(10)       |                 10 | yes      | NULL                  |     |     |        |        |                                | Unidad distancia                                      | NULL                       |
| rest_seconds            | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                                | Descanso                                              | 120                        |
| notes                   | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                                | Notas                                                 | NULL                       |
| created_at              | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                                | Fecha creación UTC                                    | 2026-12-19 10:00:00.000000 |
| updated_at              | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                                | Fecha actualización UTC                               | 2026-12-19 10:00:00.000000 |

## `training_periods`

- **Módulo:** WorkoutPlans
- **Estado:** MVP
- **Propósito:** Período de aplicación.
- **Propietario:** user
- **Relaciones:** N:1 routines/versions; 1:N weekly_plans/scheduled_sessions.
- **Reglas de eliminación:** Soft delete.
- **Reglas de integridad:** Rango fechas válido; solape controlado por app.

| Columna               | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino  | Descripción                         | Ejemplo ficticio           |
| --------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------- | ----------------------------------- | -------------------------- |
| id                    | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                     | PK interna                          | 101                        |
| ulid                  | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                     | Identificador estable para sync/API | 01J9Z8ULIDEXAMPLE000000    |
| user_id               | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id            | Usuario propietario (tenant)        | 1                          |
| routine_id            | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | routines.id         | Rutina                              | 1                          |
| routine_version_id    | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | routine_versions.id | Versión congelada                   | 1                          |
| name                  | string      | TEXT               | VARCHAR(120)      |                120 | yes      | NULL                  |     |     |        |        |                     | Nombre                              | Enero-Marzo                |
| planning_mode         | string      | TEXT               | VARCHAR(30)       |                 30 | no       | weekly_fixed          |     |     |        | Sí     |                     | weekly_fixed/hybrid/cycle           | weekly_fixed               |
| status                | string      | TEXT               | VARCHAR(30)       |                 30 | no       | planned               |     |     |        | Sí     |                     | planned/active/completed/cancelled  | active                     |
| starts_on             | date        | TEXT               | DATE              |                    | no       |                       |     |     |        | Sí     |                     | Inicio                              | 2026-01-01                 |
| ends_on               | date        | TEXT               | DATE              |                    | yes      | NULL                  |     |     |        | Sí     |                     | Fin                                 | 2026-03-31                 |
| auto_activate         | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                     | Auto activar                        | 0                          |
| requires_confirmation | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 1                     |     |     |        |        |                     | Requiere confirmación               | 1                          |
| activated_at          | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        |        |                     | Activado en                         | 2026-01-01 08:00:00        |
| is_main               | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        | Sí     |                     | Principal                           | 1                          |
| notes                 | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                     | Notas                               | NULL                       |
| created_at            | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Fecha creación UTC                  | 2026-12-19 10:00:00.000000 |
| updated_at            | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Fecha actualización UTC             | 2026-12-19 10:00:00.000000 |
| deleted_at            | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                     | Borrado lógico/papelera             | NULL                       |

## `training_goals`

- **Módulo:** WorkoutPlans
- **Estado:** MVP
- **Propósito:** Objetivo de período.
- **Propietario:** user
- **Relaciones:** N:1 training_periods.
- **Reglas de eliminación:** Borrado lógico opcional.
- **Reglas de integridad:** Coherencia user/periodo por app.

| Columna            | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino  | Descripción                                 | Ejemplo ficticio           |
| ------------------ | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------- | ------------------------------------------- | -------------------------- |
| id                 | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                     | PK interna                                  | 101                        |
| ulid               | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                     | Identificador estable para sync/API         | 01J9Z8ULIDEXAMPLE000000    |
| user_id            | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id            | Usuario propietario (tenant)                | 1                          |
| training_period_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | training_periods.id | Período                                     | 1                          |
| goal_type          | string      | TEXT               | VARCHAR(30)       |                 30 | no       | custom                |     |     |        | Sí     |                     | strength/hypertrophy/endurance/habit/custom | strength                   |
| title              | string      | TEXT               | VARCHAR(120)      |                120 | no       |                       |     |     |        |        |                     | Título                                      | Mejorar banca              |
| description        | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                     | Descripción                                 | Subir 5kg                  |
| target_metric      | string      | TEXT               | VARCHAR(50)       |                 50 | yes      | NULL                  |     |     |        |        |                     | Métrica                                     | weight                     |
| target_value       | decimal     | NUMERIC            | DECIMAL(10,3)     |               10,3 | yes      | NULL                  |     |     |        |        |                     | Valor objetivo                              | 100.000                    |
| target_unit        | string      | TEXT               | VARCHAR(20)       |                 20 | yes      | NULL                  |     |     |        |        |                     | Unidad                                      | kg                         |
| status             | string      | TEXT               | VARCHAR(30)       |                 30 | no       | active                |     |     |        | Sí     |                     | active/achieved/cancelled                   | active                     |
| created_at         | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Fecha creación UTC                          | 2026-12-19 10:00:00.000000 |
| updated_at         | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Fecha actualización UTC                     | 2026-12-19 10:00:00.000000 |

## `weekly_plans`

- **Módulo:** Scheduling
- **Estado:** MVP
- **Propósito:** Semana planificada.
- **Propietario:** user
- **Relaciones:** N:1 training_periods; 1:N scheduled_sessions.
- **Reglas de eliminación:** Soft delete.
- **Reglas de integridad:** UQ lógica user+week_start_date+training_period_id.

| Columna            | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino  | Descripción                         | Ejemplo ficticio           |
| ------------------ | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------- | ----------------------------------- | -------------------------- |
| id                 | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                     | PK interna                          | 101                        |
| ulid               | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                     | Identificador estable para sync/API | 01J9Z8ULIDEXAMPLE000000    |
| user_id            | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id            | Usuario propietario (tenant)        | 1                          |
| training_period_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | training_periods.id | Período                             | 1                          |
| week_start_date    | date        | TEXT               | DATE              |                    | no       |                       |     |     |        | Sí     |                     | Inicio semana                       | 2026-12-14                 |
| week_end_date      | date        | TEXT               | DATE              |                    | no       |                       |     |     |        | Sí     |                     | Fin semana                          | 2026-12-20                 |
| week_kind          | string      | TEXT               | VARCHAR(20)       |                 20 | no       | habitual              |     |     |        | Sí     |                     | habitual/adapted                    | habitual                   |
| adaptation_reason  | string      | TEXT               | VARCHAR(60)       |                 60 | yes      | NULL                  |     |     |        |        |                     | razón adaptación                    | manual_adjustment          |
| is_locked          | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                     | Bloqueo                             | 0                          |
| notes              | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                     | Notas                               | NULL                       |
| created_at         | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Fecha creación UTC                  | 2026-12-19 10:00:00.000000 |
| updated_at         | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Fecha actualización UTC             | 2026-12-19 10:00:00.000000 |
| deleted_at         | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                     | Borrado lógico/papelera             | NULL                       |

## `scheduled_sessions`

- **Módulo:** Scheduling
- **Estado:** MVP
- **Propósito:** Sesión programada.
- **Propietario:** user
- **Relaciones:** N:1 weekly_plan/training_period/template; 1:N workouts; 0..1 attendance.
- **Reglas de eliminación:** Soft delete.
- **Reglas de integridad:** No UNIQUE(user_id,date); permite múltiples sesiones/día.

| Columna                 | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino    | Descripción                                                          | Ejemplo ficticio           |
| ----------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | --------------------- | -------------------------------------------------------------------- | -------------------------- |
| id                      | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                       | PK interna                                                           | 101                        |
| ulid                    | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                       | Identificador estable para sync/API                                  | 01J9Z8ULIDEXAMPLE000000    |
| user_id                 | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id              | Usuario propietario (tenant)                                         | 1                          |
| training_period_id      | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | training_periods.id   | Período                                                              | 1                          |
| weekly_plan_id          | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | weekly_plans.id       | Semana                                                               | 1                          |
| session_template_id     | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | session_templates.id  | Plantilla origen                                                     | 1                          |
| routine_version_id      | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | routine_versions.id   | Versión origen                                                       | 1                          |
| moved_from_session_id   | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | scheduled_sessions.id | Origen movimiento                                                    | NULL                       |
| original_scheduled_date | date        | TEXT               | DATE              |                    | no       |                       |     |     |        | Sí     |                       | Fecha original                                                       | 2026-12-15                 |
| scheduled_date          | date        | TEXT               | DATE              |                    | no       |                       |     |     |        | Sí     |                       | Fecha vigente                                                        | 2026-12-16                 |
| scheduled_time          | time        | TEXT               | TIME              |                    | yes      | NULL                  |     |     |        |        |                       | Hora                                                                 | 18:00:00                   |
| order_index             | smallint    | INTEGER            | SMALLINT          |                    | no       | 1                     |     |     |        | Sí     |                       | Orden en el día                                                      | 1                          |
| duration_estimate_min   | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                       | Duración estimada                                                    | 75                         |
| planning_status         | string      | TEXT               | VARCHAR(30)       |                 30 | no       | planned               |     |     |        | Sí     |                       | planned/rescheduled/completed/skipped/cancelled/pending_confirmation | planned                    |
| session_kind            | string      | TEXT               | VARCHAR(30)       |                 30 | no       | planned               |     |     |        | Sí     |                       | planned/extra/recovery/free                                          | planned                    |
| is_extraordinary        | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        | Sí     |                       | Extraordinaria                                                       | 0                          |
| is_recovery_slot        | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                       | Slot recuperación                                                    | 0                          |
| source_type             | string      | TEXT               | VARCHAR(30)       |                 30 | no       | routine               |     |     |        |        |                       | routine/manual/recovery/adelanto                                     | routine                    |
| notes                   | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                       | Notas                                                                | NULL                       |
| completed_at            | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                       | Cierre planificación                                                 | NULL                       |
| created_at              | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha creación UTC                                                   | 2026-12-19 10:00:00.000000 |
| updated_at              | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha actualización UTC                                              | 2026-12-19 10:00:00.000000 |
| deleted_at              | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                       | Borrado lógico/papelera                                              | NULL                       |

## `scheduled_session_exercises`

- **Módulo:** Scheduling
- **Estado:** MVP (necesaria)
- **Propósito:** Snapshot/override de ejercicios por sesión programada; soporta cambios solo día/semana/resto antes de ejecutar.
- **Propietario:** user
- **Relaciones:** N:1 scheduled_sessions; N:1 source_template_exercises/exercises.
- **Reglas de eliminación:** Soft delete. Regenerable por scope.
- **Reglas de integridad:** Materializa planificación efectiva sin mutar rutina base.

| Columna                     | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino             | Descripción                                         | Ejemplo ficticio           |
| --------------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------------------ | --------------------------------------------------- | -------------------------- |
| id                          | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                                | PK interna                                          | 101                        |
| ulid                        | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                                | Identificador estable para sync/API                 | 01J9Z8ULIDEXAMPLE000000    |
| user_id                     | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id                       | Usuario propietario (tenant)                        | 1                          |
| scheduled_session_id        | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | scheduled_sessions.id          | Sesión programada                                   | 1                          |
| source_template_exercise_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | template_exercises.id          | Origen plantilla                                    | 10                         |
| exercise_id                 | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | exercises.id                   | Ejercicio efectivo                                  | 10                         |
| exercise_variant_id         | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | exercise_variants.id           | Variante                                            | NULL                       |
| order_index                 | smallint    | INTEGER            | SMALLINT          |                    | no       | 0                     |     |     |        | Sí     |                                | Orden                                               | 1                          |
| block_type                  | string      | TEXT               | VARCHAR(30)       |                 30 | no       | main                  |     |     |        |        |                                | warmup/main/accessory/cooldown                      | main                       |
| target_sets_count           | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                                | Sets objetivo                                       | 4                          |
| target_reps_min             | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                                | Reps mín                                            | 8                          |
| target_reps_max             | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                                | Reps máx                                            | 12                         |
| target_weight_milli         | bigint      | INTEGER            | BIGINT            |                    | yes      | NULL                  |     |     |        |        | CHECK target_weight_milli >= 0 | Carga objetivo en milésimas de unidad (factor 1000) | 70000                      |
| target_weight_unit          | string      | TEXT               | VARCHAR(10)       |                 10 | yes      | NULL                  |     |     |        |        |                                | Unidad carga objetivo                               | kg                         |
| target_duration_seconds     | integer     | INTEGER            | INTEGER           |                    | yes      | NULL                  |     |     |        |        |                                | Duración objetivo                                   | NULL                       |
| rest_seconds                | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                                | Descanso                                            | 120                        |
| is_optional                 | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                                | Opcional                                            | 0                          |
| notes                       | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                                | Notas                                               | NULL                       |
| applies_from_date           | date        | TEXT               | DATE              |                    | yes      | NULL                  |     |     |        |        |                                | Inicio vigencia override                            | 2026-12-15                 |
| applies_to_date             | date        | TEXT               | DATE              |                    | yes      | NULL                  |     |     |        |        |                                | Fin vigencia override                               | 2026-12-15                 |
| change_scope                | string      | TEXT               | VARCHAR(30)       |                 30 | yes      | NULL                  |     |     |        |        |                                | only_this_day/only_this_week/rest_of_planning       | only_this_day              |
| created_at                  | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                                | Fecha creación UTC                                  | 2026-12-19 10:00:00.000000 |
| updated_at                  | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                                | Fecha actualización UTC                             | 2026-12-19 10:00:00.000000 |
| deleted_at                  | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                                | Borrado lógico/papelera                             | NULL                       |

## `schedule_exceptions`

- **Módulo:** Scheduling
- **Estado:** MVP
- **Propósito:** Excepción de planificación.
- **Propietario:** user
- **Relaciones:** N:1 scheduled_sessions/weekly_plans.
- **Reglas de eliminación:** Auditable.
- **Reglas de integridad:** Scope explícito.

| Columna              | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino    | Descripción                                   | Ejemplo ficticio           |
| -------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | --------------------- | --------------------------------------------- | -------------------------- |
| id                   | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                       | PK interna                                    | 101                        |
| ulid                 | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                       | Identificador estable para sync/API           | 01J9Z8ULIDEXAMPLE000000    |
| user_id              | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id              | Usuario propietario (tenant)                  | 1                          |
| scheduled_session_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | scheduled_sessions.id | Sesión afectada                               | 1                          |
| weekly_plan_id       | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | weekly_plans.id       | Semana afectada                               | 1                          |
| created_by_user_id   | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id              | Autor                                         | 1                          |
| exception_type       | string      | TEXT               | VARCHAR(60)       |                 60 | no       |                       |     |     |        | Sí     |                       | tipo excepción                                | move                       |
| scope                | string      | TEXT               | VARCHAR(30)       |                 30 | yes      | NULL                  |     |     |        |        |                       | only_this_day/only_this_week/rest_of_planning | only_this_day              |
| effective_from_date  | date        | TEXT               | DATE              |                    | no       |                       |     |     |        | Sí     |                       | Desde                                         | 2026-12-15                 |
| effective_to_date    | date        | TEXT               | DATE              |                    | yes      | NULL                  |     |     |        |        |                       | Hasta                                         | NULL                       |
| metadata_json        | json        | TEXT               | JSON              |                    | yes      | NULL                  |     |     |        |        |                       | Detalle pequeño                               | {"reason":"swap"}          |
| created_at           | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha creación UTC                            | 2026-12-19 10:00:00.000000 |
| updated_at           | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha actualización UTC                       | 2026-12-19 10:00:00.000000 |

## `reschedule_events`

- **Módulo:** Scheduling
- **Estado:** MVP
- **Propósito:** Evento de reprogramación.
- **Propietario:** user
- **Relaciones:** N:1 scheduled_sessions origen/destino.
- **Reglas de eliminación:** No borrar en MVP.
- **Reglas de integridad:** Historial inmutable de evento.

| Columna                     | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino    | Descripción                         | Ejemplo ficticio           |
| --------------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | --------------------- | ----------------------------------- | -------------------------- |
| id                          | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                       | PK interna                          | 101                        |
| ulid                        | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                       | Identificador estable para sync/API | 01J9Z8ULIDEXAMPLE000000    |
| user_id                     | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id              | Usuario propietario (tenant)        | 1                          |
| source_scheduled_session_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | scheduled_sessions.id | Origen                              | 1                          |
| target_scheduled_session_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | scheduled_sessions.id | Destino                             | 2                          |
| created_by_user_id          | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id              | Actor                               | 1                          |
| event_type                  | string      | TEXT               | VARCHAR(60)       |                 60 | no       |                       |     |     |        | Sí     |                       | tipo evento                         | swap                       |
| reason_code                 | string      | TEXT               | VARCHAR(60)       |                 60 | yes      | NULL                  |     |     |        |        |                       | Razón                               | user_request               |
| before_date                 | date        | TEXT               | DATE              |                    | yes      | NULL                  |     |     |        |        |                       | Antes                               | 2026-12-15                 |
| after_date                  | date        | TEXT               | DATE              |                    | yes      | NULL                  |     |     |        |        |                       | Después                             | 2026-12-16                 |
| metadata_json               | json        | TEXT               | JSON              |                    | yes      | NULL                  |     |     |        |        |                       | Detalle                             | {}                         |
| occurred_at                 | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        | Sí     |                       | Ocurrencia                          | 2026-12-15 10:00:00        |
| created_at                  | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha creación UTC                  | 2026-12-19 10:00:00.000000 |
| updated_at                  | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha actualización UTC             | 2026-12-19 10:00:00.000000 |

## `workout_sessions`

- **Módulo:** Workouts
- **Estado:** MVP
- **Propósito:** Entrenamiento real/borrador.
- **Propietario:** user
- **Relaciones:** N:1 scheduled_sessions/template/version; 1:N workout_exercises/sets/revisions.
- **Reglas de eliminación:** Soft delete + papelera 30 días + purga física posterior. Restauración posible mientras esté en papelera.
- **Reglas de integridad:** No cascada destructiva a historial; eliminados excluidos de stats.

| Columna                     | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino    | Descripción                                          | Ejemplo ficticio                     |
| --------------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | --------------------- | ---------------------------------------------------- | ------------------------------------ |
| id                          | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                       | PK interna                                           | 101                                  |
| ulid                        | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                       | Identificador estable para sync/API                  | 01J9Z8ULIDEXAMPLE000000              |
| user_id                     | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id              | Usuario propietario (tenant)                         | 1                                    |
| scheduled_session_id        | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | scheduled_sessions.id | Sesión programada origen                             | 1                                    |
| routine_version_id          | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | routine_versions.id   | Versión rutina origen                                | 1                                    |
| session_template_id         | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | session_templates.id  | Plantilla origen                                     | 1                                    |
| status                      | string      | TEXT               | VARCHAR(30)       |                 30 | no       | draft                 |     |     |        | Sí     |                       | draft/in_progress/paused/completed/partial/discarded | in_progress                          |
| execution_kind              | string      | TEXT               | VARCHAR(30)       |                 30 | no       | planned               |     |     |        | Sí     |                       | planned/extra/free/recovery                          | planned                              |
| started_at                  | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                       | Inicio real UTC                                      | 2026-12-15 18:00:00                  |
| paused_at                   | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        |        |                       | Pausa                                                | NULL                                 |
| resumed_at                  | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        |        |                       | Reanudación                                          | NULL                                 |
| finished_at                 | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                       | Fin real UTC                                         | 2026-12-15 19:10:00                  |
| duration_seconds            | integer     | INTEGER            | INTEGER           |                    | yes      | NULL                  |     |     |        |        |                       | Duración total                                       | 4200                                 |
| local_timezone              | string      | TEXT               | VARCHAR(64)       |                 64 | no       | UTC                   |     |     |        |        |                       | Timezone local al iniciar                            | America/Santiago                     |
| started_on_local_date       | date        | TEXT               | DATE              |                    | no       |                       |     |     |        | Sí     |                       | Fecha local de inicio (D11)                          | 2026-12-15                           |
| perceived_effort            | tinyint     | INTEGER            | TINYINT           |                    | yes      | NULL                  |     |     |        |        |                       | RPE sesión                                           | 8                                    |
| notes                       | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                       | Notas                                                | Buena sesión                         |
| is_legacy_detail_missing    | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                       | Asistencia sin detalle legacy/manual                 | 0                                    |
| completion_declared_by_user | string      | TEXT               | VARCHAR(20)       |                 20 | yes      | NULL                  |     |     |        |        |                       | complete/partial/pending                             | partial                              |
| sync_status                 | string      | TEXT               | VARCHAR(30)       |                 30 | no       | local_pending         |     |     |        | Sí     |                       | local_pending/synced/conflict/manual_review          | synced                               |
| source_device_id            | string      | TEXT               | VARCHAR(100)      |                100 | yes      | NULL                  |     |     |        | Sí     |                       | Dispositivo origen                                   | iphone-jesus                         |
| client_operation_id         | char        | TEXT               | CHAR(36)          |                 36 | yes      | NULL                  |     |     |        | Sí     |                       | Idempotencia operación cliente                       | 550e8400-e29b-41d4-a716-446655440000 |
| last_synced_at              | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        |        |                       | Última sync                                          | 2026-12-15 19:11:00                  |
| version                     | integer     | INTEGER            | INTEGER           |                    | no       | 1                     |     |     |        |        |                       | Versión optimista                                    | 1                                    |
| created_at                  | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha creación UTC                                   | 2026-12-19 10:00:00.000000           |
| updated_at                  | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha actualización UTC                              | 2026-12-19 10:00:00.000000           |
| deleted_at                  | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                       | Borrado lógico/papelera                              | NULL                                 |
| purge_after_at              | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                       | Fecha límite de purga física (30 días)               | 2027-01-18 10:00:00.000000           |
| deleted_by_user_id          | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | users.id              | Usuario que envió a papelera                         | 1                                    |

## `workout_exercises`

- **Módulo:** Workouts
- **Estado:** MVP
- **Propósito:** Ejercicio ejecutado dentro de workout.
- **Propietario:** user
- **Relaciones:** N:1 workout_sessions/exercises; 1:N workout_sets.
- **Reglas de eliminación:** Soft delete; se purga físicamente solo junto con purga definitiva del workout.
- **Reglas de integridad:** Conserva snapshot de nombre y trazabilidad de sustitución.

| Columna              | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino    | Descripción                            | Ejemplo ficticio                     |
| -------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | --------------------- | -------------------------------------- | ------------------------------------ |
| id                   | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                       | PK interna                             | 101                                  |
| ulid                 | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                       | Identificador estable para sync/API    | 01J9Z8ULIDEXAMPLE000000              |
| user_id              | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id              | Usuario propietario (tenant)           | 1                                    |
| workout_session_id   | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | workout_sessions.id   | Sesión de entrenamiento                | 100                                  |
| exercise_id          | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | exercises.id          | Ejercicio ejecutado                    | 10                                   |
| exercise_variant_id  | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | exercise_variants.id  | Variante ejecutada                     | NULL                                 |
| original_exercise_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | exercises.id          | Ejercicio previsto si hubo sustitución | 10                                   |
| template_exercise_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | template_exercises.id | Origen plantilla                       | 50                                   |
| name_snapshot        | string      | TEXT               | VARCHAR(120)      |                120 | no       |                       |     |     |        |        |                       | Nombre ejercicio al ejecutar           | Press banca                          |
| order_index          | smallint    | INTEGER            | SMALLINT          |                    | no       | 0                     |     |     |        | Sí     |                       | Orden                                  | 1                                    |
| block_type           | string      | TEXT               | VARCHAR(30)       |                 30 | no       | main                  |     |     |        |        |                       | warmup/main/accessory/cooldown         | main                                 |
| is_extra             | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        | Sí     |                       | Ejercicio adicional                    | 0                                    |
| is_substitution      | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        | Sí     |                       | Sustitución temporal                   | 0                                    |
| substitution_reason  | string      | TEXT               | VARCHAR(120)      |                120 | yes      | NULL                  |     |     |        |        |                       | Motivo sustitución                     | Máquina ocupada                      |
| notes                | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                       | Notas                                  | NULL                                 |
| sync_status          | string      | TEXT               | VARCHAR(30)       |                 30 | no       | local_pending         |     |     |        | Sí     |                       | Estado sync                            | synced                               |
| client_operation_id  | char        | TEXT               | CHAR(36)          |                 36 | yes      | NULL                  |     |     |        | Sí     |                       | Idempotencia                           | 550e8400-e29b-41d4-a716-446655440001 |
| version              | integer     | INTEGER            | INTEGER           |                    | no       | 1                     |     |     |        |        |                       | Versión optimista                      | 1                                    |
| created_at           | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha creación UTC                     | 2026-12-19 10:00:00.000000           |
| updated_at           | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha actualización UTC                | 2026-12-19 10:00:00.000000           |
| deleted_at           | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                       | Borrado lógico/papelera                | NULL                                 |

## `workout_sets`

- **Módulo:** Workouts
- **Estado:** MVP
- **Propósito:** Serie ejecutada/planificada en ejecución.
- **Propietario:** user
- **Relaciones:** N:1 workout_exercises.
- **Reglas de eliminación:** Soft delete; purga física solo en purga definitiva del workout.
- **Reglas de integridad:** Diferencia carga planificada vs real y unidades independientes (DB-003).

| Columna                  | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino   | Descripción                                            | Ejemplo ficticio                     |
| ------------------------ | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | -------------------- | ------------------------------------------------------ | ------------------------------------ |
| id                       | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                      | PK interna                                             | 101                                  |
| ulid                     | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                      | Identificador estable para sync/API                    | 01J9Z8ULIDEXAMPLE000000              |
| user_id                  | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id             | Usuario propietario (tenant)                           | 1                                    |
| workout_exercise_id      | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | workout_exercises.id | Ejercicio ejecutado                                    | 500                                  |
| set_number               | smallint    | INTEGER            | SMALLINT          |                    | no       | 1                     |     |     |        | Sí     |                      | Número de serie                                        | 1                                    |
| set_purpose              | string      | TEXT               | VARCHAR(20)       |                 20 | no       | work                  |     |     |        | Sí     |                      | Propósito: warmup/work                                 | work                                 |
| technique_type           | string      | TEXT               | VARCHAR(30)       |                 30 | no       | standard              |     |     |        | Sí     |                      | Técnica: standard/drop_set/rest_pause (futuro)         | standard                             |
| measurement_type         | string      | TEXT               | VARCHAR(20)       |                 20 | no       | reps                  |     |     |        | Sí     |                      | reps/time/distance                                     | reps                                 |
| planned_reps_min         | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                      | Reps mín planificadas                                  | 8                                    |
| planned_reps_max         | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                      | Reps máx planificadas                                  | 12                                   |
| actual_reps              | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                      | Reps reales                                            | 10                                   |
| planned_weight_milli     | decimal     | NUMERIC            | DECIMAL(10,3)     |               10,3 | yes      | NULL                  |     |     |        |        |                      | Carga planificada en milésimas de unidad (factor 1000) | 70.000                               |
| planned_weight_unit      | string      | TEXT               | VARCHAR(10)       |                 10 | yes      | NULL                  |     |     |        |        |                      | Unidad carga planificada                               | kg                                   |
| actual_weight_milli      | decimal     | NUMERIC            | DECIMAL(10,3)     |               10,3 | yes      | NULL                  |     |     |        |        |                      | Carga real en milésimas de unidad (factor 1000)        | 155.000                              |
| actual_weight_unit       | string      | TEXT               | VARCHAR(10)       |                 10 | yes      | NULL                  |     |     |        |        |                      | Unidad carga real                                      | lb                                   |
| planned_load_type        | string      | TEXT               | VARCHAR(30)       |                 30 | yes      | NULL                  |     |     |        |        |                      | Tipo carga planificada                                 | external                             |
| actual_load_type         | string      | TEXT               | VARCHAR(30)       |                 30 | yes      | NULL                  |     |     |        |        |                      | Tipo carga real                                        | external                             |
| planned_load_scope       | string      | TEXT               | VARCHAR(30)       |                 30 | yes      | NULL                  |     |     |        |        |                      | Alcance carga planificada                              | total                                |
| actual_load_scope        | string      | TEXT               | VARCHAR(30)       |                 30 | yes      | NULL                  |     |     |        |        |                      | Alcance carga real                                     | total                                |
| is_unilateral            | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                      | Ejecución unilateral                                   | 0                                    |
| side                     | string      | TEXT               | VARCHAR(20)       |                 20 | yes      | NULL                  |     |     |        |        |                      | left/right/both/not_applicable                         | both                                 |
| planned_duration_seconds | integer     | INTEGER            | INTEGER           |                    | yes      | NULL                  |     |     |        |        |                      | Duración planificada                                   | NULL                                 |
| actual_duration_seconds  | integer     | INTEGER            | INTEGER           |                    | yes      | NULL                  |     |     |        |        |                      | Duración real                                          | NULL                                 |
| rest_seconds_actual      | smallint    | INTEGER            | SMALLINT          |                    | yes      | NULL                  |     |     |        |        |                      | Descanso real segundos                                 | 120                                  |
| rpe                      | decimal     | NUMERIC            | DECIMAL(3,1)      |                3,1 | yes      | NULL                  |     |     |        |        |                      | RPE                                                    | 8.0                                  |
| reached_failure          | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                      | Llegó al fallo muscular                                | 0                                    |
| is_completed             | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        | Sí     |                      | Serie confirmada/completada                            | 1                                    |
| completed_at             | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                      | Momento de completado                                  | 2026-12-15 18:20:00                  |
| is_extra                 | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        | Sí     |                      | Serie adicional no planificada                         | 0                                    |
| is_precopied             | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                      | Precargada desde referencia (no completada)            | 1                                    |
| notes                    | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                      | Notas                                                  | Buena técnica                        |
| sync_status              | string      | TEXT               | VARCHAR(30)       |                 30 | no       | local_pending         |     |     |        | Sí     |                      | Estado sync                                            | synced                               |
| client_operation_id      | char        | TEXT               | CHAR(36)          |                 36 | yes      | NULL                  |     |     |        | Sí     |                      | Idempotencia cliente                                   | 550e8400-e29b-41d4-a716-446655440002 |
| version                  | integer     | INTEGER            | INTEGER           |                    | no       | 1                     |     |     |        |        |                      | Versión optimista                                      | 1                                    |
| created_at               | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                      | Fecha creación UTC                                     | 2026-12-19 10:00:00.000000           |
| updated_at               | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                      | Fecha actualización UTC                                | 2026-12-19 10:00:00.000000           |
| deleted_at               | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                      | Borrado lógico/papelera                                | NULL                                 |

## `attendance_records`

- **Módulo:** Attendance
- **Estado:** MVP
- **Propósito:** Registro de asistencia/ausencia por sesión programada.
- **Propietario:** user
- **Relaciones:** N:1 scheduled_sessions; opcional N:1 workout_sessions.
- **Reglas de eliminación:** Soft delete controlado; conservar trazabilidad.
- **Reglas de integridad:** Ideal 1 registro vigente por scheduled_session (UQ activa).

| Columna              | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino    | Descripción                                                     | Ejemplo ficticio                     |
| -------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | --------------------- | --------------------------------------------------------------- | ------------------------------------ |
| id                   | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                       | PK interna                                                      | 101                                  |
| ulid                 | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                       | Identificador estable para sync/API                             | 01J9Z8ULIDEXAMPLE000000              |
| user_id              | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id              | Usuario propietario (tenant)                                    | 1                                    |
| scheduled_session_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | scheduled_sessions.id | Sesión programada                                               | 1                                    |
| workout_session_id   | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | workout_sessions.id   | Workout asociado (si hubo detalle)                              | 100                                  |
| attendance_status    | string      | TEXT               | VARCHAR(30)       |                 30 | no       | pending_confirmation  |     |     |        | Sí     |                       | pending_confirmation/present/absent/present_no_detail/recovered | present                              |
| source               | string      | TEXT               | VARCHAR(30)       |                 30 | no       | manual                |     |     |        |        |                       | manual/system/user_confirmation                                 | user_confirmation                    |
| recorded_for_date    | date        | TEXT               | DATE              |                    | no       |                       |     |     |        | Sí     |                       | Fecha planificada asociada                                      | 2026-12-15                           |
| recorded_at          | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        |        |                       | Fecha registro                                                  | 2026-12-15 19:15:00                  |
| confirmed_at         | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        |        |                       | Fecha confirmación                                              | 2026-12-15 19:15:00                  |
| absence_confirmed    | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                       | Ausencia confirmada por usuario                                 | 0                                    |
| has_detail           | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 0                     |     |     |        |        |                       | Tiene workout detallado                                         | 1                                    |
| notes                | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                       | Notas                                                           | NULL                                 |
| sync_status          | string      | TEXT               | VARCHAR(30)       |                 30 | no       | local_pending         |     |     |        | Sí     |                       | Estado sync                                                     | synced                               |
| client_operation_id  | char        | TEXT               | CHAR(36)          |                 36 | yes      | NULL                  |     |     |        | Sí     |                       | Idempotencia                                                    | 550e8400-e29b-41d4-a716-446655440003 |
| version              | integer     | INTEGER            | INTEGER           |                    | no       | 1                     |     |     |        |        |                       | Versión optimista                                               | 1                                    |
| created_at           | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha creación UTC                                              | 2026-12-19 10:00:00.000000           |
| updated_at           | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha actualización UTC                                         | 2026-12-19 10:00:00.000000           |
| deleted_at           | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                       | Borrado lógico/papelera                                         | NULL                                 |

## `attendance_recoveries`

- **Módulo:** Attendance
- **Estado:** MVP
- **Propósito:** Vincula ausencia original con recuperación.
- **Propietario:** user
- **Relaciones:** N:1 attendance original; opcional recovery attendance/workout.
- **Reglas de eliminación:** Soft delete controlado; no borrar ausencia original.
- **Reglas de integridad:** Una ausencia original solo una recuperación vigente; una ejecución/attendance de recuperación solo una ausencia (DB-005).

| Columna                       | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino    | Descripción                                  | Ejemplo ficticio           |
| ----------------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | --------------------- | -------------------------------------------- | -------------------------- |
| id                            | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                       | PK interna                                   | 101                        |
| ulid                          | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                       | Identificador estable para sync/API          | 01J9Z8ULIDEXAMPLE000000    |
| user_id                       | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id              | Usuario propietario (tenant)                 | 1                          |
| original_attendance_record_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | attendance_records.id | Asistencia/ausencia original                 | 10                         |
| recovery_attendance_record_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | attendance_records.id | Asistencia que recupera (si existe)          | 11                         |
| recovery_workout_session_id   | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | workout_sessions.id   | Workout que recupera                         | 100                        |
| recovered_on_date             | date        | TEXT               | DATE              |                    | no       |                       |     |     |        | Sí     |                       | Fecha real de recuperación                   | 2026-12-18                 |
| strategy                      | string      | TEXT               | VARCHAR(40)       |                 40 | no       | reschedule            |     |     |        |        |                       | reschedule/retrospective_link/extra_recovery | reschedule                 |
| notes                         | text        | TEXT               | TEXT              |                    | yes      | NULL                  |     |     |        |        |                       | Notas                                        | Recuperó Pull              |
| status                        | string      | TEXT               | VARCHAR(20)       |                 20 | no       | active                |     |     |        | Sí     |                       | active/revoked                               | active                     |
| created_at                    | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha creación UTC                           | 2026-12-19 10:00:00.000000 |
| updated_at                    | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                       | Fecha actualización UTC                      | 2026-12-19 10:00:00.000000 |
| deleted_at                    | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                       | Borrado lógico/papelera                      | NULL                       |

## `workout_revisions`

- **Módulo:** History
- **Estado:** MVP
- **Propósito:** Trazabilidad de cambios de entrenamientos.
- **Propietario:** user
- **Relaciones:** N:1 users actor. Referencia lógica a workout (ULID/IDs de entidad) para auditoría mínima post-purga.
- **Reglas de eliminación (DB-013):** mientras el workout existe/está en papelera se conservan revisiones útiles. En purga definitiva se eliminan revisiones con datos personales/reconstruibles (`before_json/after_json` con cargas/reps/notas, etc.). No se conserva payload de entrenamiento. Se permite solo auditoría mínima no personal justificada (tombstone/sync) fuera de payload sensible.
- **Reglas de integridad:** no depender de FK RESTRICT a `workout_sessions` para purga; si se mantiene FK técnica, debe ser `ON DELETE SET NULL` y la purga igual limpia/elimina registros sensibles antes de borrar el workout.

| Columna            | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino  | Descripción                                                                   | Ejemplo ficticio              |
| ------------------ | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------- | ----------------------------------------------------------------------------- | ----------------------------- |
| id                 | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                     | PK interna                                                                    | 101                           |
| ulid               | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                     | Identificador estable para sync/API                                           | 01J9Z8ULIDEXAMPLE000000       |
| user_id            | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id            | Usuario propietario (tenant)                                                  | 1                             |
| workout_session_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | workout_sessions.id | Workout asociado (NULL si purgado y se conserva auditoría mínima anonimizada) | 100                           |
| changed_by_user_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id            | Actor                                                                         | 1                             |
| entity_type        | string      | TEXT               | VARCHAR(50)       |                 50 | no       |                       |     |     |        | Sí     |                     | workout_session/workout_exercise/workout_set/attendance                       | workout_set                   |
| entity_id          | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     |     |        | Sí     |                     | ID interno entidad (nullable si purgado)                                      | 500                           |
| entity_ulid        | char        | TEXT               | CHAR(26)          |                 26 | yes      | NULL                  |     |     |        | Sí     |                     | ULID entidad para trazabilidad estable                                        | 01J...                        |
| action             | string      | TEXT               | VARCHAR(30)       |                 30 | no       |                       |     |     |        | Sí     |                     | create/update/delete/restore/purge/merge_conflict                             | update                        |
| reason             | string      | TEXT               | VARCHAR(255)      |                255 | yes      | NULL                  |     |     |        |        |                     | Motivo                                                                        | Corrección de carga           |
| before_json        | json        | TEXT               | JSON              |                    | yes      | NULL                  |     |     |        |        |                     | Antes (mínimo necesario)                                                      | {"actual_weight_milli":70000} |
| after_json         | json        | TEXT               | JSON              |                    | yes      | NULL                  |     |     |        |        |                     | Después (mínimo necesario)                                                    | {"actual_weight_milli":72500} |
| source             | string      | TEXT               | VARCHAR(30)       |                 30 | no       | web                   |     |     |        |        |                     | web/mobile/sync/manual                                                        | web                           |
| occurred_at        | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        | Sí     |                     | Momento del cambio                                                            | 2026-12-15 19:20:00           |
| created_at         | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Creación registro auditoría                                                   | 2026-12-15 19:20:00           |
| updated_at         | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                     | Actualización técnica                                                         | 2026-12-15 19:20:00           |

## `sync_operations`

- **Módulo:** Sync
- **Estado:** futuro cercano
- **Propósito:** Cola/registro idempotente de operaciones sync.
- **Propietario:** user
- **Relaciones:** N:1 users/device_registrations.
- **Reglas de eliminación:** Retención técnica limitada; limpiar procesadas según política.
- **Reglas de integridad:** UQ(user_id,client_operation_id).

| Columna                | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino      | Descripción                            | Ejemplo ficticio                     |
| ---------------------- | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ----------------------- | -------------------------------------- | ------------------------------------ |
| id                     | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                         | PK interna                             | 101                                  |
| ulid                   | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                         | Identificador estable para sync/API    | 01J9Z8ULIDEXAMPLE000000              |
| user_id                | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id                | Usuario propietario (tenant)           | 1                                    |
| device_registration_id | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | yes      | NULL                  |     | Sí  |        | Sí     | device_registrations.id | Dispositivo                            | 1                                    |
| entity_type            | string      | TEXT               | VARCHAR(60)       |                 60 | no       |                       |     |     |        | Sí     |                         | Tipo entidad                           | workout_set                          |
| entity_ulid            | char        | TEXT               | CHAR(26)          |                 26 | no       |                       |     |     |        | Sí     |                         | ULID entidad                           | 01J...                               |
| operation_type         | string      | TEXT               | VARCHAR(40)       |                 40 | no       |                       |     |     |        |        |                         | create/update/delete/complete          | update                               |
| client_operation_id    | char        | TEXT               | CHAR(36)          |                 36 | no       |                       |     |     | Sí     |        |                         | Idempotencia (única por usuario)       | 550e8400-e29b-41d4-a716-446655440002 |
| payload_json           | json        | TEXT               | JSON              |                    | yes      | NULL                  |     |     |        |        |                         | Payload mínimo                         | {"actual_reps":10}                   |
| status                 | string      | TEXT               | VARCHAR(30)       |                 30 | no       | pending               |     |     |        | Sí     |                         | pending/synced/conflict/applied/failed | pending                              |
| conflict_reason        | string      | TEXT               | VARCHAR(120)      |                120 | yes      | NULL                  |     |     |        |        |                         | Motivo conflicto                       | same_field_conflict                  |
| occurred_at            | datetime    | TEXT               | DATETIME(6)       |                    | no       |                       |     |     |        | Sí     |                         | Ocurrió en cliente                     | 2026-12-15 19:20:00                  |
| processed_at           | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        |        |                         | Procesado servidor                     | NULL                                 |
| created_at             | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                         | Fecha creación UTC                     | 2026-12-19 10:00:00.000000           |
| updated_at             | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                         | Fecha actualización UTC                | 2026-12-19 10:00:00.000000           |

## `device_registrations`

- **Módulo:** Sync
- **Estado:** futuro cercano
- **Propósito:** Dispositivos registrados para sync.
- **Propietario:** user
- **Relaciones:** N:1 users; 1:N sync_operations.
- **Reglas de eliminación:** Desactivar/revocar.
- **Reglas de integridad:** ULID único.

| Columna      | Tipo lógico | Tipo físico SQLite | Tipo físico MySQL | Longitud/precisión | Nullable | Default               | PK  | FK  | UNIQUE | Índice | Referencia destino | Descripción                         | Ejemplo ficticio           |
| ------------ | ----------- | ------------------ | ----------------- | -----------------: | -------- | --------------------- | --- | --- | ------ | ------ | ------------------ | ----------------------------------- | -------------------------- |
| id           | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       | AI                    | Sí  |     |        |        |                    | PK interna                          | 101                        |
| ulid         | char        | TEXT               | CHAR(26)          |                 26 | no       | ULID generado por app |     |     | Sí     | Sí     |                    | Identificador estable para sync/API | 01J9Z8ULIDEXAMPLE000000    |
| user_id      | bigint      | INTEGER            | BIGINT UNSIGNED   |                    | no       |                       |     | Sí  |        | Sí     | users.id           | Usuario propietario (tenant)        | 1                          |
| device_name  | string      | TEXT               | VARCHAR(120)      |                120 | yes      | NULL                  |     |     |        |        |                    | Nombre dispositivo                  | iPhone Jesús               |
| platform     | string      | TEXT               | VARCHAR(40)       |                 40 | yes      | NULL                  |     |     |        |        |                    | web/ios/android                     | ios                        |
| app_version  | string      | TEXT               | VARCHAR(40)       |                 40 | yes      | NULL                  |     |     |        |        |                    | Versión app                         | 1.0.0                      |
| last_seen_at | datetime    | TEXT               | DATETIME(6)       |                    | yes      | NULL                  |     |     |        | Sí     |                    | Última actividad                    | 2026-12-15 19:20:00        |
| is_active    | boolean     | INTEGER            | TINYINT(1)        |                    | no       | 1                     |     |     |        | Sí     |                    | Activo                              | 1                          |
| created_at   | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha creación UTC                  | 2026-12-19 10:00:00.000000 |
| updated_at   | datetime    | TEXT               | DATETIME(6)       |                    | no       | CURRENT_TIMESTAMP     |     |     |        |        |                    | Fecha actualización UTC             | 2026-12-19 10:00:00.000000 |
