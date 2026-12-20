# 05 — Backlog inicial (MVP)

Fuente funcional: `Maestro-v1.txt`, `Revision-MVP.md`, `Trazabilidad-MVP.md` (D01–D13 aprobados como referencia; propuestas abiertas se marcan como pendientes).

## Leyenda

- Estado: `PENDIENTE` / `EN_CURSO` / `BLOQUEADO` / `HECHO`
- Prioridad: `P0` crítica MVP, `P1` necesaria para cerrar MVP

## Backlog por etapas

| ID     | Prioridad | Estado    | Descripción                                                                                   | Dependencias  | Criterio de aceptación base                                   |
| ------ | --------- | --------- | --------------------------------------------------------------------------------------------- | ------------- | ------------------------------------------------------------- |
| JF-001 | P0        | HECHO     | Diagnóstico de entorno y referencia técnica                                                   | -             | Informe verificable del entorno                               |
| JF-002 | P0        | EN_CURSO  | Validar base existente, documentar y dejar repo Git local listo                               | JF-001        | Base funcional + docs + commit inicial validado               |
| JF-003 | P0        | PENDIENTE | Ajustes de branding/base UI mínimos (nombre JustFit visible donde corresponda, sin rediseño)  | JF-002        | Cambios mínimos, build/tests OK                               |
| JF-004 | P0        | PENDIENTE | Diseño de modelo de dominio MVP (usuarios, ejercicios, rutinas, sesiones, series, calendario) | JF-002        | Modelo y migraciones revisadas (sin implementar lógica extra) |
| JF-005 | P0        | PENDIENTE | Catálogo de ejercicios personalizado (T04)                                                    | JF-004        | CRUD básico + aislamiento por usuario + pruebas               |
| JF-006 | P0        | PENDIENTE | Divisiones/planificación semanal base (T05)                                                   | JF-005        | Configurar semana y validar duplicados/incompatibilidades     |
| JF-007 | P0        | PENDIENTE | Editor de rutina y versionado básico (T06/D03)                                                | JF-006        | Versionar/publicar/restaurar sin tocar historial              |
| JF-008 | P0        | PENDIENTE | Agenda automática y estados (T07/D05/D13)                                                     | JF-007        | No duplicar citas; distinguir descanso/ausencia/omisión       |
| JF-009 | P0        | PENDIENTE | Registro de entrenamiento en vivo (T08/D06/D10 parcial local)                                 | JF-008        | Guardado progresivo y recuperación básica                     |
| JF-010 | P0        | PENDIENTE | Cierre de sesión y asistencia (T09/D05/D06)                                                   | JF-009        | Cierre idempotente; parcial/completo/pendiente                |
| JF-011 | P0        | PENDIENTE | Historial y precarga (T10/D08)                                                                | JF-010        | Historial por fecha y precarga sin autocompletar series       |
| JF-012 | P0        | PENDIENTE | Correcciones auditables (T11/D07)                                                             | JF-011        | Edición con historial y recálculo                             |
| JF-013 | P0        | PENDIENTE | Reprogramación/intercambio (T12/D04)                                                          | JF-008,JF-010 | Intercambios válidos y reglas de misma semana                 |
| JF-014 | P1        | PENDIENTE | Inicio personal/resumen (T13)                                                                 | JF-011,JF-013 | Resumen diario coherente con estados                          |
| JF-015 | P0        | PENDIENTE | Validación integral MVP (T14)                                                                 | JF-012,JF-014 | Recorrido completo con evidencia                              |

## Acuerdos D01–D13 (referencia funcional)

### Aprobados (base de diseño)

