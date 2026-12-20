# 07 - Modelo de dominio (conceptual)

Este documento define el **modelo conceptual** del MVP. No define esquema SQL, migraciones ni modelos Eloquent. El diseño físico se realizará en **JF-004**.

## Principios del modelo

- Separar **intención** (plan), **agenda** (programación), **ejecución** (workout real), **asistencia** y **sincronización**.
- Los hechos históricos se conservan; las correcciones generan revisiones/trazabilidad (D07).
- Toda entidad de negocio pertenece a un `owner` (usuario titular) o hereda propiedad por relación inequívoca.
- Los identificadores técnicos futuros deben ser estables (UUID/ULID) para soportar sincronización offline (D10).

## Diagrama conceptual de entidades

```mermaid
erDiagram
    USER ||--o{ USER_PROFILE : has
    USER ||--o{ EXERCISE : owns
    USER ||--o{ ROUTINE : owns
    USER ||--o{ TRAINING_PERIOD : owns
    USER ||--o{ SCHEDULED_SESSION : owns
    USER ||--o{ WORKOUT_SESSION : owns
    USER ||--o{ ATTENDANCE_RECORD : owns

    ROUTINE ||--o{ ROUTINE_VERSION : versions
    ROUTINE ||--o{ TRAINING_PERIOD : schedules
    ROUTINE_VERSION ||--o{ SESSION_TEMPLATE : contains
    SESSION_TEMPLATE ||--o{ TEMPLATE_EXERCISE : includes
    EXERCISE ||--o{ TEMPLATE_EXERCISE : referenced_by
    EXERCISE ||--o{ WORKOUT_EXERCISE : performed_as

    TRAINING_PERIOD ||--o{ SCHEDULED_SESSION : generates
    SESSION_TEMPLATE ||--o{ SCHEDULED_SESSION : plans
    SCHEDULED_SESSION ||--o| ATTENDANCE_RECORD : tracks
    SCHEDULED_SESSION ||--o{ WORKOUT_SESSION : may_start
    SCHEDULED_SESSION ||--o{ RESCHEDULE_EVENT : source_or_target

    WORKOUT_SESSION ||--o{ WORKOUT_EXERCISE : contains
    WORKOUT_EXERCISE ||--o{ WORKOUT_SET : contains
    WORKOUT_SESSION ||--o{ WORKOUT_REVISION : audited_by
    ATTENDANCE_RECORD ||--o| WORKOUT_SESSION : may_link
    ATTENDANCE_RECORD ||--o| ATTENDANCE_RECORD : recovered_by
```

## Entidades conceptuales

### 1. User (usuario)

| Campo           | Detalle                                                                                      |
| --------------- | -------------------------------------------------------------------------------------------- |
| Propósito       | Cuenta titular de los datos y preferencias.                                                  |
| Responsabilidad | Identidad, acceso, preferencias (zona horaria, unidades, inicio de semana).                  |
| Propietario     | Sí mismo.                                                                                    |
| Relaciones      | Posee rutinas, ejercicios, planificaciones, sesiones, asistencias.                           |
| Ciclo de vida   | Creado por registro -> activo -> (futuro) desactivado/eliminación controlada.                |
| Integridad      | Email único; preferencias válidas; timezone IANA válida.                                     |
| Modificación    | Perfil/preferencias editables; no altera historial de workouts.                              |
| Eliminación     | Futura eliminación/anonymización controlada; no borrar datos históricos de forma silenciosa. |

### 2. Routine (rutina)

| Campo           | Detalle                                                                                           |
| --------------- | ------------------------------------------------------------------------------------------------- |
| Propósito       | Contenedor lógico de una propuesta de entrenamiento (ej. PPL, Torso/Pierna).                      |
| Responsabilidad | Agrupar versiones, períodos y configuración general (nombre, objetivo, estado).                   |
| Propietario     | `User`.                                                                                           |
| Relaciones      | Tiene muchas `RoutineVersion`; puede tener muchos `TrainingPeriod`.                               |
| Ciclo de vida   | Borrador/activa/archivada/finalizada por activación de otra principal (D03.6).                    |
| Integridad      | Una rutina principal activa por usuario (regla de negocio). Nombre no vacío.                      |
| Modificación    | Metadatos editables; cambios estructurales se materializan en versiones/plantillas según alcance. |
| Eliminación     | Archivado lógico; eliminación solo si no rompe trazabilidad (preferir archivo/papelera).          |

### 3. RoutineVersion (versión de rutina)

