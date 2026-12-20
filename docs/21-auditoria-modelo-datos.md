# 21 - Auditoría del modelo de datos (JF-004.1) + addendum JF-004.2

## Resumen

- **Fecha:** 2026-12-19
- **Alcance:** auditoría/corrección documental del modelo relacional JF-004. Sin migraciones, sin implementación de features, sin cambios de UI/branding/env.
- **Base:** D01-D13 + decisiones cerradas de JF-004 (`docs/04`, `docs/13-20`).
- **Fuentes auditadas:** `Maestro-v1.txt` (texto extraído localmente para comparación), `docs/04-20`, `docs/diagramas/justfit-database.html`, `docs/diagramas/JustFitNES - Diagrama DB.html` (referencia visual previa).
- **Resultado:** correcciones DB-001..DB-011 incorporadas en documentación; quedan pendientes solo validaciones de ejecución real (SQLite runtime, pruebas de concurrencia/integridad en app) y aprobación final JF-004.2 antes de migraciones.

## Hallazgos

| ID     | Severidad | Hallazgo                                                                                                | Estado                                  |
| ------ | --------- | ------------------------------------------------------------------------------------------------------- | --------------------------------------- |
| DB-001 | CRÍTICA   | Borrado de `workout_sessions` no definía purga/restauración/confirmación/sync/conflictos/anonimización. | CORREGIDO                               |
| DB-002 | CRÍTICA   | Diccionario no estaba desglosado por columna.                                                           | CORREGIDO                               |
| DB-003 | CRÍTICA   | Peso modelado ambiguamente; riesgo FLOAT/conversión acumulativa.                                        | CORREGIDO                               |
| DB-004 | ALTA      | `set_type` mezclaba propósito y técnica; faltaban casos (calentamiento, drop set, mixta, fallo).        | CORREGIDO                               |
| DB-005 | ALTA      | Recuperación no impedía doble uso activo / colisiones.                                                  | CORREGIDO                               |
| DB-006 | CRÍTICA   | Visor interactivo no validado contra diccionario corregido.                                             | CORREGIDO (estructural/visual limitada) |
| DB-007 | CRÍTICA   | Faltaba mecanismo para override de planificación por sesión/alcance sin mutar histórico.                | CORREGIDO                               |
| DB-008 | ALTA      | Unicidad con soft-delete podía fallar en MySQL/SQLite por NULL/deleted rows.                            | CORREGIDO                               |
| DB-009 | ALTA      | Criterio de historial comparable no estaba explicitado.                                                 | CORREGIDO                               |
| DB-010 | ALTA      | Ownership multiusuario requería regla explícita transversal.                                            | CORREGIDO                               |
| DB-011 | ALTA      | Sync idempotencia/conflictos delete/restore no estaban cerrados.                                        | CORREGIDO                               |

## Correcciones aplicadas

### DB-001 — Purga/restauración de workout_sessions

- `workout_sessions` conserva soft-delete (`deleted_at`) + `purge_after_at` + `deleted_by_user_id`.
- Papelera 30 días; restauración válida solo antes de purga.
- Borrado definitivo solo por acción explícita confirmada o job de retención expirado.
- Purga física transaccional: registra revisión `purge` mínima -> elimina `workout_sets`/`workout_exercises` -> elimina `workout_session`.
- No se conserva detalle sensible tras purga; se conserva traza mínima (id/owner/fechas/acción/actor) en `workout_revisions` con payload no personal.
- Workouts soft-deleted se excluyen de métricas/historial activo; restauración los reincorpora.
- Conflicto sync delete/restore: gana intención explícita más reciente + auditoría; no resurrección silenciosa.

### DB-002 — Diccionario por columna

- `docs/14-diccionario-datos.md` regenerado: 33 tablas, una fila por columna (570 filas de columnas), con tipo, NULL, default, PK/FK/UNIQUE/INDEX/CHECK, descripción, relación, regla, ejemplo.
- Constraints compuestas documentadas en tabla de columnas clave y sección de constraints por tabla.

