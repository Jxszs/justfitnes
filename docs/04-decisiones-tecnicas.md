# 04 — Decisiones técnicas

## Decisiones tomadas en JF-001/JF-002

- **Nombre comercial provisional:** JustFit.
- **Nombre de directorio actual:** `justfitnes` (se mantiene por ahora).
- **Base tecnológica:** Laravel 13 + PHP 8.5 (Herd) + Vue 3 + Inertia 3 + TypeScript + Tailwind 4 + Fortify + Wayfinder + Vite Plus.
- **Calidad/pruebas:** Pest, Pint, Larastan, vue-tsc, Vite Plus check.
- **BD local de desarrollo:** SQLite (mantener en etapa de base). `phpunit.xml` ya usa SQLite en memoria para pruebas.
- **Starter kit:** se conserva la base instalada (Laravel Vue starter kit) sin implementar dominio fitness.
- **APP_NAME:** ajustado a `JustFit` en `.env` y `.env.example` local.
- **APP_KEY:** existente; no regenerada.
- **Repositorio:** se inicializará Git local independiente en `justfitnes/` (sin remoto/push en esta etapa).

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
- Definir esquema de versionado/auditoría para planificación y registros (D03/D07).
- Definir convención final de idioma UI/copy y localización.

## Restricciones vigentes

- No modificar AgroTraza.
- No implementar funcionalidades fitness en JF-002.
- No cambiar autenticación existente.
- No ejecutar migraciones destructivas ni resetear BD local.
- No crear remoto/push GitHub en esta etapa.
