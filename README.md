# JustFit

Aplicación web responsive para planificar y registrar entrenamientos, con seguimiento del progreso y base para nutrición/coaching en fases posteriores.

> **Principio:** Planifica con estructura. Entrena con libertad. Progresa con datos.

## Estado

- **Etapa actual:** JF-002 (validación de base tecnológica y documentación).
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

- `docs/01-arquitectura.md`
- `docs/02-entorno-desarrollo.md`
- `docs/03-flujo-trabajo.md`
- `docs/04-decisiones-tecnicas.md`
- `docs/05-backlog.md`

## Notas

- No usar migraciones destructivas en BD local.
- No commitear `.env` ni archivos SQLite locales.
- Ver `docs/` para decisiones y alcance del MVP.
