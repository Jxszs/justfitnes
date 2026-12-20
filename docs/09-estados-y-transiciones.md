# 09 - Estados y transiciones

Este documento modela estados como **dimensiones separadas**. No se debe usar un único campo `status` para representar planificación, ejecución, asistencia y sincronización a la vez (D13).

## Convenciones

- Estados en `PascalCase` técnico.
- Diagramas Mermaid muestran transiciones principales; las no dibujadas se consideran inválidas salvo decisión futura.
- "Pendiente de decisión" se marca explícitamente.

## 1. Rutina (`Routine`)

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Active: activate
    Draft --> Archived: archive
    Active --> Scheduled: future_period_confirmed
    Active --> Archived: archive
    Active --> Ended: replaced_by_new_primary
    Active --> Ended: period_completed
    Scheduled --> Active: activation_confirmed_or_auto
    Scheduled --> Cancelled: cancel_before_activation
    Archived --> Draft: restore_as_draft
    Ended --> Archived: archive
    Cancelled --> Archived: archive
```

| Transición                                            | Válida    | Notas                                                                                |
| ----------------------------------------------------- | --------- | ------------------------------------------------------------------------------------ |
| Draft -> Active                                       | Sí        | Rutina usable.                                                                       |
| Active -> Ended                                       | Sí        | Al activar otra rutina principal (D03.6) o finalizar período según regla.            |
| Scheduled -> Active                                   | Sí        | Activación automática o manual (D02.7).                                              |
| Scheduled activa otra principal antes de confirmación | No        | D03.6: la pendiente no sustituye la vigente antes de activarse.                      |
| Ended -> Active                                       | Pendiente | Preferir crear nuevo período/versión o duplicar; evitar reactivar histórico ambiguo. |

## 2. Versión de rutina (`RoutineVersion`)

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Published: publish
    Draft --> Discarded: discard
    Published --> Historical: superseded_by_new_version
    Published --> RestoredAsNewDraft: restore
    Historical --> RestoredAsNewDraft: restore
    RestoredAsNewDraft --> Published: publish
```

| Transición                                 | Válida | Notas                                                |
| ------------------------------------------ | ------ | ---------------------------------------------------- |
| Draft -> Published                         | Sí     | Congela estructura (D03.2).                          |
| Published -> Published (edición in-place)  | No     | Publicada es inmutable; cambios crean nueva versión. |
| Published/Historical -> RestoredAsNewDraft | Sí     | Restaurar conserva versiones posteriores (D03.2).    |
| Discarded -> Published                     | No     | Descartado no se publica.                            |

## 3. Sesión programada (`ScheduledSession`)

```mermaid
stateDiagram-v2
    [*] --> Planned
    Planned --> PendingConfirmation: due_date_passed_without_record
    Planned --> InProgress: workout_started
    Planned --> Rescheduled: moved_or_swapped
    Planned --> Cancelled: plan_cancelled
    Planned --> Skipped: explicitly_skipped
    PendingConfirmation --> Attended: confirmed_attendance
    PendingConfirmation --> Missed: confirmed_absence
    PendingConfirmation --> Rescheduled: resolved_by_reschedule
    InProgress --> Completed: workout_finished
    InProgress --> Partial: workout_finished_partial
    InProgress --> Planned: draft_discarded
    Rescheduled --> Planned: new_slot_confirmed
    Missed --> Recovered: linked_to_recovery_execution
    Missed --> Missed: remains_unrecovered
    Completed --> Completed: corrected_with_revision
    Partial --> Completed: corrected_with_revision
```

| Transición                                         | Válida | Notas                                                        |
| -------------------------------------------------- | ------ | ------------------------------------------------------------ |
| Planned -> Missed automática por medianoche        | No     | D05.2: preguntar al volver; queda pendiente de confirmación. |
| Planned -> Rescheduled                             | Sí     | Solo movimientos válidos D04.1-D04.5a.                       |
| Rescheduled entre semanas por movimiento ordinario | No     | D04.3.                                                       |
| Missed -> Recovered                                | Sí     | Conserva falta original y vínculo (D05.5).                   |
| Completed/Partial -> borrado de historial          | No     | Correcciones auditables (D07).                               |

**Nota:** `InProgress/Completed/Partial` reflejan relación con ejecución; la asistencia se consolida en `AttendanceRecord` (dimensión separada).

