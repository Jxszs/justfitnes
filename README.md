# JustFit

Aplicación web responsive para planificar y registrar entrenamientos, con seguimiento del progreso y base para nutrición/coaching en fases posteriores.

> **Principio:** Planifica con estructura. Entrena con libertad. Progresa con datos.

## Estado

- **Última etapa completada:** JF-029 · Tarjetas de metas y rutina en Inicio.
- **JF-028 completada:** [MVP de recuperación personal](docs/28-recuperacion-personal.md).
- **JF-027 completada:** [MVP de nutrición personal](docs/27-nutricion-personal.md).
- **JF-025 completada:** [MVP de entrenador](docs/26-mvp-entrenador.md).
- **JF-021 completada:** [Preparación para producción](docs/25-preparacion-produccion.md). JF-022 queda aplazada.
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
- [`docs/13-diseno-base-de-datos.md`](docs/13-diseno-base-de-datos.md)
- [`docs/14-diccionario-datos.md`](docs/14-diccionario-datos.md)
- [`docs/15-relaciones-integridad.md`](docs/15-relaciones-integridad.md)
- [`docs/16-indices-rendimiento.md`](docs/16-indices-rendimiento.md)
- [`docs/17-versionado-historial.md`](docs/17-versionado-historial.md)
- [`docs/18-diagramas-entidad-relacion.md`](docs/18-diagramas-entidad-relacion.md)
- [`docs/19-validacion-modelo-datos.md`](docs/19-validacion-modelo-datos.md)
- [`docs/20-estrategia-migraciones.md`](docs/20-estrategia-migraciones.md)
- [`docs/21-auditoria-modelo-datos.md`](docs/21-auditoria-modelo-datos.md)
- [`docs/22-cierre-diseno-base-datos.md`](docs/22-cierre-diseno-base-datos.md)
- [`docs/diagramas/justfit-database.html`](docs/diagramas/justfit-database.html) (visor local documental)

## Notas

- No usar migraciones destructivas en BD local.
- No commitear `.env` ni archivos SQLite locales.
- Ver `docs/` para decisiones y alcance del MVP.

## JF-005 · Interfaz base

