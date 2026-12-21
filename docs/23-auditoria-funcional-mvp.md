# JF-018 · Auditoría funcional del MVP

**Resultado inicial de JF-018** — Auditoría completada sobre `38effb5`. Quedan seis observaciones abiertas. La primera prioridad es que las vistas coincidan al consultar una asistencia corregida. Esta etapa añade pruebas y documenta resultados sin cambiar el comportamiento de la aplicación.

Las seis observaciones se abordaron en el [cierre de JF-019](#cierre-de-jf-019). Se conserva el diagnóstico original como referencia.

## Método y alcance

Se revisaron las decisiones del [backlog](05-backlog.md), los flujos implementados y sus pruebas. Se usaron cuentas ficticias, SQLite de pruebas y Chrome. De ocho comprobaciones HTTP exploratorias, tres pasaron y se incorporaron a [TrainingJourneyTest](../tests/Feature/TrainingJourneyTest.php). Las otras cinco divergieron de la expectativa inicial y se documentan abajo, junto con una observación adicional de navegador. La suite habitual no comprueba que estos seis puntos estén resueltos.

| Decisión | Qué se revisó                                                                | Resultado y límites                                                                                                                                                                               |
| -------- | ---------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| D01–D03  | Catálogo, plantillas, versiones, distribución y alcance de cambios           | Se puede planificar por semanas y conservar objetivos de versiones anteriores. Se revisó la edición por día y período. Queda A04. Los ciclos libres no semanales quedan fuera de esta validación. |
| D04–D05  | Mover, intercambiar, adelantar, marcar ausencia y recuperar                  | A05 y A07 verifican el crédito sin duplicados. La fecha corregida presenta la discrepancia A01.                                                                                                   |
| D06–D07  | Registro, pausa, cierre parcial o completo, edición, papelera y restauración | Se verificó la restauración como sesión libre y su efecto en Inicio. No se ejecutó una purga real.                                                                                                |
| D08–D09  | Referencias anteriores, carga, unidades, series pendientes y confirmadas     | A08 distingue cero de dato ausente. Ver A03 y A04.                                                                                                                                                |
| D10      | Guardado progresivo, reconexión, pestañas y conflictos de versión            | Chrome cubre una sesión ya abierta. A08 protege el cierre. No se garantiza iniciar desde cero sin red ni recuperar una cola si se borran los datos del navegador.                                 |
| D11      | Perfil, calendario, zona y preferencias                                      | A02, A06 y A09. Se mantiene la cuadrícula anual de lunes a domingo.                                                                                                                               |
| D12      | Acceso y aislamiento por titular                                             | Se revisaron las pruebas de acceso entre cuentas. Los permisos profesionales y una auditoría de seguridad completa quedan fuera del alcance.                                                      |
| D13      | Asistencia, cumplimiento, extras, actividad y volumen                        | A05, A07 y A08 pasan. A01 afecta a la representación mensual.                                                                                                                                     |

## Hallazgos y criterios de aceptación para JF-019

Datos base para A01–A08. Cuenta en America/Santiago, semana desde el lunes, dos semanas desde el 4 de enero de 2027, Push A cada lunes, dos series de press a 50 kg.

### A01 · Alta · El mes marca asistencia en el día planificado tras una corrección

Cerrar el entrenamiento del lunes 4 sin detalle de series. El martes 5 corregir la fecha a ese día en Historial. Inicio devuelve el día 5 y cero sesiones en fecha. La actividad anual registra una sesión el 5 y ninguna el 4. En cambio, el marcador mensual de `/calendar` conserva `present_no_detail` con `scheduled_date=2027-01-04`.

El mes debe mostrar asistencia el 5 y conservar el objetivo original del 4 sin marcarlo como asistencia. Comprobar también el cambio de mes y que se cuenta una sola sesión.

### A02 · Media · Inicio y Calendario abren semanas distintas

El domingo 10 cambiar el inicio semanal de lunes a domingo y volver a entrar. Inicio devuelve `summary.start=2027-01-10` y Calendario devuelve `start=2027-01-04` por el plan existente. Definir cómo se presenta el intervalo del plan frente a la preferencia actual. Mostrar los rangos de forma explícita y conservar las fechas y créditos históricos.

### A03 · Baja · Coma decimal en la petición directa

Enviar una serie de ocho repeticiones mediante `PATCH /workouts/{id}` con peso de texto `52,125` en kg. El servidor responde 422. Chrome en es-CL y en-US normalizó la entrada a `52.125` y tras recargar conservó los 52,125 kg. No se reprodujo pérdida de precisión en la interfaz. Aclarar el contrato de RN27 y probar ambos separadores en la frontera que los acepte, rechazando formatos ambiguos.

### A04 · Decisión pendiente · Referencias entre versiones

Cerrar Push A con 52 kg × 8. Cambiar solo la meta de carga a 60 kg y planificar el 18 de enero con la versión nueva. El objetivo es 60000 milésimas, pero falta la referencia anterior de 52000. La comparación depende del identificador de plantilla. Decidir si una serie equivalente debe conservar su referencia entre versiones. En tal caso, usar una identidad estable sin mezclar Push A, Push B ni variantes por coincidencia de nombre.

### A06 · Media · Zona de la cuenta ausente en Progreso

Comparar las propiedades Inertia de `/dashboard` y `/progress`. Solo la primera devuelve `calendarSettings.timezone=America/Santiago`. Progreso puede usar el mes del dispositivo. Se confirmó la ausencia de la propiedad. El desfase visible es un riesgo pendiente de reproducir. Probar el límite de mes con dispositivo en UTC y cuenta en Santiago a las 01:30 UTC del 1 de febrero de 2027.

### A09 · Baja · Mostrar segundos

Desactivar «Mostrar segundos en las duraciones», guardar y recargar. Chrome conserva la casilla desactivada y el contador del entrenamiento sigue mostrando segundos, por ejemplo `00:00:02`. Aplicar la preferencia al formato sin perder precisión en los datos, o aclarar qué duraciones controla.

## Pruebas permanentes añadidas

- **A05**. Registrar ausencia, vincular una sesión libre, enviarla a la papelera y restaurarla como libre. Al volver a vincularla, las extras pasan de una a cero y el cumplimiento de cero a uno.
- **A07**. Adelantar el lunes 11 al miércoles 6. La semana de ejecución conserva 0/1 y registra actividad el 6. La original conserva 1/1 con cero en fecha.
- **A08**. Confirmar 0 kg × 8, dejar otra serie pendiente y cerrar. Un envío tardío de 90 kg recibe 409. Se conservan dos operaciones, una serie confirmada, volumen cero y una serie sin carga registrada.

Para repetir las comprobaciones automáticas con las dependencias instaladas, ejecutar `npm run build`, `php artisan test tests/Feature/TrainingJourneyTest.php` y `composer ci:check`. Los escenarios exploratorios abiertos tienen pasos manuales arriba. La revisión en Chrome no cubre Safari, Firefox ni dispositivos físicos.

## Cierre de JF-019

- **A01**. El marcador mensual usa la fecha registrada, incluso al cambiar de mes. El plan y su fecha objetivo se conservan en la agenda semanal.
- **A02**. Inicio y Calendario respetan los límites de una semana ya planificada. Calendario advierte cuando difieren de la preferencia actual, que se aplica cuando no hay plan.
- **A03**. El registro de series admite coma o punto decimal con un máximo de tres decimales. Se rechazan los separadores mezclados.
- **A04**. Para mostrar la carga previa se recorren las versiones de origen de la misma rutina mientras coincidan el nombre y la posición de la sesión. También deben coincidir posición del ejercicio, ejercicio, variante, modo de registro, número y propósito de la serie. Renombrar o mover una sesión interrumpe la comparación. No se infiere identidad entre rutinas distintas.
- **A06**. Progreso recibe la zona horaria de la cuenta. Chrome comprueba el cambio de año en UTC mientras en Santiago sigue siendo diciembre.
- **A09**. El cronómetro muestra horas y minutos o añade segundos según la preferencia. Los datos de duración conservan su precisión.

Las regresiones se comprueban en [TrainingJourneyTest](../tests/Feature/TrainingJourneyTest.php) y el [recorrido de Chrome](../tests/Browser/training.test.mjs). No se requieren migraciones.
