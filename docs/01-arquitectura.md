# 01 - Arquitectura (base)

## Objetivo del producto

JustFit es una aplicación web responsive para centralizar entrenamiento físico, seguimiento del rendimiento, nutrición y (en fases posteriores) gestión de asesorados/coaching.

## Principio central

**Planifica con estructura. Entrena con libertad. Progresa con datos.**

La aplicación no debe castigar faltas: debe permitir adaptar la planificación sin perder el historial ni la trazabilidad.

## Estado actual

- **JF-001/JF-002:** base técnica validada (Laravel + Vue + Inertia + TypeScript + Tailwind + Fortify + Wayfinder + Vite Plus + Pest/Pint/Larastan + SQLite).
- **JF-003:** arquitectura modular y modelo de dominio definidos documentalmente (sin implementación de dominio).
- **JF-004:** diseño relacional/diccionario de datos documentado (pendiente de aprobación antes de migraciones).
- No se ha implementado dominio fitness (rutinas, ejercicios, sesiones, nutrición, coaching, métricas corporales).
- La autenticación y ajustes de perfil/seguridad incluidos por el starter kit se conservan sin modificaciones funcionales.

## Decisiones de arquitectura (resumen)

- **Estilo:** monolito modular en Laravel (sin microservicios, sin paquetes de modularización, sin CQRS/ES/DDD avanzado).
- **Módulos MVP:** `Identity`, `ExerciseCatalog`, `WorkoutPlans`, `Scheduling`, `Workouts`, `Attendance`, `Dashboard` (capa de consultas).
- **Módulos futuros:** `Performance`, `Coaching`, `Nutrition`, `Recovery`, `BodyTracking`, `Recommendations`, `Notifications`, `Administration`.
- **Regla clave:** la planificación, la ejecución, la asistencia y la sincronización son dimensiones separadas (no un único estado).
- **Persistencia:** SQLite en desarrollo; diseño compatible con MySQL posterior.
- **Modelo físico propuesto:** PK interna BIGINT en tablas de dominio + `ulid` estable para sync/API; `DECIMAL` para cargas; soft-delete/papelera donde aplica.
- **API futura:** casos de uso/acciones reutilizables desde controladores web y futura API.

Detalle completo:

- [`docs/06-modulos-y-responsabilidades.md`](06-modulos-y-responsabilidades.md)
- [`docs/07-modelo-de-dominio.md`](07-modelo-de-dominio.md)
- [`docs/08-reglas-de-negocio.md`](08-reglas-de-negocio.md)
- [`docs/09-estados-y-transiciones.md`](09-estados-y-transiciones.md)
- [`docs/10-seguridad-y-permisos.md`](10-seguridad-y-permisos.md)
- [`docs/11-guardado-y-sincronizacion.md`](11-guardado-y-sincronizacion.md)
- [`docs/12-convenciones-de-desarrollo.md`](12-convenciones-de-desarrollo.md)
- [`docs/13-diseno-base-de-datos.md`](13-diseno-base-de-datos.md)
- [`docs/14-diccionario-datos.md`](14-diccionario-datos.md)
- [`docs/15-relaciones-integridad.md`](15-relaciones-integridad.md)
- [`docs/16-indices-rendimiento.md`](16-indices-rendimiento.md)
- [`docs/17-versionado-historial.md`](17-versionado-historial.md)
- [`docs/18-diagramas-entidad-relacion.md`](18-diagramas-entidad-relacion.md)
- [`docs/19-validacion-modelo-datos.md`](19-validacion-modelo-datos.md)
- [`docs/20-estrategia-migraciones.md`](20-estrategia-migraciones.md)

## Diagrama general de arquitectura

```mermaid
flowchart TB
    subgraph Client[Cliente Web Responsive]
        UI[Vue 3 + Inertia Pages]
        Local[Estado local / borrador UI]
        IDB[(IndexedDB futuro)]
    end

    subgraph Laravel[Monolito Laravel Modular]
        Routes[Routes + Wayfinder]
        Controllers[Http Controllers]
        Requests[Form Requests / Validation]
        Policies[Policies / Authorization]
        Actions[Actions / Use Cases]
        Queries[Queries / Read Models]
        Domain[Domain Modules]
        Models[Eloquent Models]
        DB[(SQLite dev / MySQL futuro)]
    end

    UI --> Routes
    Routes --> Controllers
    Controllers --> Requests
    Controllers --> Policies
    Controllers --> Actions
    Controllers --> Queries
    Actions --> Domain
    Actions --> Models
    Queries --> Models
    Models --> DB
    Local -. JF futuro .-> IDB
    IDB -. sync futura .-> Routes
```

## Principios de diseño

- MVP personal primero; extensible a multiusuario/coaching.
- Datos consistentes y auditables (historial no destructivo).
- Cambios pequeños, probados y versionados.
- UI responsive real (móvil/tablet/escritorio) con prioridad móvil para registro.
- Sin implementación de funcionalidades futuras fuera de etapa aprobada.
- Dominios separados: planificación vs ejecución vs asistencia vs sincronización.

## Límites de esta etapa (JF-004)

- Sin modelos/migraciones/controladores de dominio fitness.
- Sin cambios de autenticación.
- Sin dashboard definitivo.
- Sin librerías de gráficas ni sincronización offline.
- Sin implementación de API/sincronización; solo diseño conceptual.
- Diseño de BD **pendiente de aprobación** antes de crear migraciones.
