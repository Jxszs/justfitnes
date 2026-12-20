# 02 — Entorno de desarrollo

## Entorno base

- SO: Windows
- Servidor local PHP: Laravel Herd
- IDE previsto: Visual Studio Code
- Control de versiones: Git (repo local independiente en `justfitnes/`)

## Stack real instalado (validado en JF-002)

- PHP: 8.5.13 (CLI/Herd)
- Composer: 2.11.1
- Laravel Framework: 13.48.0
- Inertia Laravel: 3.8.0
- Laravel Fortify: 1.45.0 (con soporte 2FA/passkeys del starter kit)
- Laravel Wayfinder: 0.1.23 (+ plugin Vite)
- Vue: 3.5.x
- Inertia Vue 3: 3.0.x
- TypeScript: 5.9.x
- Tailwind CSS: 4.2.x
- Vite Plus: 1.4.0 (core Vite Plus)
- Pest: 5.4.0 (+ pest-plugin-laravel)
- Laravel Pint: 1.33.0
- Larastan: 3.16.0 (PHPStan level 7)
- Base de datos local: SQLite

## Configuración local (esta etapa)

- `APP_NAME=JustFit` en `.env` y `.env.example` (local).
- `DB_CONNECTION=sqlite` mantenido.
- Archivo SQLite local existente en `database/database.sqlite` (no modificado).
- `APP_KEY` existente (no regenerada ni mostrada).
- Pruebas automatizadas configuradas en `phpunit.xml` con SQLite en memoria (`:memory:`), aisladas de la BD local.

## Comandos de desarrollo disponibles

- `composer dev` — entorno de desarrollo (script del proyecto).
- `npm run dev` — frontend dev (Vite Plus).
- `npm run build` — compilación de assets.
- `npm run build:ssr` — build SSR.
- `php artisan --version` / `php artisan about` — verificación de estado.

## Comandos de calidad/pruebas

- `composer lint` / `composer lint:check` — Pint (formato PHP).
- `composer types:check` — Larastan/PHPStan.
- `composer test` — limpia config, Pint check, PHPStan y pruebas Artisan/Pest.
- `php artisan test --compact` — pruebas automatizadas.
- `npm run types:check` — `vue-tsc --noEmit`.
- `npm run check` — `vp check` (lint/format frontend; incluye type-aware).
- `npm run check:fix` — corrección automática de formato/lint frontend.

## Notas

- No se ejecutaron migraciones destructivas (`migrate:fresh/refresh/db:wipe`).
- No se instalaron dependencias nuevas en esta etapa.
- Node/npm instalados en el sistema; Vite Plus usa dependencias del proyecto.
