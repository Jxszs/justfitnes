# 22 - Cierre del diseño de base de datos (JF-004.2)

## Resumen

- Fecha: 2026-12-20
- Estado: CIERRE DOCUMENTAL (sin migraciones)
- Alcance: DB-012..DB-015 + actualización de docs afectadas + validación real del visor.

## Decisiones definitivas

### DB-012 Precisión de cargas (aprobada por Jesús)

- Representación: enteros escalados con factor **1000** (`*_weight_milli`) + unidad original (`*_weight_unit` = `kg|lb`).
- Tipos: SQLite `INTEGER`; MySQL `BIGINT`.
- Nunca usar `FLOAT` ni `DECIMAL/NUMERIC` como almacenamiento principal de cargas.
- La terminación `_milli` significa milésimas de la unidad seleccionada (kg o lb), **no gramos**.
- Se conserva valor planificado y realizado separados (`target/planned/actual`).
- `NULL` = sin dato; `0` = cero real. Negativos inválidos para cargas.
- Entrada: acepta `.` o `,`, máximo 3 decimales. Parseo por decimal textual/arithmetic exacta, luego entero.
- No conversión acumulativa al cambiar preferencia de unidad. Conversión kg/lb solo en lectura/comparación/UI: `1 lb = 0.45359237 kg`.

### DB-013 Eliminación definitiva (aprobada por Jesús)

- Papelera 30 días (`deleted_at`, `purge_after_at`). Restaurable antes de purga.
- Restauración: recupera relaciones vigentes, recalcula indicadores, resuelve conflictos de asistencia.
- Purga definitiva (manual confirmada o automática tras 30 días) transaccional:
    1. Verificar autorización/estado.
    2. Iniciar transacción.
    3. Resolver attendance/recuperaciones (invalidar recuperación activa ligada; no borrar asistencia original).
    4. Borrar `workout_sets`.
    5. Borrar `workout_exercises`.
    6. Borrar revisiones/payloads sensibles del workout (sin pesos/reps/notas/antes-después).
    7. Depurar/anular payloads sync sensibles del workout; mantener solo tombstone mínimo no personal si aplica.
    8. Borrar `workout_session`.
    9. Confirmar.
    10. Invalidar/recalcular derivados.
- No se eliminan cuenta, rutinas/versiones/plantillas, catálogo, otros workouts, asistencia original.
- `workout_revisions.workout_session_id` queda nullable con FK `ON DELETE SET NULL` como salvaguarda; la regla de negocio elimina lo sensible antes de la purga.

### DB-014 Visor

- Causa raíz: posiciones manuales fijas (`data.positions` con coordenadas/h estáticas) no coincidían con altura real de tarjetas (muchas columnas) => 9 superposiciones iniciales en 1920/1366/1024/390.
- Solución: layout determinista por módulo/columnas calculado con altura real (`offsetHeight`) en dos pasadas + `fitAll()` inicial; reset recalcula layout y ajusta vista.

### DB-015 Conteo real

- Conteo real desde `docs/14-diccionario-datos.md` (solo filas de columnas de tablas, excluyendo encabezados/separadores/resúmenes): **33 tablas / 469 columnas**.
- Visor HTML: **33 tablas / 469 columnas** (coincide).
- El conteo anterior "570" contaba filas Markdown no-columna (encabezados/separadores) por método de auditoría anterior.

## Pruebas DB-012 (SQLite aislado, ejecutadas)

Script Python + `sqlite3` en memoria (equivalente SQLite real, aislado). Resultados:

- Entradas: 0, 0.001, 0.125, 1.250, 12.125, 67.500, 70.123, 72.500, 155.000, 2.500, 0.000, 70,123, NULL.
- Almacenado (milli): 0,1,125,1250,12125,67500,70123,72500,155000,2500,0,70123,NULL.
- `typeof()` para valores no nulos: **integer**. NULL conserva `null`.
- Round-trip 72500 -> 72.500 kg OK.
- NULL y 0 diferenciados OK.
- Negativos detectados (`-1`, `-0.001`) => inválidos por regla (CHECK >=0 a aplicar en migración).
- Precisión >3 decimales (`1.2345`, `0.0001`) => error.
- MySQL BIGINT: pendiente prueba real (no instalado/no requerido en esta tarea).

## Validación DB-014 (navegador real)

- Herramienta: Playwright local temporal + Edge headless (`C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe`).
- Capturas temporales: `C:\Users\jesus\AppData\Local\Temp\opencode\jf-db-*.png`.
- Viewports probados: 1920x1080, 1366x768, 1024x768, 390x844.
- Resultado: **0 pares superpuestos** en carga inicial y tras Reset en los 4 viewports.
- Interacciones comprobadas por script: búsqueda (`users`) filtra, zoom/pan aplicado, selección abre detalle, reset reacomoda y mantiene 0 overlaps.
- Errores JS: no se detectaron errores de consola/pageerror en la ejecución automatizada.

## Conteo por módulo (tablas / columnas)

- Identity: 6 / 53
- ExerciseCatalog: 6 / 58
- Planning: 11 / 175
- Execution: 3 / 90
- History: 3 / 51
- Sync: 2 / 27
- Reserva/futuro existente en diseño: 2 / 15 (`training_splits`, `training_goals`) incluidas en total.
- **Total: 33 tablas / 469 columnas / 47 relaciones (visor).**

## Riesgos residuales

- MySQL no probado en runtime (solo diseño BIGINT/estrategia).
- CHECKs/índices parciales y comportamiento FK requieren pruebas en migraciones reales (JF-007+).
- Política legal de retención de tombstone/auditoría mínima post-purga pendiente de validación antes de producción.
- UI de conversión kg/lb debe usar decimal/arithmetic segura en implementación.

## Estrategia de migraciones progresivas

- Sin migración big-bang. Cada módulo implementa sus migraciones al entrar en desarrollo.
- Orden: Identity/Auth -> Profile/Preferences -> Catalog -> Planning -> Execution -> History/Sync.
- Antes de cada módulo: revisar diccionario, FKs, índices, pruebas de integridad, y no romper datos previos.

## Criterio para implementación física futura

1. Aprobación final explícita de Jesús.
2. Migraciones SQLite-first con pruebas.
3. Validar FKs/uniques/checks/soft-delete.
4. Validar purge/restore transaccional con pruebas.
5. Validar round-trip de peso milli en app/DB.