| Campo           | Detalle                                                                                                 |
| --------------- | ------------------------------------------------------------------------------------------------------- |
| Propósito       | Instantánea/versionado de la estructura de una rutina.                                                  |
| Responsabilidad | Congelar estructura (plantillas y ejercicios planificados) para publicación/consulta/restauración.      |
| Propietario     | Hereda de `Routine`.                                                                                    |
| Relaciones      | Pertenece a `Routine`; contiene `SessionTemplate`; puede ser usada por `TrainingPeriod`.                |
| Ciclo de vida   | Borrador -> publicada -> histórica/restaurada como nueva versión.                                       |
| Integridad      | Versionado incremental/único por rutina; inmutable una vez publicada (salvo metadatos administrativos). |
| Modificación    | No editar contenido publicado; crear nueva versión (D03.2).                                             |
| Eliminación     | No eliminar físicamente versiones referenciadas; conservar historial.                                   |

### 4. SessionTemplate (plantilla de sesión / sesión modelo)

| Campo           | Detalle                                                                                       |
| --------------- | --------------------------------------------------------------------------------------------- |
| Propósito       | Definir una sesión tipo dentro de una versión (ej. Push A, Pull B).                           |
| Responsabilidad | Orden de ejercicios, objetivos por ejercicio, etiquetas (día lógico, variante A/B).           |
| Propietario     | Hereda de `RoutineVersion`/`Routine`.                                                         |
| Relaciones      | Pertenece a `RoutineVersion`; tiene `TemplateExercise`; genera/referencia `ScheduledSession`. |
| Ciclo de vida   | Creada en versión borrador -> publicada con versión -> archivada históricamente.              |
| Integridad      | Orden estable; referencia válida a ejercicios; pertenencia a una sola versión.                |
| Modificación    | Solo en borrador; publicada = nueva versión para cambios (D03.1/D03.4).                       |
| Eliminación     | Se elimina solo si la versión borrador se descarta; versiones publicadas se conservan.        |

### 5. TemplateExercise (ejercicio de plantilla)

| Campo           | Detalle                                                                                                              |
| --------------- | -------------------------------------------------------------------------------------------------------------------- |
| Propósito       | Definir un ejercicio planificado dentro de una plantilla.                                                            |
| Responsabilidad | Objetivos (series, reps, carga objetivo, descanso, notas, tipo de serie), orden y variante.                          |
| Propietario     | Hereda de `SessionTemplate`.                                                                                         |
| Relaciones      | Pertenece a `SessionTemplate`; referencia `Exercise`.                                                                |
| Ciclo de vida   | Borrador de versión -> publicado -> histórico.                                                                       |
| Integridad      | No comparte estado mutable con otras plantillas (D03.4). Referencia ejercicio válido del titular/catalogo permitido. |
| Modificación    | Solo en borrador/nueva versión.                                                                                      |
| Eliminación     | Igual que plantilla/versionado.                                                                                      |

### 6. TrainingPeriod (planificación de un período)

| Campo           | Detalle                                                                                                             |
| --------------- | ------------------------------------------------------------------------------------------------------------------- |
| Propósito       | Representar la aplicación temporal de una rutina/versión (semana, bloque mensual/trimestral/semestral, indefinido). |
| Responsabilidad | Fechas inicio/fin, modo (fija/ciclos/híbrida), objetivo del período, estado de activación.                          |
| Propietario     | `User` (y referencia a `Routine`).                                                                                  |
| Relaciones      | Pertenece a `Routine` y opcionalmente a `RoutineVersion`; genera `ScheduledSession`.                                |
| Ciclo de vida   | Planificado -> activo -> finalizado/cancelado/sustituido.                                                           |
| Integridad      | Sin solapamiento inválido de rutina principal activa (D03.6). Fechas coherentes.                                    |
| Modificación    | Cambios de alcance futuro según D03.1; no reescribir ejecuciones pasadas.                                           |
| Eliminación     | Cancelación lógica; conservar historial si ya generó sesiones.                                                      |

### 7. ScheduledSession (sesión programada)

| Campo           | Detalle                                                                                                                                                                               |
| --------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Propósito       | Cita concreta en agenda (lo planificado para una fecha/hora local lógica).                                                                                                            |
| Responsabilidad | Fecha prevista, orden, origen (rutina/plantilla), estado de planificación, marcas de reprogramación.                                                                                  |
| Propietario     | `User`.                                                                                                                                                                               |
| Relaciones      | Pertenece a `TrainingPeriod`; referencia `SessionTemplate`; puede tener `AttendanceRecord` y cero/muchas `WorkoutSession` (intentos/reaperturas controladas, normalmente 1 efectiva). |
| Ciclo de vida   | Programada -> reprogramada/intercambiada -> completada/omitida/cancelada/pendiente de confirmación.                                                                                   |
| Integridad      | Movimientos ordinarios dentro de misma semana (D04.3) salvo excepción explícita de adelanto (D04.5a). No duplicar por regeneración.                                                   |
| Modificación    | Reprogramación crea trazabilidad (`RescheduleEvent`) y respeta D04.                                                                                                                   |
| Eliminación     | Cancelación lógica; no borrar si tiene asistencia/workout asociado.                                                                                                                   |

