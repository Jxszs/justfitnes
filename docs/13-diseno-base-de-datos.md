# 13 - Diseño de base de datos

## Estado

- **Etapa:** JF-004 (diseño documental).
- **Implementación física:** NO realizada (sin migraciones, sin modelos, sin cambios en BD).
- **Aprobación:** pendiente de revisión de Jesús.

## Objetivo

Definir el modelo relacional de JustFit para el MVP, asegurando compatibilidad SQLite/MySQL, trazabilidad (D07), planificación flexible (D01-D04), ejecución realista (D06/D08/D09), asistencia separada (D05/D13) y base de sincronización (D10).

## Tablas existentes (starter kit, no recrear)

| Tabla                   | Tipo                                    | Origen  | Clave actual                              | Observación                                     |
| ----------------------- | --------------------------------------- | ------- | ----------------------------------------- | ----------------------------------------------- |
| `users`                 | auth/identidad                          | starter | `id` BIGINT autoincremental               | No recrear; no cambiar tipo de PK.              |
| `password_reset_tokens` | auth infraestructura                    | starter | `email` PK string                         | Mantener.                                       |
| `sessions`              | auth infraestructura (sesión navegador) | starter | `id` string PK                            | **No confundir** con sesiones de entrenamiento. |
| `passkeys`              | auth                                    | starter | `id` BIGINT autoincremental, FK `user_id` | Mantener.                                       |
| `cache`                 | infraestructura                         | starter | `key` string PK                           | Mantener.                                       |
| `cache_locks`           | infraestructura                         | starter | `key` string PK                           | Mantener.                                       |
| `jobs`                  | infraestructura                         | starter | `id` BIGINT autoincremental               | Mantener.                                       |
| `job_batches`           | infraestructura                         | starter | `id` string PK                            | Mantener.                                       |
| `failed_jobs`           | infraestructura                         | starter | `id` BIGINT autoincremental               | Mantener.                                       |

## Convenciones de diseño

- Nombres de tablas/columnas: `snake_case` en inglés.
- PK interna de dominio: `id` BIGINT unsigned autoincremental.
- Identificador estable para sync/API futura: `ulid` CHAR(26) único, generado por app.
- Propiedad: `user_id` (FK a `users.id`) en tablas raíz de dominio.
- Timestamps: `created_at`, `updated_at` (UTC en servidor). `deleted_at` para soft-delete cuando aplica.
- Estados: enums de string controlados por aplicación + CHECK en MySQL cuando sea viable; en SQLite validación por app + tests.
- JSON: usar solo para metadatos/snapshots controlados (revisiones, sync payloads). No usar JSON para relaciones principales.
- No `FLOAT` para cargas/medidas de fuerza.

## Módulos y tablas MVP propuestas

| Módulo          | Tabla                   | Propósito                               | MVP            |
| --------------- | ----------------------- | --------------------------------------- | -------------- |
| Identity        | `user_profiles`         | Perfil deportivo/preferencias visibles  | MVP            |
| Identity        | `user_preferences`      | Zona horaria, unidades, inicio semana   | MVP            |
| ExerciseCatalog | `exercises`             | Catálogo personal de ejercicios         | MVP            |
| ExerciseCatalog | `exercise_variants`     | Variantes de ejercicio                  | MVP (simple)   |
| ExerciseCatalog | `muscle_groups`         | Catálogo de grupos musculares           | MVP            |
| ExerciseCatalog | `exercise_muscle_group` | Relación ejercicio-grupo muscular       | MVP            |
| ExerciseCatalog | `equipment`             | Equipamiento                            | MVP            |
| ExerciseCatalog | `exercise_equipment`    | Relación ejercicio-equipamiento         | MVP            |
| WorkoutPlans    | `training_splits`       | División/plantilla de split             | MVP            |
| WorkoutPlans    | `routines`              | Rutina (contenedor)                     | MVP            |
| WorkoutPlans    | `routine_versions`      | Versión inmutable/publicada             | MVP            |
| WorkoutPlans    | `session_templates`     | Sesión modelo                           | MVP            |
| WorkoutPlans    | `template_exercises`    | Ejercicio planificado                   | MVP            |
| WorkoutPlans    | `template_sets`         | Series objetivo planificadas            | MVP            |
| WorkoutPlans    | `training_periods`      | Período de aplicación de rutina         | MVP            |
| WorkoutPlans    | `training_goals`        | Objetivos por período                   | MVP (ligero)   |
| Scheduling      | `weekly_plans`          | Semana planificada/estado visual lógico | MVP            |
| Scheduling      | `scheduled_sessions`    | Sesión programada en agenda             | MVP            |
| Scheduling      | `schedule_exceptions`   | Excepción/adelanto/extra/reducción      | MVP            |
| Scheduling      | `reschedule_events`     | Trazabilidad de movimientos             | MVP            |
| Workouts        | `workout_sessions`      | Entrenamiento real/borrador             | MVP            |
| Workouts        | `workout_exercises`     | Ejercicio ejecutado                     | MVP            |
| Workouts        | `workout_sets`          | Serie ejecutada                         | MVP            |
| Attendance      | `attendance_records`    | Asistencia/ausencia/pendiente           | MVP            |
| Attendance      | `attendance_recoveries` | Vínculo falta-recuperación              | MVP            |
| History         | `workout_revisions`     | Auditoría de correcciones               | MVP            |
| Sync (futuro)   | `sync_operations`       | Cola/registro de operaciones            | Futuro cercano |
| Sync (futuro)   | `device_registrations`  | Dispositivos del usuario                | Futuro cercano |

