# 17 - Versionado e historial

## Objetivo

Conservar qué planificó el usuario, qué ejecutó realmente y qué correcciones se hicieron, sin perder historial por ediciones futuras (D03, D07, D13).

## Estrategia elegida: combinación (A + B)

### A. Referencias inmutables

- `routine_versions` publicadas son inmutables.
- `session_templates`, `template_exercises`, `template_sets` pertenecen a una versión.
- `training_periods` referencia `routine_version_id`.
- `scheduled_sessions` referencia `session_template_id` y `routine_version_id`.

### B. Snapshot histórico en ejecución

Se copia a tablas `workout_*` la información mínima necesaria para interpretar el historial aunque cambie el catálogo/plantilla:

- `workout_exercises.name_snapshot`
- `workout_exercises.original_exercise_id` / `exercise_variant_id`
- `workout_sets.planned_*` (reps/peso/tiempo) al iniciar/registrar
- unidad, tipo de serie, lateralidad, marca de extra/sustitución

### C. Revisiones append-only

- `workout_revisions` guarda `before_json/after_json`, actor, entidad, acción y fecha.
- No se sobrescribe una revisión anterior.

## Caso crítico resuelto

> "Press banca" realizado 6 meses; luego se renombra ejercicio, cambian objetivos, se modifica rutina y se archiva/elimina plantilla.

Resultado esperado:

- `workout_exercises.name_snapshot` conserva "Press banca" (o nombre histórico usado).
- `workout_sets` conserva pesos/reps/fechas reales.
- La plantilla puede cambiar en nueva `routine_version`; la ejecución histórica sigue apuntando a su origen y mantiene snapshot.
- Si el ejercicio se archiva/elimina lógicamente, FK a `exercises` se mantiene (RESTRICT) o se conserva referencia histórica; no se borra físicamente.

## Qué se referencia vs qué se snapshot

| Dato                         | Referencia         | Snapshot                 | Motivo                   |
| ---------------------------- | ------------------ | ------------------------ | ------------------------ |
| Rutina/versión usada         | Sí                 | No                       | Trazabilidad estructural |
| Plantilla usada              | Sí                 | Parcial                  | Contexto de origen       |
| Nombre ejercicio al ejecutar | Sí (`exercise_id`) | Sí (`name_snapshot`)     | renombres                |
| Objetivo de serie            | Sí (template_set)  | Sí (`planned_*`)         | cambios de rutina        |
| Carga/reps reales            | No                 | Sí                       | hecho histórico          |
| Sustitución temporal         | Sí IDs             | Sí motivo                | D03.3                    |
| Corrección posterior         | No                 | Sí revisión before/after | D07                      |

## Papelera y retención (D07)

- `workout_sessions.deleted_at` marca papelera.
- `purge_after_at = deleted_at + 30 días`.
- Restauración: limpia `deleted_at/purge_after_at`.
- Eliminación definitiva: tarea administrativa posterior; antes de purgar, conservar mínimo de auditoría necesaria sin datos personales innecesarios (política legal pendiente antes de producción).

## Recalculo de derivados

Al corregir/eliminar/restaurar:

- marcar métricas derivadas como "dirty" para usuario/rango afectado.
- recalcular PRs, volumen, adherencia, rachas, comparables.
- no recalcular en cascada sobre datos no afectados.

## Papelera y purga definitiva (D07, DB-001)

- `purge_after_at = deleted_at + 30 dias` al enviar a papelera.
- **Restauracion:** valida solo mientras no este purgado; limpia `deleted_at`, `purge_after_at`, `deleted_by_user_id`; restaura visibilidad; registra `workout_revisions.action='restore'`.
- **Eliminacion definitiva anticipada:** requiere accion autenticada del dueno + confirmacion explicita; no se permite por request ambiguo.
- **Purga fisica:** transaccion controlada que elimina `workout_sessions` y detalle dependiente (`workout_exercises`, `workout_sets`). No se usa cascade delete desde `users`.
- **Revisiones tras purga:** se conserva traza minima (`entity_ulid`, `action='purge'`, `occurred_at`, `changed_by_user_id`, motivo) y se anonimiza/elimina payload sensible (`before_json/after_json`) segun politica. `workout_session_id` puede quedar NULL para no bloquear la purga.
- **Historial y stats:** entrenamientos en papelera o purgados no cuentan en calendario, PR, volumen, rachas ni comparacion. Restaurar recalcula proyecciones.
- **Sync (DB-011):** delete/restore/purge generan operaciones idempotentes. Si un dispositivo offline elimina y otro edita, prevalece el evento mas reciente explicito; conflicto se registra en `sync_operations`/`workout_revisions` y requiere resolucion por servidor/regla de ultima intencion conocida.