### 8. WorkoutSession (sesión realizada / entrenamiento)

| Campo           | Detalle                                                                                                                           |
| --------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| Propósito       | Representar la ejecución real de una sesión (o entrenamiento libre).                                                              |
| Responsabilidad | Tiempos reales, estado de ejecución, origen planificado, borrador, cierre, métricas de ejecución.                                 |
| Propietario     | `User`.                                                                                                                           |
| Relaciones      | Puede referenciar `ScheduledSession`; contiene `WorkoutExercise`; tiene `WorkoutRevision`; puede vincularse a `AttendanceRecord`. |
| Ciclo de vida   | Borrador/en curso -> pausada -> finalizada (completa/parcial) o descartada.                                                       |
| Integridad      | Una finalización idempotente; no marcar series precargadas como completadas; conservar datos reales.                              |
| Modificación    | Editable mediante correcciones con revisión (D07).                                                                                |
| Eliminación     | Papelera lógica con restauración; eliminación definitiva controlada (D07).                                                        |

### 9. WorkoutExercise (ejercicio realizado)

| Campo           | Detalle                                                                                                        |
| --------------- | -------------------------------------------------------------------------------------------------------------- |
| Propósito       | Instancia real de un ejercicio dentro de un workout.                                                           |
| Responsabilidad | Ejercicio ejecutado, orden, sustitución, notas, marca de extra/no planificado.                                 |
| Propietario     | Hereda de `WorkoutSession`.                                                                                    |
| Relaciones      | Pertenece a `WorkoutSession`; referencia `Exercise` y opcionalmente `TemplateExercise`; contiene `WorkoutSet`. |
| Ciclo de vida   | Creado al iniciar/añadir -> activo -> finalizado con sesión.                                                   |
| Integridad      | Si es sustitución temporal, conserva referencia al previsto; no modifica plantilla base (D03.3).               |
| Modificación    | Correcciones auditables (D07).                                                                                 |
| Eliminación     | Borrado lógico dentro de papelera de sesión/revisión; mantener trazabilidad.                                   |

### 10. WorkoutSet (serie realizada)

| Campo           | Detalle                                                                                                   |
| --------------- | --------------------------------------------------------------------------------------------------------- |
| Propósito       | Registrar una serie real (o estado de serie).                                                             |
| Responsabilidad | Peso, reps, tiempo, unidad, tipo (normal/calentamiento/fallo/asistida etc.), completada, RPE futuro.      |
| Propietario     | Hereda de `WorkoutSession`.                                                                               |
| Relaciones      | Pertenece a `WorkoutExercise`.                                                                            |
| Ciclo de vida   | Precargada/planificada en UI -> registrada/confirmada -> corregida.                                       |
| Integridad      | Precarga no equivale a completada (regla). No generar series ficticias en asistencia sin detalle (D05.3). |
| Modificación    | Correcciones con revisión (D07).                                                                          |
| Eliminación     | Lógica/auditable; no perder historial silenciosamente.                                                    |

### 11. AttendanceRecord (registro de asistencia)

| Campo           | Detalle                                                                                                         |
| --------------- | --------------------------------------------------------------------------------------------------------------- |
| Propósito       | Representar presencia/ausencia/confirmación pendiente/recuperación para una cita planificada o registro manual. |
| Responsabilidad | Estado de asistencia, fecha real, origen, vínculo con sesión planificada y ejecución real.                      |
| Propietario     | `User`.                                                                                                         |
| Relaciones      | Puede referenciar `ScheduledSession` y/o `WorkoutSession`; puede vincularse a otra asistencia recuperada.       |
| Ciclo de vida   | Pendiente de confirmación -> presente/ausente/justificada (futuro) -> recuperada/vinculada.                     |
| Integridad      | Descanso no es inasistencia (D05). Falta recuperada conserva original (D05.5).                                  |
| Modificación    | Cambios auditables; no duplicar conteo de ejecución (D05.5).                                                    |
| Eliminación     | Solo corrección administrativa/auditable.                                                                       |

### 12. RescheduleEvent (reprogramación / movimiento)

