# JustFit

Aplicación web responsive para planificar y registrar entrenamientos, con seguimiento del progreso y base para nutrición/coaching en fases posteriores.

> **Principio:** Planifica con estructura. Entrena con libertad. Progresa con datos.

## Estado

- **Etapa actual:** JF-003 (arquitectura modular y modelo de dominio definidos documentalmente).
- **Dominio fitness:** no implementado todavía.
- **Base:** Laravel starter kit (Vue + Inertia + TypeScript) conservado.

## Stack (base validada)

- PHP 8.5 + Laravel 13
- Vue 3 + Inertia.js 3 + TypeScript
- Tailwind CSS 4
- Laravel Fortify / Wayfinder
- Vite Plus
- Pest + Laravel Pint + Larastan
- SQLite (desarrollo local / pruebas)

## Desarrollo local (Windows + Laravel Herd)

```powershell
composer setup
composer dev
```

Comandos útiles:

```powershell
php artisan about
php artisan test --compact
composer test
composer lint:check
composer types:check
npm run build
npm run types:check
npm run check
```

## Documentación

- [`docs/01-arquitectura.md`](docs/01-arquitectura.md)
- [`docs/02-entorno-desarrollo.md`](docs/02-entorno-desarrollo.md)
- [`docs/03-flujo-trabajo.md`](docs/03-flujo-trabajo.md)
- [`docs/04-decisiones-tecnicas.md`](docs/04-decisiones-tecnicas.md)
- [`docs/05-backlog.md`](docs/05-backlog.md)
- [`docs/06-modulos-y-responsabilidades.md`](docs/06-modulos-y-responsabilidades.md)
- [`docs/07-modelo-de-dominio.md`](docs/07-modelo-de-dominio.md)
- [`docs/08-reglas-de-negocio.md`](docs/08-reglas-de-negocio.md)
- [`docs/09-estados-y-transiciones.md`](docs/09-estados-y-transiciones.md)
- [`docs/10-seguridad-y-permisos.md`](docs/10-seguridad-y-permisos.md)
- [`docs/11-guardado-y-sincronizacion.md`](docs/11-guardado-y-sincronizacion.md)
- [`docs/12-convenciones-de-desarrollo.md`](docs/12-convenciones-de-desarrollo.md)

## Notas

- No usar migraciones destructivas en BD local.
- No commitear `.env` ni archivos SQLite locales.
- Ver `docs/` para decisiones y alcance del MVP.
