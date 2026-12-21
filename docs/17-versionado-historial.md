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

## Papelera y purga definitiva (D07, DB-001, DB-013)

- `purge_after_at = deleted_at + 30 dias` al enviar a papelera.
- **Restauracion:** valida solo mientras no este purgado; limpia `deleted_at`, `purge_after_at`, `deleted_by_user_id`; restaura visibilidad; registra `workout_revisions.action='restore'`. Restaura relaciones vigentes (sesión/ejercicios/series/attendance asociada si aplica) y recalcula indicadores/PRs/rachas afectados. Si hay conflicto de asistencia, se resuelve por regla de última intención válida y se registra.
- **Eliminacion definitiva anticipada:** requiere accion autenticada del dueño + confirmacion explicita; no se permite por request ambiguo.
- **Purga fisica (orden transaccional):**
    1. Verificar autorización (owner) y estado (deleted/purge elegible).
    2. Iniciar transacción.
    3. Resolver/revincular relaciones de asistencia/recuperación: si el workout recuperó una inasistencia, invalidar/cancelar la recuperación activa y dejar la ausencia original coherente según regla de negocio; no borrar historial de asistencia original.
    4. Eliminar `workout_sets` del workout.
    5. Eliminar `workout_exercises` del workout.
    6. Eliminar `workout_revisions` del workout que contengan payload personal/reconstruible (`before_json/after_json`, notas asociadas en snapshots) y cualquier revisión del workout no necesaria. **No conservar pesos, reps, ejercicios, notas, fotos, payloads o antes/después**.
    7. Depurar/anular payloads pendientes de `sync_operations` que contengan contenido del workout (mantener solo tombstone mínimo no personal si es necesario para anti-resurrección).
    8. Eliminar `workout_sessions`.
    9. Confirmar transacción.
    10. Invalidar/recalcular indicadores derivados y cachés afectados.
- **Auditoría mínima post-purga (DB-013):** no se guarda reconstrucción del entrenamiento. Solo se permite metadato mínimo justificado para seguridad/anti-resurrección sync (ej. tombstone de sync con `entity_type`, operación `purge/delete`, marca temporal, estado procesado), sin payload personal, sin valores de entrenamiento, sin identificadores personales innecesarios. Seudonimización/retención legal: pendiente de validación antes de producción.
- **No se elimina:** cuenta usuario, rutinas/versiones/plantillas, catálogo de ejercicios, otros workouts, asistencia original.
- **Fallo transaccional:** rollback completo; no queda borrado parcial.
- **Segunda solicitud:** idempotente/error controlado (ya purgado/no encontrado).
- **Sync (DB-011):** delete/restore/purge generan operaciones idempotentes. Si un dispositivo offline intenta restaurar/editar algo ya purgado, gana la purga confirmada; se responde conflicto/tombstone sin recrear datos.
