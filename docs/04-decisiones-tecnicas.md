# 04 - Decisiones técnicas

## Decisiones tomadas

### JF-001 / JF-002 (base)

- **Nombre comercial provisional:** JustFit.
- **Nombre de directorio actual:** `justfitnes` (se mantiene por ahora).
- **Base tecnológica:** Laravel 13 + PHP 8.5 (Herd) + Vue 3 + Inertia 3 + TypeScript + Tailwind 4 + Fortify + Wayfinder + Vite Plus.
- **Calidad/pruebas:** Pest, Pint, Larastan, vue-tsc, Vite Plus check.
- **BD local de desarrollo:** SQLite (mantener en etapa de base). `phpunit.xml` ya usa SQLite en memoria para pruebas.
- **Starter kit:** se conserva la base instalada (Laravel Vue starter kit) sin implementar dominio fitness.
- **APP_NAME:** ajustado a `JustFit` en `.env` y `.env.example` local.
- **APP_KEY:** existente; no regenerada.
- **Repositorio:** Git local independiente en `justfitnes/` (sin remoto/push en esta etapa).

### JF-003 (arquitectura)

- **Estilo:** monolito modular Laravel. Sin microservicios.
- **Sin paquetes de modularización:** no se instala `nwidart/laravel-modules` ni similares en esta fase.
- **Sin sobreingeniería:** no CQRS, no Event Sourcing, no DDD avanzado, no repositorios genéricos innecesarios.
- **Módulos MVP:** `Identity`, `ExerciseCatalog`, `WorkoutPlans`, `Scheduling`, `Workouts`, `Attendance` + `Dashboard` como capa de consultas.
- **Attendance:** módulo independiente de registro (no mezclado dentro de Scheduling/Workouts) porque D05/D13 le dan ciclo de vida propio.
- **Dashboard:** capa de consultas/agregación, no dominio transaccional.
- **Separación de dimensiones:** planificación, ejecución, asistencia y sincronización se modelan por separado.
- **Versionado:** cambios estructurales de rutina crean versiones publicadas inmutables; no se reescribe historial.
- **Correcciones:** auditables mediante revisiones (D07).
- **Sync futuro:** diseño local-first con IDs estables e idempotencia; implementación diferida.
- **BD:** SQLite en desarrollo, diseño compatible con MySQL futuro (evitar dependencia de funciones exclusivas en reglas de negocio).
- **Autorización:** Policies por recurso y scoping por propietario; Fortify se mantiene.
- **Frontend:** organización por páginas + features + componentes reutilizables; estado de ejecución local aislado.

### JF-004 (diseño de datos, pendiente de aprobación física)

- **Identificadores:** `users.id` se mantiene como `BIGINT` autoincremental (starter kit). Las tablas de dominio JustFit usarán `BIGINT` autoincremental como PK interna y `ulid` (`CHAR(26)`) único como identificador estable para sync/API futura. No se usan UUID/ULID como PK en todas las tablas por defecto.
- **Precision numerica (DB-003):** cargas/medidas en `INTEGER escalado x1000` (no `FLOAT`). En SQLite se almacena como `NUMERIC` con validacion de escala en app; en MySQL `INTEGER escalado x1000`. Se guardan `value + unit` por separado para planificado y real (`planned_weight_milli/unit`, `actual_weight_milli/unit`, etc.), sin conversion acumulativa.
- **Identificadores:** PK interna BIGINT + `ulid` publico/estable para recursos de dominio seleccionados (rutinas, sesiones, workouts, ejercicios) para sync futura.
- **Borrado (DB-001):** soft-delete para entidades recuperables + papelera 30 dias para `workout_sessions` (`deleted_at`, `purge_after_at`, `deleted_by_user_id`). Restauracion disponible en plazo. Eliminacion definitiva anticipada con confirmacion. Purga fisica solo del workout y su detalle; revisiones se conservan/anonimizan minimamente. Entrenamientos eliminados no cuentan en stats.
- **Estados:** columnas de estado separadas por dimensión (`planning_status`, `execution_status`, `attendance_status`, `sync_status`) según corresponda.
- **Planificación MVP:** semanal fija e híbrida. Ciclos personalizados diferidos pero modelados.
- **Vínculos Push A/B:** no se crean vínculos permanentes obligatorios entre plantillas; se permite operación selectiva "aplicar a sesiones seleccionadas".
- **Semanas adaptadas:** se calcula por reglas, pero se almacena marca explícita `week_kind`/banderas en planificación para auditoría y rendimiento de calendario.
- **Sincronización:** metadatos `ulid`, `sync_status`, `source_device_id`, `client_operation_id`, `last_synced_at`, `version` en entidades sincronizables.