- **D01:** planificación semanal fija, por ciclos o híbrida (usuario elige). Primero días totales, luego días concretos. Descansos automáticos en días sin entrenamiento; sesión programada sin asistencia no se convierte en descanso. Múltiples sesiones por día. Varias rutinas guardadas, una principal, combinar sesiones de rutinas distintas conservando procedencia.
- **D02:** distribución flexible al no encajar (reinicio/rotación/alternativa). Plantilla completa sugerida o estructura vacía. Duplicar/vincular/independizar sesiones (propagación futura pendiente). Divisiones reutilizables. Horizonte semanal prioritario; bloques mensuales/trimestrales/semestrales con énfasis. Rutina indefinida o con fechas; programación futura con activación automática/manual; objetivos descriptivos por período; prolongar/repetir/modificar/comenzar otra al finalizar.
- **D03:** edición con alcance (día/semana/resto, confirmar granularidad). Versiones consultables/comparables/restaurables/duplicables. Sustitución en entrenamiento solo afecta sesión en curso. Editar una sesión no propaga a otras. Archivar/restaurar/eliminar plantillas conservando historial. Nueva rutina principal finaliza la anterior al activarse.
- **D04:** mover a descanso deja origen en descanso si queda vacío. Si destino tiene pendiente se intercambia (precisar si hay varias). Movimientos ordinarios solo dentro de la misma semana. Para reducir días: elegir/usar otra rutina/personalizar. En descanso: entrenar libre, elegir guardada o adelantar próxima (extra o adelanto con reglas). Clasificación visual semanal según reglas aprobadas.
- **D05:** confirmar inasistencias al volver (sin falta automática por medianoche). Intercambiar sesión perdida/realizada conservando plan y fecha de falta. Registro retrospectivo: solo asistencia o entrenamiento completo. No pedir motivos de falta. Conservar falta original, marcar recuperada y vincular ejecución real. Mostrar cumplimiento de entrenamientos y de fechas originales por separado.
- **D06:** cierre completo/parcial/pendiente elegido por usuario. Parcial cuenta como asistencia completa; separar presencia y ejecución. Asistencia sin detalle no infiere porcentajes. Pausas sin vencimiento con reanudación. Guardado progresivo local+servidor con recuperación/sincronización/control de conflictos. Identificar series/ejercicios adicionales vs plan.
- **D07:** correcciones sin límite de antigüedad, historial consultable, recálculo de estadísticas/récords afectados, papelera con restauración/eliminación definitiva. Editar fechas, ejercicios, series, pesos, repeticiones y asistencia. En coaching, profesional propone y titular aprueba.
- **D08:** precargar por serie el último entrenamiento comparable; separar variantes y Push A/B con objetivos distintos; mostrar sesiones antiguas; nunca autocompletar series.
- **D09:** kg/lb configurables, decimales, peso corporal, lastre, asistencia, ejercicios unilaterales y por tiempo; distinguir carga por mancuerna y total; calentamientos separados; conversión de unidades conservando carga.
- **D10:** guardar cada serie en dispositivo y sincronizar con servidor; registro sin conexión; recuperar tras cierre; evitar duplicados; resolver conflictos entre dispositivos.
- **D11:** zona horaria por usuario; lunes-domingo por defecto; inicio semanal configurable; instantes en UTC y presentación local; atribución inicial al día de inicio.
- **D12:** cuenta única con rol deportista/entrenador simultáneo; acceso por profesional revocable y controlado en servidor; aislamiento por titular; historial del atleta; administración independiente.
- **D13:** separar asistencia, cumplimiento del plan y de fechas, sesiones completas/parciales, series, ejercicios, recuperaciones y extras.

### Pendientes de precisión (no bloquear JF-002)

- D01: orden de entrega de modalidades; selección de días en ciclos no semanales; alcance de resaltado; cambios a mitad de semana; recuperación de sesión pasada.
- D02.3: propagación de cambios futuros entre sesiones vinculadas.
- D02.5: duración libre de secuencia; automatización de recomendaciones (no acordada).
- D02/D03: opción "semana" como alcance separado al editar.
- D03: comportamiento cuando la rutina anterior venció y la siguiente espera confirmación.
- D04.2: cuál sesión intercambiar si hay varias en destino.
- D04.5a/D04.6: casos de activación exacta de color "semana adaptada" en algunos escenarios.
- D05: confirmación final del ejemplo Pull/Legs y significado exacto de "día 2" en narrativa.
- D10: estrategia técnica concreta de sincronización/conflictos.

## Próxima tarea recomendada

**JF-003 (propuesta):** ajustes mínimos de branding/base visibles (nombre JustFit en UI base) y limpieza documental menor, sin tocar dominio ni auth. Requiere confirmación antes de iniciar.
