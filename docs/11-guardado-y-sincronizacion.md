# 11 - Guardado y sincronización (conceptual)

> Estado: **diseño conceptual**. No implementar en JF-003. No instalar librerías offline/sync.

## Objetivo

Cumplir D06.5 y D10: registrar sin fricción, no perder datos por cierre/pérdida de señal, y sincronizar de forma segura sin duplicados.

## Principios

- **Local-first para captura**: la serie registrada se guarda primero en almacenamiento local confiable del navegador.
- **Servidor como fuente confirmada**: el backend confirma persistencia e idempotencia.
- **Idempotencia obligatoria**: toda operación de creación/actualización sincronizable debe tener clave estable.
- **Aislamiento por usuario**: la cola local y cachés se segregan por `owner_user_id`.
- **Sincronización eventual**: reintentos automáticos cuando vuelva la conectividad.
- **Conflictos explícitos**: nunca sobrescribir silenciosamente cambios concurrentes.

## Modelo conceptual

```mermaid
flowchart LR
    UI[UI Entrenamiento] --> Local[Local Store / IndexedDB futuro]
    Local --> Queue[Sync Queue]
    Queue --> API[Laravel Actions/Endpoints futuros]
    API --> DB[(SQLite/MySQL)]
    API --> Ack[ACK + server version]
    Ack --> Local
    Queue --> Conflict[Conflict Resolver]
```

## Entidades/metadatos técnicos (conceptuales)

Para registros sincronizables (`WorkoutSession`, `WorkoutExercise`, `WorkoutSet`, correcciones, asistencia):

- `client_operation_id` (UUID/ULID): idempotencia por operación.
- `entity_id` estable (UUID/ULID): identidad global del registro.
- `owner_user_id`: aislamiento.
- `updated_at_local`: marca local.
- `updated_at_server` / `server_version`: control de concurrencia.
- `sync_status`: `LocalPending|Syncing|Synced|Conflict|ManualReview`.
- `last_error`: diagnóstico técnico mínimo.

## Guardado por serie (D06.5)

1. Usuario confirma serie en UI.
2. Se persiste localmente (estado + cola).
3. UI muestra estado "guardado local" / "sincronizando" / "sincronizado".
4. Worker/proceso de sync envía operación.
5. Servidor aplica idempotentemente y responde ACK.
6. Cliente marca `Synced`.

Si falla la red: permanece `LocalPending` y reintenta.

## Recuperación tras cierre

- Al abrir app, detectar borradores/sesiones en curso locales.
- Ofrecer continuar/finalizar/descartar según D06.4.
- Reconciliar con servidor por `entity_id` y versión.
- No perder series confirmadas localmente aunque no hayan sincronizado.

## Concurrencia y conflictos (D10)

Casos:

- Mismo usuario edita en dos dispositivos.
- Edición local offline y corrección posterior en servidor.
- Cierre de sesión en un dispositivo y serie tardía en otro.

Estrategia propuesta (pendiente de aprobación final):

- **Series (WorkoutSet):** merge por `entity_id` de serie; si misma serie cambió en ambos lados, conflicto por campo con revisión manual.
- **Sesión (estado de cierre):** "cerrada" no se reabre silenciosamente; cambios posteriores generan corrección/revisión.
- **Asistencia:** última decisión confirmada por usuario con auditoría; no duplicar conteo.
- **Regeneración de agenda:** idempotente por clave natural (`owner + period + date + template slot` o equivalente).

No usar "last write wins" global sin reglas por tipo de entidad.

## Offline

- MVP futuro: capturar entrenamiento y consulta limitada local.
- No prometer offline total de toda la plataforma en primera iteración.
- El diseño debe permitir degradación: si no hay red, se registra y encola.

## Seguridad en sync

- Endpoint autenticado; ownership validado en servidor.
- Rechazar `owner_user_id` manipulado por cliente.
- Idempotency keys almacenadas por usuario.
- Rate limiting y logs de conflictos.
- No incluir secretos en payloads de sync.

## Observabilidad

- Contador de pendientes local.
- Última sincronización exitosa.
- Errores de conflicto visibles para resolución.

## Decisiones pendientes (D10)

- Tecnología cliente (IndexedDB wrapper / servicio propio).
- Política final de resolución de conflictos por entidad/campo.
- Tiempo de retención de cola local y compactación.
- Soporte multi-tab en mismo navegador.

## Addendum JF-004

- Metadatos mínimos de sync por entidad sincronizable: `ulid`, `client_operation_id`, `sync_status`, `version`, `source_device_id`, `last_synced_at`.
- Política confirmada: combinar automáticamente cambios compatibles; conflicto incompatible sobre mismo campo => resolución manual.
- Papelera de entrenamientos: 30 dias (`deleted_at`, `purge_after_at`, `deleted_by_user_id`), restaurable dentro de plazo (DB-001).
- Eliminacion definitiva: tras 30 dias o accion manual confirmada; purga fisica de workout+detalle; revisiones minimas anonimizadas.
- Un entrenamiento eliminado no cuenta en stats/calendario/PR; restaurado si.
- No se implementa IndexedDB/sync en esta etapa; solo se deja el modelo preparado.

- DB-013: tras purga definitiva se eliminan payloads/revisiones sensibles; si se requiere anti-resurrección se usa tombstone mínimo no personal (sin cargas/reps/notas). Dispositivo offline no puede restaurar un workout purgado.
