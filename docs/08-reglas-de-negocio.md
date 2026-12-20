# 08 - Reglas de negocio

Las reglas se expresan de forma verificable y se relacionan con D01-D13. Cuando una regla depende de una decisión abierta, se marca como **pendiente de precisión**.

## Matriz de reglas

| ID    | Regla                                                                                                  | Decisión                 |
| ----- | ------------------------------------------------------------------------------------------------------ | ------------------------ |
| RN-01 | Modificar una rutina/version/plantilla no altera entrenamientos históricos ni series realizadas.       | D03.1, D03.2, D03.4, D07 |
| RN-02 | Una sesión realizada conserva sus datos originales; toda corrección crea trazabilidad (revisión).      | D07                      |
| RN-03 | Una serie precargada en UI no se considera completada hasta confirmación explícita.                    | D06.1, D08               |
| RN-04 | Una sustitución temporal durante entrenamiento afecta solo la sesión en curso.                         | D03.3                    |
| RN-05 | Push A y Push B (o variantes) pueden compartir ejercicios con objetivos independientes por plantilla.  | D03.4, D08               |
| RN-06 | Reordenar entrenamientos dentro de la misma semana no convierte automáticamente la semana en adaptada. | D04.6                    |
| RN-07 | Los descansos no cuentan como inasistencias.                                                           | D01, D05                 |
| RN-08 | Una inasistencia recuperada conserva su procedencia y se vincula a la ejecución real.                  | D05.1, D05.5             |
| RN-09 | Una sesión parcial acredita asistencia completa, pero la ejecución se mide aparte.                     | D06.2, D06.7, D13        |
| RN-10 | Registrar asistencia sin detalle no genera series, cargas, volumen ni marcas ficticias.                | D05.3, D06.3             |
| RN-11 | Los entrenamientos/series/ejercicios adicionales se distinguen de los previstos.                       | D06.6, D13               |
| RN-12 | Los movimientos normales de agenda se restringen a la misma semana.                                    | D04.3                    |
| RN-13 | Adelantar una sesión futura es excepción explícita y requiere decisión del usuario (extra o adelanto). | D04.5a                   |
| RN-14 | Una nueva rutina principal activa finaliza automáticamente la anterior al activarse.                   | D03.6                    |
| RN-15 | Los objetivos y versiones históricas deben conservarse y consultarse.                                  | D02.8, D03.2, D07        |
| RN-16 | La información personal pertenece al deportista; accesos externos son revocables y controlados.        | D12                      |

## Detalle por área

### Planificación y rutinas (D01-D03)

- D01: el usuario elige modo (semanal fija / ciclos / híbrida). Primero se define cantidad de días y luego días concretos.
- D01: dos sesiones en una fecha cuentan como un día de entrenamiento para la regla de días; la ejecución se registra por sesión.
- D01: una sesión programada sin asistencia no se convierte en descanso.
- D02.1: si la división no encaja, se ofrece reinicio semanal, rotación continua o distribución alternativa (decide usuario).
- D02.3: se puede duplicar, vincular o independizar sesiones. **Pendiente:** propagación de cambios futuros entre vinculadas. Nunca alterar ejecuciones pasadas.
- D02.6-D02.9: rutina con duración indefinida o fechas; programación futura con activación automática/manual; objetivos descriptivos por período; al finalizar prolongar/repetir/modificar/comenzar otra.
- D03.1: editar en planificador pregunta alcance (día concreto / resto de planificación; confirmar si "semana" es opción separada).
- D03.2: versiones consultables, comparables, restaurables y duplicables; restaurar no reescribe historial.
- D03.6: la rutina pendiente de confirmación no sustituye la vigente antes de activarse.

### Agenda y reprogramación (D04)

- D04.1: mover sesión a descanso deja origen en descanso si ya no tiene sesiones.
- D04.2: si destino tiene sesión pendiente, intercambiar automáticamente dentro de la misma semana. **Pendiente:** si hay varias sesiones en destino, cuál intercambiar.
- D04.3: movimientos ordinarios solo dentro de la misma semana.
- D04.4: reducir días permite elegir/omitir, usar otra rutina guardada o personalizar semana.
- D04.5: en descanso se puede entrenar libre, elegir sesión guardada o adelantar sesión de la semana siguiente.
- D04.5a: al adelantar sesión de próxima semana, preguntar si es extra independiente o adelanto excepcional. No duplicar ejecución.
- D04.6: semana habitual (verde) para intercambios, cambios de día, sustitución temporal, ajuste de pesos/reps, faltas o extras. Semana adaptada (azul) para reducción voluntaria de días planificados, cambio temporal de división o combinación temporal de rutinas. Faltas/extras se indican por separado.

### Asistencia (D05, D13)