## 4. Entrenamiento realizado (`WorkoutSession`)

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> InProgress: start
    InProgress --> Paused: pause
    Paused --> InProgress: resume
    InProgress --> Completed: finish_complete
    InProgress --> Partial: finish_partial
    Paused --> Completed: finish_complete
    Paused --> Partial: finish_partial
    Draft --> Discarded: discard
    InProgress --> Discarded: discard
    Paused --> Discarded: discard
    Completed --> Corrected: revision_created
    Partial --> Corrected: revision_created
    Corrected --> Corrected: new_revision
    Completed --> InTrash: soft_delete
    Partial --> InTrash: soft_delete
    Corrected --> InTrash: soft_delete
    InTrash --> Completed: restore
    InTrash --> Partial: restore
```

| Transición                                             | Válida              | Notas                                 |
| ------------------------------------------------------ | ------------------- | ------------------------------------- |
| Draft/InProgress/Paused -> auto-cierre por vencimiento | No                  | D06.4: pausa sin vencimiento.         |
| InProgress -> Completed con series faltantes           | Sí                  | D06.1: usuario elige cierre completo. |
| InProgress -> Partial                                  | Sí                  | D06.1/D06.2.                          |
| Cierre duplicado (doble submit)                        | No efecto adicional | Debe ser idempotente (A09/T09).       |
| Corrected -> pérdida de historial                      | No                  | D07.                                  |

## 5. Asistencia (`AttendanceRecord`)

```mermaid
stateDiagram-v2
    [*] --> PendingConfirmation
    PendingConfirmation --> Present
    PendingConfirmation --> Absent
    PendingConfirmation --> PresentNoDetail
    Present --> Corrected
    PresentNoDetail --> Corrected
    Absent --> Recovered
    Absent --> Corrected
    Recovered --> Corrected
    Corrected --> Present
    Corrected --> PresentNoDetail
    Corrected --> Absent
    Corrected --> Recovered
```

| Transición                               | Válida | Notas                                                |
| ---------------------------------------- | ------ | ---------------------------------------------------- |
| PendingConfirmation -> Absent automática | No     | D05.2.                                               |
| Absent -> Recovered                      | Sí     | D05.5: conserva original y vínculo a ejecución real. |
| PresentNoDetail -> series ficticias      | No     | D05.3/D06.3.                                         |
| Descanso -> Absent                       | No     | D05/D01: descanso no cuenta como inasistencia.       |

## 6. Recuperación de inasistencia

```mermaid
stateDiagram-v2
    [*] --> MissedConfirmed
    MissedConfirmed --> RecoveryPlanned: user_reschedules_or_recovers
    RecoveryPlanned --> RecoveryCompleted: real_execution_linked
    RecoveryPlanned --> MissedConfirmed: recovery_cancelled
    RecoveryCompleted --> RecoveryCompleted: audited_correction
```

Reglas: la falta original permanece consultable (D05.5). La ejecución recuperada cuenta una sola vez (D05.5). La semana puede seguir siendo habitual según D04.6/D05.1.

## 7. Sincronización de registros (`SyncRecord` conceptual)

```mermaid
stateDiagram-v2
    [*] --> LocalPending
    LocalPending --> Syncing: sync_attempt
    Syncing --> Synced: server_ack
    Syncing --> LocalPending: retryable_failure
    Syncing --> Conflict: version_conflict
    Conflict --> Syncing: conflict_resolved
    Conflict --> ManualReview: unresolved_conflict
    ManualReview --> Syncing: user_or_system_resolution
    Synced --> LocalPending: local_correction_created
```

| Transición                              | Válida | Notas                                   |
| --------------------------------------- | ------ | --------------------------------------- |
| LocalPending -> Synced sin ACK servidor | No     | Debe existir confirmación/idempotencia. |
| Conflict -> sobrescritura silenciosa    | No     | D10 exige control de conflictos.        |
| Synced -> eliminado local sin política  | No     | Puede romper recuperación offline.      |

## Flujos principales

### Flujo A - Creación de rutina

```mermaid
flowchart TD
    A[Usuario crea rutina] --> B[Define división/objetivo]
    B --> C[Crea versión borrador]
    C --> D[Agrega plantillas de sesión]
    D --> E[Agrega ejercicios planificados]
    E --> F{¿Publicar?}
    F -- No --> C
    F -- Sí --> G[Publica RoutineVersion]
    G --> H[Version queda inmutable]
    H --> I[Cambios futuros crean nueva versión]
