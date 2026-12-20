# 12 - Convenciones de desarrollo

## Idioma

- **Documentación del producto/proyecto:** español.
- **Identificadores técnicos:** inglés (clases, métodos, variables, rutas API, nombres de tablas/columnas en diseño futuro, tests).
- **Commits:** español, con prefijo de tipo y tarea (`docs(JF-003): ...`).
- **Copy UI:** español (pendiente confirmación final de tono/localización).

## Arquitectura y ubicación de código

### Backend (Laravel)

| Necesidad                     | Ubicación recomendada      | Nota                                                                  |
| ----------------------------- | -------------------------- | --------------------------------------------------------------------- |
| Reglas de dominio puras/valor | `app/Domain/<Module>/...`  | Objetos de valor, enums de dominio, reglas sin IO cuando aplique.     |
| Casos de uso/transacciones    | `app/Actions/<Module>/...` | Orquestan validación de negocio, persistencia y eventos.              |
| Modelos Eloquent              | `app/Models/...`           | Persistencia y relaciones; no concentrar toda la lógica compleja.     |
| Consultas complejas/reportes  | `app/Queries/<Module>/...` | Lecturas para dashboard/historial; evita controllers gordos.          |
| Controllers HTTP              | `app/Http/Controllers/...` | Delgados: reciben request, autorizan, llaman Action/Query, responden. |
| Validación de entrada         | `app/Http/Requests/...`    | Reglas de formato/autorización básica de request.                     |
| Autorización                  | `app/Policies/...`         | Ownership y permisos por recurso.                                     |
| Estados/enums compartidos     | `app/Enums/...`            | Estados de dominio bien definidos.                                    |
| Utilidades transversales      | `app/Support/...`          | Solo si no pertenecen a un módulo.                                    |

**Regla:** evitar duplicar lógica entre `Domain`, `Actions`, `Services`, `Models` y `Controllers`.

- No crear `Services` genéricos por defecto. Preferir `Actions` con nombre explícito.
- Usar `Services` solo para integraciones externas/infraestructura concreta (futuro).

### Frontend (Vue + Inertia + TS)

| Necesidad                    | Ubicación recomendada                |
| ---------------------------- | ------------------------------------ |
| Páginas Inertia              | `resources/js/pages/...`             |
| Componentes reutilizables UI | `resources/js/components/...`        |
| Features por módulo          | `resources/js/features/<module>/...` |
| Composables                  | `resources/js/composables/...`       |
| Tipos TS                     | `resources/js/types/...`             |
| Layouts                      | `resources/js/layouts/...`           |
| Utilidades                   | `resources/js/lib/...`               |

## Naming

- Clases PHP: `PascalCase` (`CreateWorkoutSessionAction`).
- Métodos/variables PHP: `camelCase`.
- Tablas futuras: `snake_case` plural.
- Columnas futuras: `snake_case`.
- Enums PHP: `PascalCase` y casos `PascalCase` o `UPPER_SNAKE` según convención Laravel adoptada (definir en JF-004).
- Componentes Vue: `PascalCase.vue`.
- Composables: `useXxx.ts`.
- Tipos/interfaces TS: `PascalCase`.

## Reglas de implementación (futuras)

- Controllers delgados; Actions para casos de uso.
- Form Requests para validación de entrada.
- Policies para autorización de recursos.
- Transacciones en Actions cuando haya múltiples escrituras dependientes.
- Queries para listados/historial/dashboard; no sobrecargar modelos.
- No exponer modelos internos sin filtrar ownership.
- No usar `migrate:fresh`/destructivos en BD local.

## Pruebas

- Pest para unit/feature.
- Tests de dominio: reglas de negocio puras.
- Tests feature: flujos HTTP/Inertia, autorización, persistencia.
- Tests de regresión para bugs de reglas D01-D13.
- Nombrar tests por comportamiento esperado.

## Git

- Ramas/commits pequeños por tarea.
- No commitear `.env`, secretos, SQLite locales, artefactos.
- Revisar `git diff` y `git status` antes de commit.

## Mermaid

- Usar Mermaid en Markdown para diagramas.
- Mantener diagramas pequeños y coherentes con D01-D13.
- Si un flujo está pendiente, marcar nodo/nota como pendiente.

## Checklist de PR/commit técnico (cuando haya código)

- [ ] Scope de tarea respetado.
- [ ] Sin cambios fuera de alcance.
- [ ] Tests/lint/types/build según corresponda.
- [ ] Docs actualizadas.
- [ ] Sin secretos ni datos personales.
