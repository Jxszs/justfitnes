# 03 — Flujo de trabajo

## Metodología

- Desarrollo incremental por etapas/tareas (JF-xxx).
- Cambios pequeños, revisables y con validación antes de continuar.
- No avanzar a la siguiente tarea sin confirmación.
- No mezclar funcionalidades futuras con la tarea actual.

## Flujo por tarea

1. Definir objetivo y alcance de la tarea.
2. Inspeccionar código/configuración existente.
3. Implementar solo lo necesario.
4. Ejecutar comprobaciones relevantes (tests, tipos, lint, build).
5. Revisar `git status` y diff.
6. Documentar decisiones/cambios.
7. Commit local descriptivo (si no hay bloqueantes).

## Convenciones de commits

- Formato: `tipo(JF-XXX): descripción breve en español`.
- Tipos previstos: `chore`, `docs`, `feat`, `fix`, `refactor`, `test`.
- Un commit por bloque validado/coherente.
- No incluir secretos, `.env`, ni artefactos generados innecesarios.

## Estrategia de pruebas (base)

- **Unit/Feature (Pest)**: reglas de negocio y comportamiento HTTP/flujo.
- **Pruebas de BD**: usar SQLite en memoria para tests (config actual) o entorno de pruebas aislado.
- **Calidad estática**: Pint + Larastan + `vue-tsc` + `vp check`.
- **Regresión**: ejecutar suite relevante en cada cambio validado.
- **Manual** (cuando aplique): móvil/tablet/escritorio y teclado.

## Criterios antes de commit

- Compilación frontend OK.
- Pruebas principales OK.
- Sin secretos en staging.
- Sin cambios ajenos al alcance.
- Documentación actualizada cuando aplique.