### DB-003 — Peso valor + unidad

- Se separó carga en `target_weight_milli`/`target_weight_unit` (planificado) y `actual_weight_milli`/`actual_weight_unit` (ejecutado) en `template_sets`, `scheduled_session_exercises`, `workout_sets`.
- Tipo: `INTEGER escalado x1000` / `NUMERIC` (según motor), nunca `FLOAT`.
- No hay conversión acumulativa. Unidad original se conserva; conversión solo para visualización/comparación.
- Regla de precisión: almacenar/leer como decimal exacto; 155 lb no se transforma a kg almacenado; 70.500 kg conserva escala.

### DB-004 — Estructura de series

- `set_type` eliminado como dimensión única. Se adopta:
    - `set_purpose`: `warmup|work|accessory|technique|custom`
    - `technique_type`: `normal|dropset|superset|rest_pause|myo_reps|amrap|emom|isometric|tempo|partial|cluster|custom`
    - `measurement_type`: `reps|time|distance|mixed|none`
    - `is_completed` (bool), `reached_failure` (bool), `actual_load_scope` para drop set/mixtas.
- Cubre calentamiento, acercamiento, efectiva, drop set, mixta, al fallo, completada/no completada.

### DB-005 — Recuperaciones

- `attendance_recoveries` con `status` (`active|cancelled|invalidated`), vínculos a ausencia original, attendance recuperadora y workout recuperador.
- Reglas: solo una recuperación activa por ausencia original; solo una activa por workout/attendance recuperador; mismo usuario; no auto-recuperación; no ciclos; soft-delete/restore coherente.
- Índices únicos activos (parciales en SQLite; estrategia equivalente MySQL documentada).

### DB-006 — Visor HTML

- `docs/diagramas/justfit-database.html` regenerado desde esquema corregido (33 tablas).
- Standalone local: sin CDN, sin scripts/links remotos, CSS/JS inline.
- Contiene search, filtros por módulo/tag, zoom/pan, fit, reset, selección de tabla y panel de detalle/relaciones.
- Parse HTML local: OK (`html.parser`). Revisión responsive manual completa: pendiente ejecución visual en navegador por el usuario.

### DB-007 — Planificación efectiva (hallazgo extra)

- Se agregó `scheduled_session_exercises` para snapshot/override efectivo por cita planificada.
- Permite `change_scope` (`session|week|rest_of_plan`) y reordenar/modificar ejercicio, series objetivo, carga/unidad objetivo sin mutar `template_exercises` ni `workout_*`.
- Si el cambio afecta plantilla base, se versiona rutina/plantilla según D06; si afecta solo planificación, se usa snapshot/scope.

### DB-008 — Unicidad y soft-delete

- Índices únicos activos documentados para ejercicios/variantes/attendances/recuperaciones activas.
- SQLite: índice parcial `WHERE deleted_at IS NULL`.
- MySQL: columna generada/validación transaccional equivalente.

### DB-009 — Historial comparable

- Criterio explícito: mismo `user_id`, mismo `exercise_id`/variante elegida, `workout_sessions.deleted_at IS NULL`, sets completados según métrica, separar/excluir inválidos.
- Carga comparable por valor escalado (milli)+unidad original o conversión solo en lectura.

### DB-010 — Ownership multiusuario

- Toda tabla de dominio con `user_id` owner; FKs compuestas/lógicas por owner donde aplica.
- Reglas y consultas siempre filtran por `user_id` + IDs; aislamiento por políticas/tests (futuro).

### DB-011 — Sync/idempotencia

- `sync_operations` con `UNIQUE(user_id, client_operation_id)`.
- `device_registrations` para origen.
- Conflictos por borrado/restauración: última intención explícita, auditoría, sin duplicados.

