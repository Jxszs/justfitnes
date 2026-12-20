# 01 — Arquitectura (base)

## Objetivo del producto

JustFit es una aplicación web responsive para centralizar entrenamiento físico, seguimiento del rendimiento, nutrición y (en fases posteriores) gestión de asesorados/coaching.

## Principio central

**Planifica con estructura. Entrena con libertad. Progresa con datos.**

La aplicación no debe castigar faltas: debe permitir adaptar la planificación sin perder el historial ni la trazabilidad.

## Estado actual (JF-002)

- Existe una base técnica funcional basada en el starter kit de Laravel con Vue + Inertia + TypeScript.
- No se ha implementado dominio fitness (rutinas, ejercicios, sesiones, nutrición, coaching, métricas corporales).
- La autenticación y ajustes de perfil/seguridad incluidos por el starter kit se conservan sin modificaciones funcionales.

## Arquitectura propuesta (monolito modular)

Se trabajará como **monolito Laravel modular** para el MVP, priorizando simplicidad operativa y evolución progresiva.

Módulos previstos (futuros, no implementados en esta etapa):

- **Identidad y acceso**: cuenta, perfil, preferencias, permisos (base starter kit/Fortify).
- **Catálogo de ejercicios**: ejercicios propios/globales, archivo/restauración.
- **Planificación**: divisiones, rutinas, plantillas, versiones, agenda.
- **Ejecución**: registro de sesiones/series, borradores, pausas, cierre.
- **Historial y progreso**: consultas, comparativas, PRs, métricas.
- **Nutrición/recuperación** (posterior al MVP base).
- **Coaching/asesorados** (posterior, con aislamiento estricto por titular).

## Principios de diseño

- MVP personal primero; extensible a multiusuario/coaching.
- Datos consistentes y auditables (historial no destructivo).
- Cambios pequeños, probados y versionados.
- UI responsive real (móvil/tablet/escritorio) con prioridad móvil para registro.
- Sin implementación de funcionalidades futuras fuera de etapa aprobada.

## Límites de esta etapa

- Sin modelos/migraciones/controladores de dominio fitness.
- Sin cambios de autenticación.
- Sin dashboard definitivo.
- Sin librerías de gráficas ni sincronización offline.