Con Herd activo, abre [JustFit](http://justfitnes.test). Usa `npm run dev` durante el desarrollo o `npm run build` para compilar. El inicio muestra la semana actual. Las vistas deportivas son estados vacíos hasta conectar cada módulo. El tema Performance es provisional.

## JF-006 · Perfil deportivo

Ejecuta `php artisan migrate` para crear las tablas de perfil y preferencias. En [Perfil deportivo](http://justfitnes.test/settings/sports) puedes cambiar el saludo, el inicio de semana y la zona horaria. Antes del primer guardado se usa la zona del navegador. Las unidades y la opción de segundos quedan disponibles para los módulos de registro.

## JF-007 · Ejercicios

Ejecuta `php artisan migrate` antes de abrir [Ejercicios](http://justfitnes.test/exercises). La migración incluye grupos musculares y equipos. Cada usuario puede empezar desde cero o adaptar uno de ocho ejemplos. Los nombres se reservan también al archivar. Para reutilizarlos, recupera el ejercicio desde Archivados. Quitar una variante conserva su identificador si se vuelve a añadir con el mismo nombre.

## JF-008 · Rutinas y plantillas

Ejecuta `php artisan migrate` y abre [Mis rutinas](http://justfitnes.test/routines). Elige una estructura o copia sesiones de otra rutina. Los objetivos de cada ejercicio se aplican a todas sus series y son independientes por sesión. Puedes guardar borradores vacíos. Para activar una rutina, completa las sesiones sin archivar. Activar otra principal finaliza la anterior.

Puedes activar una rutina manualmente dentro de su período o programarla para que se active automáticamente desde la fecha de inicio. Mantén el programador de Laravel activo con `php artisan schedule:work` en Herd. Se comprueban activaciones y vencimientos cada minuto en la zona de la cuenta (UTC por defecto). También puedes ejecutar `php artisan routines:expire` para procesarlos inmediatamente.

El historial permite comparar, copiar o restaurar versiones. Restaurar requiere guardar de nuevo y conserva las versiones anteriores. El calendario semanal se aborda en JF-009.

## JF-009 · Planificación semanal

Ejecuta `php artisan migrate` antes de abrir [Calendario](http://justfitnes.test/calendar). Crea una rutina con sesiones y ejercicios disponibles. Selecciona entre uno y siete días y un período de hasta 26 semanas. La primera semana solo permite fechas desde hoy. Para planificar semanas completas, empieza en la siguiente.

La distribución reinicia, rota o repite tu propuesta personalizada. El modo híbrido permite mezclar rutinas. Hasta cuatro sesiones por día cuentan como una fecha. Los días sin sesiones dentro del plan son descansos. El inicio muestra las sesiones de hoy.

Editar día permite cambiar esa fecha o el mismo día semanal hasta el final del período. Editar semana solo cambia la semana visible. Reducir los días o usar otra rutina marca la semana en azul. Reordenar las sesiones de la misma rutina mantiene el verde. El plan guarda la versión y los objetivos originales. No se sobrescriben períodos existentes ni sesiones iniciadas.

## JF-010 · Calendario y reprogramación

Ejecuta `php artisan migrate`. En [Calendario](http://justfitnes.test/calendar), abre la vista mensual para elegir una semana. Las marcas verdes y azules indican la programación habitual y adaptada. El signo + identifica extras. La asistencia corresponde a JF-012.

En una semana guardada, usa Reprogramar para mover una sesión pendiente a un descanso o intercambiarla con otra sesión de esa semana. Elige una si hay varias. Al mover a descanso se conserva la hora de origen. En un intercambio se conservan los horarios de las fechas. Cambios de agenda muestra los movimientos sin reemplazar los objetivos originales.

En un descanso puedes programar una sesión libre, una plantilla guardada o una sesión ordinaria de la semana siguiente. Extra crea una copia independiente y conserva la cita futura. Adelanto traslada la sesión y libera su fecha. Los cambios de agenda no registran entrenamientos realizados.

## JF-011 · Registro y guardado progresivo

Ejecuta `php artisan migrate` y compila con `npm run build`. Desde Inicio puedes registrar una sesión libre, iniciar las citas de hoy o retomar un entrenamiento pendiente. Calendario también permite abrir las sesiones programadas. La pausa no caduca. Dejar pendiente pausa el reloj. Completo y parcial conservan solo las series confirmadas como realizadas. Descartar libera la cita.

Cada edición de serie se guarda primero en el navegador. La aplicación reintenta el envío mientras el registro está abierto y lo recupera al reabrirlo en la misma cuenta, dispositivo y dirección web. Espera la confirmación del servidor antes de cambiar de dispositivo. Si hay un conflicto, descarga las operaciones pendientes antes de recargar. No borres los datos del navegador mientras haya cambios sin enviar.

Para abrir la aplicación, iniciar una sesión o confirmar cambios de estructura se necesita conexión. La sincronización offline completa y la combinación de conflictos quedan para JF-014. La asistencia se gestiona por separado en JF-012.

## JF-012 · Asistencia y recuperación

Ejecuta `php artisan migrate`. Los entrenamientos completos y parciales anteriores aportan asistencia. En Inicio, revisa las fechas pendientes. En Calendario puedes confirmar una falta, registrar presencia sin detalle o introducir el entrenamiento de un día anterior. Una cita pasada queda pendiente hasta tu respuesta. Solo se pueden reorganizar citas pendientes de la misma semana.

Desde una falta confirmada, elige un día posterior en una semana guardada o vincula un entrenamiento libre posterior. La recuperación cuenta únicamente al terminarla o confirmar presencia. Puedes cancelarla antes de comenzar desde la cita original. Las sesiones preexistentes del destino se conservan.

Los indicadores usan las sesiones del plan original de la semana, sin extras ni citas de recuperación duplicadas. Las parciales y recuperadas cuentan como cumplidas. En fecha original exige asistencia ese día. Las sesiones sin detalle no generan series ni cargas.

## JF-013 · Historial y correcciones

Ejecuta `php artisan migrate`. En Historial puedes filtrar entrenamientos, corregir sesiones y series, consultar los valores anteriores y posteriores y revisar asistencias sin detalle. Las correcciones actualizan los indicadores sin cambiar la plantilla.

La papelera excluye el entrenamiento de las estadísticas. Si la cita se ocupó, puedes restaurarlo como libre. La eliminación definitiva requiere confirmación. Para procesar vencimientos de 30 días, mantén activo el programador de Laravel (`php artisan schedule:work` en local). La tarea diaria ejecuta `php artisan workouts:purge-expired`.

## JF-014 · Sincronización offline

Abre el entrenamiento con conexión y carga los ejercicios y series que usarás. Si pierdes la señal puedes seguir registrando las series cargadas y notas, confirmar o finalizar. El cierre queda pendiente y conserva la hora indicada por el dispositivo si está dentro del intervalo válido. Iniciar sesiones, abrir páginas, pausar, añadir series y cambiar ejercicios requieren conexión.

El navegador guarda la cola en localStorage por cuenta y entrenamiento. Usa un dispositivo de confianza. No borres los datos del sitio mientras haya pendientes. Con la sesión abierta se reintenta al recuperar la conexión y cada 12 segundos. Si cierras la página, vuelve a Inicio con conexión en el mismo navegador y cuenta y abre el aviso para sincronizar o descargar el borrador.

Los cambios independientes se combinan. Si difieren dos ediciones del mismo campo, elige qué valor conservar. Se revisan juntas la carga y su unidad. Si el entrenamiento se cerró en otro dispositivo, descarga la copia y revisa las correcciones en Historial. No se reabre ni se restaura automáticamente. El descarte local elimina solo el borrador de este navegador.

Las pruebas de combinación se ejecutan con `npm run check` (Node 22.6 o posterior con soporte para TypeScript).

## JF-015 · Dashboard con datos reales y actividad anual

Inicio separa días activos, asistencias y ejecución de la semana. Una parcial acredita asistencia. Las recuperaciones acreditan la semana del plan original y marcan actividad en el día real. Las sesiones libres sin recuperación cuentan como extras. Las series de trabajo confirmadas determinan los ejercicios realizados por sesión y el volumen en kg, con la misma conversión que Historial. Los cambios locales pendientes se reflejan tras sincronizarse.

En Calendario cada columna representa una semana de lunes a domingo. El gris indica que no hay asistencia registrada. Los cuatro tonos violetas corresponden a 0–4, 5–9, 10–14 y 15 o más series de trabajo confirmadas. Selecciona un punto para consultar su semana. Puedes usar las flechas del teclado y pulsar Intro. La vista mensual conserva los estados de planificación.

## JF-016 · Pruebas integrales

Ejecuta `npm install` y `npm run build` antes de `composer ci:check`. El mismo flujo de GitHub Actions incluye las pruebas de navegador. Requiere Chrome instalado, Node 22 actualizado y PHP con SQLite. Playwright Core usa el Chrome del equipo.

- `php artisan test --filter=TrainingJourneyTest` recorre perfil, catálogo, rutina, agenda, cambio de día, medianoche en Santiago, pausa, reintentos, historial, métricas y precarga. También comprueba una recuperación entre semanas, la papelera y el aislamiento entre cuentas.
- `npm run test:browser` inicia Laravel en una dirección local temporal con datos ficticios. Dos contextos de Chrome simulan dispositivos distintos. El recorrido comprueba cambios concurrentes, desconexión, cierre de pestaña, recuperación y coherencia del volumen. Verifica las 366 fechas de 2028 y la navegación del calendario a 390 y 1366 píxeles de ancho.

Las pruebas de Laravel usan SQLite en memoria. El navegador usa una base temporal independiente que se elimina al terminar. El recorrido utiliza la última compilación, incluso si Vite está en ejecución.

## JF-017 · Refinamiento visual

Desde Inicio puedes abrir una fecha de la semana o empezar el entrenamiento del día. El indicador circular representa las sesiones cumplidas del plan original. Si no hay sesiones previstas, muestra los días activos de la semana.

Progreso permite consultar períodos de seis meses y alternar entre días de asistencia, series de trabajo y volumen en kg. Las mejores cargas y los acumulados utilizan los mismos registros que Historial. Los períodos mensuales se calculan según las fechas locales registradas y excluyen la papelera.

El recorrido de Chrome comprueba Inicio, Progreso, Rutinas, Ejercicios, Historial y Calendario a 320, 768 y 1366 píxeles, además del registro offline a 390 píxeles.

## JF-018 · Auditoría funcional del MVP

El [informe de auditoría](docs/23-auditoria-funcional-mvp.md) recoge seis observaciones abiertas y tres pruebas nuevas de recuperación, adelanto y guardado tardío. JF-019 aborda las seis observaciones.

## JF-019 · Correcciones de la auditoría del MVP

La vista mensual usa la fecha real de asistencia. Inicio respeta las semanas guardadas. Progreso usa la zona de la cuenta y el cronómetro respeta la opción de mostrar segundos. El registro admite pesos con coma o punto decimal. Las referencias de carga se conservan entre versiones comparables según los [criterios de JF-019](docs/23-auditoria-funcional-mvp.md#cierre-de-jf-019).

## Cierre funcional del MVP personal

Quitar una serie pendiente requiere conexión y conserva el objetivo programado. Inicio muestra ejercicios del plan completados y series confirmadas frente al objetivo en sesiones con detalle. Las extras y las asistencias sin detalle se muestran por separado. Calendario muestra el objetivo y la fecha de término del bloque. Desde la última semana se puede abrir la siguiente y planificar otro bloque con la misma rutina, editar sus objetivos en Rutinas o elegir otra. Los ciclos personalizados no semanales quedan para después del MVP.

## JF-023 · Rendimiento por ejercicio

Desde Progreso, abre Rendimiento por ejercicio y selecciona el ejercicio y su variante. La comparación muestra hasta doce entrenamientos por sesión comparable. Usa las series de trabajo confirmadas, excluyendo calentamientos y papelera. Los récords de carga y repeticiones consultan todo el historial y enlazan a su sesión.

Cada grupo conserva la sesión de origen y su posición, el modo de registro, el tipo y alcance de carga y el lado. Las versiones se comparan cuando conservan el nombre y la posición de la sesión a lo largo de su cadena de origen. Las sesiones libres forman grupos propios. La carga de las gráficas se convierte a kg. El récord conserva la unidad registrada. El volumen usa la fórmula de Historial y compara la misma modalidad de carga.

## JF-024 · Detección de estancamientos

En Rendimiento por ejercicio, cada grupo comparable tiene una evaluación propia. Se usan los cinco días distintos más recientes con series de trabajo confirmadas dentro de los últimos 56 días. La muestra debe abarcar al menos 21 días y su sesión más reciente debe tener como máximo 21 días. Entrenar dos veces el mismo día aporta una sola observación.

Con carga externa o lastre, se elige la serie de mayor carga registrada en kg de cada día y, si hay empate, la de más repeticiones. La comparación utiliza carga y repeticiones de esa misma serie. Las cargas se consideran equivalentes cuando difieren en hasta 0,25 kg. Con peso corporal se usan las repeticiones. Los calentamientos, las sesiones abiertas, la papelera y las modalidades por tiempo, distancia o asistencia quedan fuera de la evaluación.

La señal «Posible estancamiento» requiere las mismas repeticiones y una diferencia de carga de hasta 0,25 kg entre todas las observaciones. Se muestra «Progreso observado» si la última mejora frente a la primera y mantiene o supera a las intermedias. Las caídas y los intercambios entre más peso y menos repeticiones se muestran como rendimiento variable. Puedes desplegar las series evaluadas para revisar el dato original en Historial.

## JF-026 · Divisiones, plantillas y continuidad

En Mis rutinas, elige PPL, Torso / Pierna, Arnold Split, Bro Split, Full body, PPL + Upper/Lower o Personalizada. Cada división admite una estructura vacía o una plantilla con ejercicios. La plantilla añade al catálogo solo los ejercicios que faltan, propone series y rangos de repeticiones y deja las cargas libres. Puedes ajustar el resultado antes de guardar.

En Continuidad de la rutina puedes prolongarla hasta una nueva fecha, repetir su contenido en un borrador con fechas sugeridas, modificar una copia para el siguiente bloque o empezar otra rutina. Prolongar una rutina finalizada la deja disponible como borrador. Las citas que ya estaban guardadas conservan sus objetivos. Planifica las semanas nuevas desde Calendario. La última semana ofrece un enlace a Continuidad y otro a la semana siguiente.

La activación automática requiere fecha de inicio y ejercicios disponibles. Si varias rutinas automáticas están listas, se activa la de inicio más reciente. Las demás que ya eran elegibles por fecha quedan para confirmación manual. La rutina principal anterior finaliza al activar la nueva.

## JF-029 · Metas y rutina en Inicio

Inicio muestra las calorías, el agua y las horas de sueño del día según la zona de la cuenta. Cada tarjeta compara el total con la meta definida en Nutrición o Recuperación, según corresponda. Si superas la meta, el anillo se llena y el porcentaje mantiene el valor real. La tarjeta de rutina muestra el cumplimiento semanal y enlaza al Calendario.