| Campo           | Detalle                                                                                                          |
| --------------- | ---------------------------------------------------------------------------------------------------------------- |
| Propósito       | Trazar movimientos de agenda (mover, intercambiar, adelantar, convertir en extra).                               |
| Responsabilidad | Tipo de movimiento, origen/destino, fecha efectiva, motivo técnico (no motivo personal de falta), usuario/actor. |
| Propietario     | `User`.                                                                                                          |
| Relaciones      | Referencia `ScheduledSession` origen y destino (cuando aplique).                                                 |
| Ciclo de vida   | Registrado -> aplicado/revertido por corrección auditable.                                                       |
| Integridad      | Respetar D04.1-D04.5a; no movimientos ordinarios entre semanas.                                                  |
| Modificación    | No editar silenciosamente; nueva corrección/revisión.                                                            |
| Eliminación     | No física en MVP; conservación para trazabilidad.                                                                |

### 13. WorkoutRevision (revisión de entrenamiento)

| Campo           | Detalle                                                                     |
| --------------- | --------------------------------------------------------------------------- |
| Propósito       | Auditar correcciones de datos históricos (D07).                             |
| Responsabilidad | Quién corrigió, cuándo, qué cambió, antes/después, motivo técnico opcional. |
| Propietario     | `User` titular (o actor autorizado futuro).                                 |
| Relaciones      | Pertenece a `WorkoutSession` (y puede apuntar a set/ejercicio afectado).    |
| Ciclo de vida   | Creada al corregir -> consultable permanentemente.                          |
| Integridad      | Append-only; no sobrescribir revisión anterior.                             |
| Modificación    | No.                                                                         |
| Eliminación     | No en MVP; solo políticas futuras de retención legal/técnica.               |

## Invariantes conceptuales

- `WorkoutSession` histórica no se altera por cambios en `RoutineVersion` o `SessionTemplate`.
- `AttendanceRecord` y `WorkoutSession` son complementarios: presencia no implica detalle de series; detalle implica ejecución, y la asistencia se consolida según reglas D05/D06.
- `ScheduledSession` representa planificación; puede existir sin workout. Puede tener snapshot efectivo de ejercicios para cambios de alcance día/semana/resto del plan (DB-007).
- `WorkoutSession` puede existir sin `ScheduledSession` (entrenamiento libre/extra).
- Las métricas (volumen, PRs, adherencia) son derivadas; no reemplazan registros fuente.

## Fuera de alcance del modelo físico en JF-003

- Nombres finales de tablas/columnas.
- Tipos SQL específicos.
- Índices, claves foráneas y estrategias de partición.
- Estrategia exacta de JSON/columnas para snapshots de revisión.

## Addendum JF-004 (decisiones confirmadas)

- **D01 MVP:** se implementará inicialmente planificación `weekly_fixed` e `hybrid`; `cycle` se difiere pero el modelo la soporta (`training_periods.planning_mode`).
- **D03 alcance:** edición desde planificador con alcance `only_this_day`, `only_this_week`, `rest_of_planning`.
- **D03.4 / Push A-B:** independencia por `template_exercise/template_set`; no vínculos permanentes obligatorios. Aplicación masiva solo por selección explícita.
- **D04:** movimientos ordinarios misma semana; intercambio automático; si hay varias sesiones destino, el usuario selecciona. Adelanto futuro permitido como excepción explícita.
- **D05:** sin ausencia automática por medianoche; confirmación al volver; sin motivos. Reorganización retrospectiva con trazabilidad.
- **D06:** borrador/pausa indefinida/finalización completa o parcial/descartar; asistencia sin detalle; extras y sustituciones temporales.
- **D07:** papelera 30 días (`deleted_at`, `purge_after_at`) y revisiones append-only.
- **D10:** `ulid`, `client_operation_id`, `sync_status`, `version` para idempotencia/conflictos. Conflictos compatibles se combinan; mismo campo incompatible requiere resolución manual.
- **Modelo físico:** ver `docs/13-diseno-base-de-datos.md` y `docs/14-diccionario-datos.md`.

## Ajustes JF-004.1 / JF-004.2

- DB-001: papelera/purga/restauración definida para entrenamientos.
- DB-003: peso separado en valor escalado (milli)+unidad (planificado/real), sin FLOAT ni conversión acumulativa.
- DB-004: propósito de serie separado de técnica/fallo/completado.
- DB-005: recuperaciones con restricciones anti-doble-conteo.
- DB-007: `scheduled_session_exercises` para planificación efectiva por cita/scope.
- DB-011: sync con idempotencia y resolución de conflictos por intención explícita.

- DB-012: cargas en `*_weight_milli` (INTEGER escalado x1000) + unidad original; sin FLOAT/DECIMAL para cargas.
- DB-013: purga definitiva transaccional elimina detalle y revisiones sensibles; conserva solo auditoría mínima no personal justificada.