```

### Flujo B - Generación de planificación

```mermaid
flowchart TD
    A[Selecciona rutina/version activa] --> B[Define modo y días]
    B --> C[Crea TrainingPeriod]
    C --> D[Genera ScheduledSessions]
    D --> E{¿Conflicto o excepción?}
    E -- No --> F[Agenda visible]
    E -- Sí --> G[Aplicar regla D01/D02/D04]
    G --> F
    F --> H[Regeneración idempotente]
```

### Flujo C - Inicio y finalización de entrenamiento

```mermaid
flowchart TD
    A[Abrir sesión programada o libre] --> B[Crear/recuperar WorkoutSession Draft]
    B --> C[Precargar último comparable sin autocompletar]
    C --> D[Registrar series]
    D --> E{¿Pausa/cierre?}
    E -- Pausa --> F[Estado Paused]
    F --> D
    E -- Finalizar --> G{Usuario elige estado}
    G -- Completo --> H[Completed]
    G -- Parcial --> I[Partial]
    G -- Pendiente --> F
    H --> J[Consolidar asistencia según reglas]
    I --> J
    J --> K[Actualizar historial/consultas]
```

### Flujo D - Reprogramación

```mermaid
flowchart TD
    A[Usuario mueve sesión] --> B{¿Misma semana?}
    B -- No y movimiento ordinario --> X[Rechazar D04.3]
    B -- Sí --> C{Destino}
    C -- Descanso vacío --> D[Mover y dejar origen descanso D04.1]
    C -- Sesión pendiente --> E[Intercambiar D04.2]
    C -- Próxima semana (adelanto) --> F[Preguntar extra vs adelanto D04.5a]
    D --> G[Registrar RescheduleEvent]
    E --> G
    F --> G
    G --> H[Evaluar etiqueta semana habitual/adaptada D04.6]
```

### Flujo E - Recuperación de inasistencia

```mermaid
flowchart TD
    A[Cita pasada sin registro] --> B[Mostrar confirmación pendiente D05.2]
    B --> C{Usuario confirma}
    C -- Ausente --> D[AttendanceRecord Absent]
    C -- Presente sin detalle --> E[PresentNoDetail]
    C -- Presente con detalle --> F[Crear/editar WorkoutSession]
    D --> G{¿Recupera después?}
    G -- Sí --> H[Vincular ejecución real]
    H --> I[Marcar falta original como Recovered D05.5]
    G -- No --> J[Permanece ausente]
```

## Decisiones pendientes

- D02.3: propagación de cambios futuros entre plantillas vinculadas.
- D04.2: selección de sesión destino cuando hay varias.
- D04.5a/D04.6: límites exactos de "semana adaptada" en combinaciones complejas.
- D10: política final de resolución de conflictos (last-write-wins restringido vs merge por campo vs revisión manual).

## Addendum JF-004

- Estados confirmados para implementación física: `planning_status`, `execution_status` (`draft/in_progress/paused/completed/partial/discarded`), `attendance_status` (`pending_confirmation/present/absent/present_no_detail/recovered`), `sync_status`.
- La transición `ScheduledSession.Planned -> PendingConfirmation` se dispara al volver a la app cuando hay cita pasada sin registro (no por medianoche).
- `WorkoutSession` incluye `purge_after_at` para papelera de 30 días.
- Conflicto de sincronización: `Syncing -> Conflict -> ManualReview` cuando el mismo dato fue modificado de forma incompatible.

## Ajustes JF-004.1 / JF-004.2

- DB-001: purga física definitiva tras papelera/confirmación; `purge` conserva traza mínima en revisiones.
- DB-005: recuperación activa única por ausencia original y por workout/attendance recuperador.
- DB-007: cambios de planificación por alcance pueden materializar snapshot efectivo por cita.

- DB-012: valores de carga en milli enteros; no afecta transiciones pero sí validación de datos.
- DB-013: purga elimina revisiones/payloads sensibles; restauración imposible tras purga; sync usa tombstone no personal.
