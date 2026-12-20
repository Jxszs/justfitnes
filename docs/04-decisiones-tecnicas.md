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

## Diferencias aceptadas respecto a AgroTraza (referencia)

- PHP 8.5 en entorno actual vs referencia ^8.4 en AgroTraza (compatible).
- Versiones más recientes en algunos paquetes (Laravel 13.48, Inertia 3.8, Fortify 1.45, Pint 1.33, Larastan 3.16).
- AgroTraza incluye dependencias de negocio/infra no necesarias para JustFit (ej. Resend/Leaflet específicos de su dominio); no se incorporan.
- JustFit conserva `@laravel/passkeys` presente en el starter kit actual; evaluar su uso real en etapas futuras.

## Decisiones pendientes

- Motor BD definitivo para entornos futuros (SQLite vs MySQL).
- Renombrar directorio/carpeta de proyecto (`justfitnes` -> `justfit`) o mantener alias.
- Definir alcance exacto de D01 (orden de entrega de planificación semanal/ciclos/híbrida).
- Definir estrategia de sincronización offline/conflictos (D10) a nivel técnico.
- Definir esquema de versionado/auditoría para planificación y registros (D03/D07) a nivel físico (JF-004).
- Definir convención final de idioma UI/copy y localización.
- Definir propagación de cambios entre sesiones vinculadas (D02.3).
- Definir alcance "semana" en edición de planificador (D03.1).
- Definir comportamiento cuando rutina anterior venció y la siguiente espera confirmación (D02.9/D03.6).
- Definir intercambio cuando hay varias sesiones en destino (D04.2).
- Definir disparadores exactos de "semana adaptada" en casos límite (D04.6).
- Definir política final de resolución de conflictos de sync (D10).

## Restricciones vigentes

- No modificar AgroTraza.
- No implementar funcionalidades fitness en JF-003.
- No cambiar autenticación existente.
- No ejecutar migraciones destructivas ni resetear BD local.
- No crear remoto/push GitHub en esta etapa.