## Tablas descartadas/aplazadas (justificación)

| Candidata                               | Decisión   | Justificación                                                                                                                                                                                   |
| --------------------------------------- | ---------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `users` nueva                           | Descartada | Ya existe en starter kit.                                                                                                                                                                       |
| `scheduled_session_exercises`           | Aplazada   | La agenda referencia `session_template`; snapshot de ejecución se guarda en `workout_*`. Solo crear si se necesita congelar agenda planificada por sesión con independencia total de plantilla. |
| `workout_pauses`                        | Aplazada   | MVP puede manejar pausa con `paused_at/resumed_at` y eventos simples en revisión; no requiere tabla separada.                                                                                   |
| `routine_version_snapshots` blob        | Descartada | La versión ya es snapshot estructural por `routine_versions` + `session_templates` + `template_*`.                                                                                              |
| `exercise_personal_records`             | Aplazada   | Derivado (Performance). Se recalcula desde `workout_sets`.                                                                                                                                      |
| `week_metrics`                          | Aplazada   | Derivado para dashboard/estadísticas.                                                                                                                                                           |
| `coach_clients` y permisos              | Aplazadas  | Módulo Coaching post-MVP; solo preparar `user_id` ownership y `actor_user_id` en revisiones.                                                                                                    |
| `body_weight_entries`                   | Aplazada   | BodyTracking post-MVP.                                                                                                                                                                          |
| Tabla de colores/temas de calendario    | Descartada | Colores no son regla de negocio (D04.6).                                                                                                                                                        |
| Vínculo permanente obligatorio Push A/B | Descartada | D03.4 pide independencia; operación masiva será selectiva en app.                                                                                                                               |

## Estrategia de identificadores (resumen)

**Recomendada:** BIGINT interno + ULID estable.

| Alternativa           | Pros                                                                  | Contras                                  | Decisión                        |
| --------------------- | --------------------------------------------------------------------- | ---------------------------------------- | ------------------------------- |
| BIGINT AI             | Simple, índices pequeños, nativo Laravel                              | Malo para sync offline multi-dispositivo | Usar como PK interna            |
| UUID v4               | Global único                                                          | Índices más grandes, menos ordenado      | No por defecto                  |
| ULID                  | Único, ordenable, bueno para sync/cliente                             | 26 chars, requiere generación app        | Usar como identificador estable |
| BIGINT + UUID público | Flexible                                                              | Dos IDs; UUID menos ordenable que ULID   | No                              |
| **BIGINT + ULID**     | Compatible starter (`users` BIGINT), buen índice local, sync-friendly | Requiere columna extra y disciplina      | **Adoptada**                    |

## Estrategia de precisión (pesos/unidades)

- Guardar valor original ingresado por usuario en `DECIMAL(8,3)` (MySQL) / `NUMERIC` (SQLite) en columnas `*_value`.
- Guardar unidad original (`kg`, `lb`, `bodyweight`, `assisted`, `seconds` según contexto).
- No almacenar conversión redundante salvo caché derivada futura justificada.
- Conversión para visualización en capa de aplicación.
- Evitar `FLOAT/REAL` para cargas.

## Estrategia de borrado

- `users`: no borrado físico desde dominio; proceso futuro controlado.
- Catálogos/rutinas/plantillas/agenda/entrenamientos: `deleted_at` (soft-delete).
- Papelera de entrenamientos: `deleted_at` + `purge_after_at` (30 días) + `deleted_by_user_id`.
- `workout_revisions`: no borrado físico en MVP.
- Tablas pivote simples: borrar por padre cuando no aportan historial; si aportan historial, soft-delete o snapshot.

## Compatibilidad SQLite/MySQL

- Evitar tipos exclusivos de MySQL en diseño lógico.
- Usar JSON solo donde ambos lo soporten de forma aceptable; para consultas críticas preferir columnas normales.
- `CHECK` deseable en MySQL; validación obligatoria en app para paridad con SQLite.
- Fechas/horas en UTC (`datetime`/`timestamp`); conversión por timezone de usuario en app.
- Índices parciales no asumidos (SQLite parcial/MySQL limitado según versión/uso): usar columnas de estado + índices normales.

### DB-012 (cierre precisión cargas)

- Cargas se guardan como enteros escalados por 1000 (`*_weight_milli`) + unidad original (`kg|lb`).
- SQLite: INTEGER; MySQL: BIGINT. Sin FLOAT/DECIMAL como almacenamiento principal de carga.
- La entrada admite `.` o `,` y máximo 3 decimales; se parsea como decimal textual y se convierte a entero exacto.
- `NULL` = sin dato; `0` = valor real cero. No usar negativos para asistencia.
- Conversión kg/lb solo en lectura/UI/comparación (`1 lb = 0.45359237 kg`), sin mutar valor original.