## Decisiones confirmadas por JF-004 (actualizan pendientes)

- **D01 (parcial):** MVP implementará semanal fija e híbrida; ciclos personalizados después. Modelo debe soportar los tres modos.
- **D03.1:** alcance de modificación en planificador: "solo ese día", "solo esa semana", "resto de la planificación".
- **D03.4 / Push A-B:** configuraciones independientes por plantilla; sin propagación automática. Aplicación masiva solo por selección explícita del usuario.
- **D04.2:** si destino tiene varias sesiones, el usuario selecciona cuál intercambiar.
- **D04.5a:** se permite adelantar sesión futura como excepción explícita (extra o adelanto liberando fecha original), sin duplicar ejecución.
- **D04.6:** semana habitual/adaptada por reglas aprobadas; no guardar colores. Se permite marca explícita de clasificación en planificación.
- **D05:** ausencia no automática al pasar medianoche; se confirma al volver. Sin motivos de inasistencia. Reorganización retrospectiva permitida conservando trazabilidad.
- **D06:** borradores, pausa indefinida, asistencia sin detalle, extras, sustituciones temporales y series precargadas no completadas.
- **D07 / DB-001:** papelera 30 dias para entrenamientos; restaurar/eliminar definitivo con confirmacion; purga fisica solo tras plazo/confirmacion; excluidos de estadisticas hasta restauracion.
- **DB-005:** una ausencia solo puede tener una recuperacion activa; una ejecucion/attendance de recuperacion solo puede recuperar una ausencia.
- **DB-007:** `scheduled_session_exercises` materializa planificacion efectiva por sesion para soportar cambios por alcance (solo dia/semana/resto) sin mutar rutina base.
- **D10:** conflictos compatibles se combinan automáticamente; mismo dato modificado de forma incompatible requiere resolución manual.

## Diferencias aceptadas respecto a AgroTraza (referencia)

- PHP 8.5 en entorno actual vs referencia ^8.4 en AgroTraza (compatible).
- Versiones más recientes en algunos paquetes (Laravel 13.48, Inertia 3.8, Fortify 1.45, Pint 1.33, Larastan 3.16).
- AgroTraza incluye dependencias de negocio/infra no necesarias para JustFit (ej. Resend/Leaflet específicos de su dominio); no se incorporan.
- JustFit conserva `@laravel/passkeys` presente en el starter kit actual; evaluar su uso real en etapas futuras.

## Decisiones pendientes (requieren aprobación de Jesús)

- Orden de entrega UX para modalidades híbrida/ciclos dentro del MVP.
- Selección de días en ciclos no semanales (post-MVP de ciclos).
- Definición exacta de "semana" como alcance separado vs "solo esta semana" (confirmar nomenclatura UI).
- Comportamiento cuando rutina anterior venció y la siguiente espera confirmación.
- Disparadores exactos de "semana adaptada" en combinaciones límite.
- Política final de merge de conflictos por campo (D10).
- Motor BD definitivo futuro (SQLite/MySQL) para producción.
- Política legal de retención para datos eliminados/revisiones antes de producción.
- Si `muscle_groups` y `equipment` serán catálogos globales sembrados o también personalizables en MVP.

## Restricciones vigentes

- No modificar AgroTraza.
- No implementar funcionalidades fitness hasta etapa aprobada.
- No cambiar autenticación existente.
- No ejecutar migraciones destructivas ni resetear BD local.
- No crear remoto/push GitHub en esta etapa.

- DB-012 (JF-004.2): cargas como enteros escalados x1000 (`*_weight_milli`) para precisión real en SQLite/MySQL; no DECIMAL/FLOAT para cargas. Unidad original conservada.
- DB-013 (JF-004.2): purga definitiva transaccional; se eliminan revisiones/payloads sensibles; solo auditoría mínima no personal/tombstone justificado.
- DB-014 (JF-004.2): visor recalcula layout por tamaño real de tarjetas; cero superposiciones iniciales.
- DB-015 (JF-004.2): conteo real de columnas verificado desde diccionario/visor.