## Tablas agregadas/ajustadas (impacto)

- **Agregadas:** `scheduled_session_exercises` (DB-007). (Las demás ya existían en el diseño base.)
- **Ajustadas:** `workout_sessions` (purge/restore), `workout_sets` (valor escalado (milli)+unidad y dimensiones), `template_sets` (valor escalado (milli)+unidad), `attendance_recoveries` (status + recovery attendance + unicidad activa), `sync_operations` (idempotencia), índices/constraints en varias tablas.

## Validación

| Tipo                 | Resultado         | Evidencia                                                                                               |
| -------------------- | ----------------- | ------------------------------------------------------------------------------------------------------- |
| Documental           | OK                | `docs/13-20` y `README/05/07-09/11` actualizados y cruzados.                                            |
| Estructural          | OK (script local) | Generación de diccionario/HTML desde esquema temp JSON; HTML parseado con `html.parser`.                |
| Visual navegador     | PENDIENTE         | No se ejecutó render real en navegador/app; revisar manualmente `docs/diagramas/justfit-database.html`. |
| Conceptual           | OK (documental)   | `docs/19-validacion-modelo-datos.md` cubre 25+ escenarios y DB-001/003/004/005/007/008/009/010/011.     |
| Ejecución real motor | PENDIENTE         | Sin DB/migraciones ejecutadas; falta probar SQLite/MySQL, constraints reales y concurrencia.            |

## Decisiones / riesgos pendientes

- **Aprobación final JF-004.2** requerida antes de cualquier migración.
- MySQL soft-delete uniqueness: definir estrategia exacta (columna generada/índice compatible) al implementar migración.
- Política de revisión mínima post-purga: confirmar retención administrativa máxima (solo metadatos no personales).
- `scheduled_session_exercises` puede crecer; usar solo cuando exista override/snapshot necesario (no duplicar por defecto).
- Validar visualmente el HTML en navegador y en móvil/tablet.

## Archivos afectados

- `docs/04-decisiones-tecnicas.md`
- `docs/05-backlog.md`
- `docs/07-modelo-de-dominio.md`
- `docs/08-reglas-de-negocio.md`
- `docs/09-estados-y-transiciones.md`
- `docs/11-guardado-y-sincronizacion.md`
- `docs/13-diseno-base-de-datos.md`
- `docs/14-diccionario-datos.md`
- `docs/15-relaciones-integridad.md`
- `docs/16-indices-rendimiento.md`
- `docs/17-versionado-historial.md`
- `docs/18-diagramas-entidad-relacion.md`
- `docs/19-validacion-modelo-datos.md`
- `docs/20-estrategia-migraciones.md`
- `docs/21-auditoria-modelo-datos.md`
- `docs/diagramas/justfit-database.html`
- `README.md`


## Addendum JF-004.2 (2026-12-20)

- DB-012 CERRADO: cargas pasan a `*_weight_milli` INTEGER/BIGINT escalado x1000 + `*_weight_unit`. Se elimina DECIMAL/NUMERIC como representación principal de cargas. Prueba SQLite aislada ejecutada (typeof integer, round-trip, coma/punto, NULL/0, precisión>3 decimales).
- DB-013 CERRADO: purga transaccional definida; `workout_revisions.workout_session_id` pasa a nullable + ON DELETE SET NULL como salvaguarda, pero la purga elimina revisiones/payloads sensibles antes de borrar el workout. Sin datos personales post-purga.
- DB-014 CERRADO: visor HTML usa layout determinista por tamaño real de tarjeta; validación real con Edge headless/Playwright en 1920/1366/1024/390 con 0 overlaps iniciales y tras reset.
- DB-015 CERRADO: conteo real verificado 33 tablas / 469 columnas (diccionario=visor). El "570" anterior era conteo de filas Markdown no-columna.
- Ver `docs/22-cierre-diseno-base-datos.md` para cierre consolidado.