- D05.2: al volver, preguntar por citas pasadas sin registro; quedan pendientes de confirmación. No generar falta automática por medianoche.
- D05.3: registro retrospectivo permite solo asistencia o entrenamiento completo.
- D05.4: no pedir motivos de falta.
- D05.5: conservar falta original, marcar recuperada y vincular ejecución real; contar una sola ejecución.
- D05.6: mostrar por separado cumplimiento de entrenamientos y cumplimiento de fechas originales.
- D13: separar asistencia, cumplimiento del plan, cumplimiento de fechas, sesiones completas/parciales, series, ejercicios, recuperaciones y extras.

### Ejecución y datos (D06, D07, D08, D09)

- D06.1: al finalizar, el usuario elige completo, parcial o pendiente aunque falten series.
- D06.2: sesión parcial cuenta como asistencia completa.
- D06.3: asistencia sin detalle permite declarar completo/parcial sin detalle; no inferir 0% o 100%.
- D06.4: pausa sin vencimiento; al volver ofrecer continuar/finalizar/descartar.
- D06.6: identificar series y ejercicios adicionales frente al objetivo.
- D07: correcciones sin límite de antigüedad, historial consultable, recálculo de estadísticas/récords afectados, papelera con restauración/eliminación definitiva.
- D08: precargar último entrenamiento comparable por serie; separar variantes/Push A-B; nunca autocompletar series.
- D09: kg/lb configurables, decimales, peso corporal, lastre, asistencia, unilateral, por tiempo, distinción carga por mancuerna/total, calentamientos separados.

### Sincronización y tiempo (D10, D11)

- D10: guardar cada serie en dispositivo y sincronizar con servidor; sin conexión; recuperar tras cierre; evitar duplicados; resolver conflictos.
- D11: zona horaria por usuario; lunes-domingo por defecto; inicio semanal configurable; instantes en UTC y presentación local; atribución inicial al día de inicio.

### Seguridad/propiedad (D12)

- D12: cuenta única con rol deportista/entrenador simultáneo (futuro). Acceso por profesional revocable y controlado en servidor. Aislamiento por titular. Historial del atleta preservado.

## Casos límite a respetar en diseño

- Sesión cruza medianoche (D11): atribuir al día local de inicio.
- Dos sesiones mismo día (D01): cuentan como un día planificado; dos ejecuciones/sesiones registrables.
- Entrenamiento libre en descanso (D04.5): no altera plantilla.
- Extra de próxima semana (D04.5a): no duplica ejecución; según elección conserva o libera cita futura.
- Asistencia sin detalle (D05.3/D06.3): crea presencia sin métricas ficticias.
- Corrección histórica (D07): recalcular métricas derivadas afectadas.

## Addendum JF-004 (reglas incorporadas)

- **RN-17 (D03.1):** alcance de edición explícito: solo ese día / solo esa semana / resto de la planificación.
- **RN-18 (D01):** MVP soporta semanal fija e híbrida; ciclos personalizados quedan modelados pero diferidos.
- **RN-19 (D04.2):** si el destino contiene varias sesiones, el usuario elige cuál intercambiar.
- **RN-20 (D04.5a):** adelantar sesión futura es excepción explícita: extra o adelanto liberando fecha original; nunca duplicar ejecución.
- **RN-21 (D05):** no registrar ausencia automática por medianoche; preguntar al volver. No solicitar motivos.
- **RN-22 (D07):** entrenamientos eliminados van a papelera 30 días; restauración o eliminación definitiva con confirmación.
- **RN-23 (D10):** conflictos compatibles se combinan automáticamente; conflicto incompatible sobre mismo dato requiere resolución manual.
- **RN-24 (D09):** almacenar valor original + unidad; no usar FLOAT para cargas.

## Ajustes JF-004.1 / JF-004.2

- RN-24 **Unicidad con soft-delete (DB-008):** constraints de unicidad activa deben ignorar filas soft-deleted (índice parcial SQLite / estrategia equivalente MySQL).
- RN-25 **Historial comparable (DB-009):** comparar progreso solo con mismo ejercicio, sesiones no eliminadas, series válidas/completadas según métrica, y conversión de unidad solo en lectura.
- RN-26 **Sync idempotente (DB-011):** operaciones offline llevan `client_operation_id`; delete/restore compiten por intención explícita más reciente y auditoría.

- RN-27 **Precisión carga (DB-012):** almacenar `*_weight_milli` entero escalado x1000 + unidad; entrada admite coma/punto y máximo 3 decimales; NULL distinto de 0; negativos inválidos para carga.
- RN-28 **Purga definitiva (DB-013):** purga transaccional borra sets/ejercicios/revisiones sensibles/payloads personales; no conserva before/after de entrenamiento; solo tombstone mínimo no personal si aplica.
