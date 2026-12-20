# 05 - Backlog

Fuente funcional: `Maestro-v1.txt`, `Revision-MVP.md`, `Trazabilidad-MVP.md` (D01-D13 aprobados como referencia; decisiones abiertas marcadas como pendientes).

## Leyenda

- Estado: `PENDIENTE` / `EN_CURSO` / `BLOQUEADO` / `HECHO`
- Prioridad: `P0` crítica MVP, `P1` necesaria para cerrar MVP

## Backlog por etapas

| ID       | Prioridad | Estado                                  | Descripción                                                  | Dependencias           | Criterio de aceptación base                                                                                     |
| -------- | --------- | --------------------------------------- | ------------------------------------------------------------ | ---------------------- | --------------------------------------------------------------------------------------------------------------- |
| JF-001   | P0        | HECHO                                   | Diagnóstico de entorno y referencia técnica                  | -                      | Informe verificable del entorno                                                                                 |
| JF-002   | P0        | HECHO                                   | Validación de base existente, documentación y repo Git local | JF-001                 | Base funcional + docs + commit inicial validado                                                                 |
| JF-003   | P0        | HECHO                                   | Arquitectura modular y modelo de dominio (documentación)     | JF-002                 | Arquitectura, módulos, reglas, estados y docs coherentes; sin cambios funcionales                               |
| JF-004   | P0        | HECHO (diseño, pendiente aprobación)    | Modelo relacional y diccionario de datos                     | JF-003                 | ERD/diccionario/índices/integridad/validación conceptual documentados; sin migraciones                          |
| JF-004.1 | P0        | HECHO (auditoría/corrección documental) | Auditoría y corrección del modelo relacional                 | JF-004                 | DB-001..DB-011 resueltos, diccionario por columna, ERD/índices/validación/visores actualizados; sin migraciones |
| JF-004.2 | P0        | PENDIENTE (aprobación final)            | Aprobación final del modelo físico antes de migraciones      | JF-004.1               | Jesús aprueba explícitamente el modelo corregido para iniciar migraciones                                       |
| JF-005   | P1        | PENDIENTE                               | Identidad visual y tokens UI (branding base)                 | JF-003                 | Guía visual mínima y tokens Tailwind/documentados; sin rediseño funcional                                       |
| JF-006   | P1        | PENDIENTE                               | Diseño de interfaces responsive (flujos MVP)                 | JF-004, JF-005         | Wireframes/flujos móvil-tablet-escritorio para planificación/registro/historial                                 |
| JF-007   | P0        | PENDIENTE                               | Autenticación existente + perfil personal/preferencias       | JF-004                 | Perfil y preferencias (timezone/unidades/inicio semana) con pruebas y aislamiento                               |
| JF-008   | P0        | PENDIENTE                               | Catálogo de ejercicios personalizado (T04)                   | JF-007                 | CRUD + archivo/restauración + aislamiento por usuario + pruebas                                                 |
| JF-009   | P0        | PENDIENTE                               | Rutinas, divisiones y plantillas base (T05/T06 parcial)      | JF-008                 | Crear rutina/plantilla/ejercicios planificados; validaciones de estructura                                      |
| JF-010   | P0        | PENDIENTE                               | Versionado de rutinas y alcance de edición (D03)             | JF-009                 | Versionar/publicar/restaurar; cambios no afectan historial                                                      |
| JF-011   | P0        | PENDIENTE                               | Planificación y agenda automática (T07/D01/D02/D04 parcial)  | JF-010                 | Generar agenda sin duplicados; descansos y sesiones programadas                                                 |
| JF-012   | P0        | PENDIENTE                               | Registro de entrenamiento en vivo (T08/D06/D08/D09)          | JF-011                 | Iniciar/pausar/reanudar/guardar series; precarga sin autocompletar                                              |
| JF-013   | P0        | PENDIENTE                               | Cierre, asistencia y estados (T09/D05/D06/D13)               | JF-012                 | Cierre idempotente; completo/parcial/pendiente; asistencia consolidada                                          |
| JF-014   | P0        | PENDIENTE                               | Historial y consultas (T10)                                  | JF-013                 | Historial por fecha; referencias comparables; sin datos ficticios                                               |
| JF-015   | P0        | PENDIENTE                               | Correcciones auditables (T11/D07)                            | JF-014                 | Revisiones, papelera/restauración, recálculo de derivados afectados                                             |
| JF-016   | P0        | PENDIENTE                               | Reprogramación/intercambio (T12/D04)                         | JF-011, JF-013         | Mover/intercambiar dentro de semana; excepciones controladas                                                    |
| JF-017   | P1        | PENDIENTE                               | Dashboard personal/resumen (T13)                             | JF-014, JF-016         | Resumen de hoy/semana/pendientes coherente con estados                                                          |
| JF-018   | P0        | PENDIENTE                               | Sincronización local/servidor básica (D10)                   | JF-012, JF-013         | Cola local, idempotencia, recuperación, conflictos controlados                                                  |
| JF-019   | P0        | PENDIENTE                               | Validación integral MVP (T14)                                | JF-015, JF-017, JF-018 | Recorrido completo con evidencia, permisos y regresión                                                          |

## Mapeo con trazabilidad previa (Maestro/Revisión)

| Nuevo          | Referencia previa                        | Nota                                                         |
| -------------- | ---------------------------------------- | ------------------------------------------------------------ |
| JF-001         | T00 parcial / diagnóstico                | Hecho                                                        |
| JF-002         | T02 parcial / base técnica               | Hecho                                                        |
| JF-003         | T00/T01 arquitectura y modelo conceptual | Hecho (documental)                                           |
| JF-004         | T01/T02 diseño físico BD                 | Diseño completado, pendiente aprobación antes de migraciones |
| JF-005         | UI base                                  | Sustituye propuesta anterior de branding como JF-003         |
| JF-006         | T01 flujos/UI                            | Nuevo hito explícito                                         |
| JF-007         | T03                                      | Ajustado por JF-004                                          |
| JF-008         | T04                                      | Renumerado                                                   |
| JF-009..JF-019 | T05-T14                                  | Renumerados y ampliados para cubrir D01-D13/sync             |

## Acuerdos D01-D13 (referencia funcional)

### Aprobados (base de diseño)

- **D01:** planificación semanal fija, por ciclos o híbrida (usuario elige). Primero días totales, luego días concretos. Descansos automáticos en días sin entrenamiento; sesión programada sin asistencia no se convierte en descanso. Múltiples sesiones por día. Varias rutinas guardadas, una principal, combinar sesiones de rutinas distintas conservando procedencia. **MVP:** semanal fija e híbrida; ciclos personalizados después.
- **D02:** distribución flexible al no encajar (reinicio/rotación/alternativa). Plantilla completa sugerida o estructura vacía. Duplicar/vincular/independizar sesiones (propagación futura pendiente). Divisiones reutilizables. Horizonte semanal prioritario; bloques mensuales/trimestrales/semestrales con énfasis. Rutina indefinida o con fechas; programación futura con activación automática/manual; objetivos descriptivos por período; prolongar/repetir/modificar/comenzar otra al finalizar.
- **D03:** edición con alcance (ese día / esa semana / resto de la planificación). Versiones consultables/comparables/restaurables/duplicables. Sustitución en entrenamiento solo afecta sesión en curso. Editar una sesión no propaga a otras. Archivar/restaurar/eliminar plantillas conservando historial. Nueva rutina principal finaliza la anterior al activarse.
- **D04:** mover a descanso deja origen en descanso si queda vacío. Si destino tiene pendiente se intercambia; si hay varias sesiones destino el usuario elige. Movimientos ordinarios solo dentro de la misma semana. Para reducir días: elegir/usar otra rutina/personalizar. En descanso: entrenar libre, elegir guardada o adelantar próxima (extra o adelanto con reglas). Clasificación visual semanal según reglas aprobadas.
- **D05:** confirmar inasistencias al volver (sin falta automática por medianoche). Intercambiar/reorganizar retrospectivamente conservando trazabilidad. Registro retrospectivo: solo asistencia o entrenamiento completo/parcial. No pedir motivos de falta. Conservar falta original, marcar recuperada y vincular ejecución real. Mostrar cumplimiento de entrenamientos y de fechas originales por separado.
- **D06:** cierre completo/parcial/pendiente elegido por usuario. Parcial cuenta como asistencia completa; separar presencia y ejecución. Asistencia sin detalle no infiere porcentajes. Pausas sin vencimiento con reanudación. Guardado progresivo local+servidor con recuperación/sincronización/control de conflictos. Identificar series/ejercicios adicionales vs plan.
- **D07:** correcciones sin límite de antigüedad, historial consultable, recálculo de estadísticas/récords afectados, papelera 30 días con restauración/eliminación definitiva. Editar fechas, ejercicios, series, pesos, repeticiones y asistencia. En coaching, profesional propone y titular aprueba.
- **D08:** precargar por serie el último entrenamiento comparable; separar variantes y Push A/B con objetivos distintos; mostrar sesiones antiguas; nunca autocompletar series.
- **D09:** kg/lb configurables, decimales, peso corporal, lastre, asistencia, ejercicios unilaterales y por tiempo; distinguir carga por mancuerna y total; calentamientos separados; conversión de unidades conservando carga.
- **D10:** guardar cada serie en dispositivo y sincronizar con servidor; registro sin conexión; recuperar tras cierre; evitar duplicados; resolver conflictos entre dispositivos. Conflictos compatibles se combinan automáticamente; mismo dato incompatible requiere resolución manual.
- **D11:** zona horaria por usuario; lunes-domingo por defecto; inicio semanal configurable; instantes en UTC y presentación local; atribución inicial al día de inicio.
- **D12:** cuenta única con rol deportista/entrenador simultáneo; acceso por profesional revocable y controlado en servidor; aislamiento por titular; historial del atleta; administración independiente.
- **D13:** separar asistencia, cumplimiento del plan y de fechas, sesiones completas/parciales, series, ejercicios, recuperaciones y extras.

### Pendientes de precisión (no bloquean JF-004)

- D01: orden de entrega UX para híbrida/ciclos; selección de días en ciclos no semanales.
- D02.3: propagación de cambios futuros entre sesiones vinculadas (decisión: no vínculo permanente obligatorio; operación selectiva).
- D02.5: duración libre de secuencia; automatización de recomendaciones (no acordada).
- D02/D03: confirmación UI de "solo esa semana" como etiqueta final.
- D03: comportamiento cuando rutina anterior venció y la siguiente espera confirmación.
- D04.6: disparadores exactos de "semana adaptada" en casos límite.
- D05: confirmación final del ejemplo Pull/Legs y significado exacto de "día 2" en narrativa.
- D10: política técnica final de merge por campo/conflicto.

## Próxima tarea recomendada

**JF-005 (identidad visual) o JF-007 (perfil/preferencias)** según prioridad de producto; pero antes de implementar migraciones de JF-004 se requiere aprobación explícita del modelo físico.


## Hoja de ruta aprobada (actualizada JF-004.2)

- JF-001 Diagnóstico entorno: HECHO.
- JF-002 Configuración tecnológica/Git: HECHO.
- JF-003 Arquitectura modular: HECHO.
- JF-004 Diseño relacional: HECHO documental.
- JF-004.1 Auditoría modelo: HECHO documental.
- JF-004.2 Correcciones finales diseño: HECHO documental (este commit).
- JF-005 Identidad visual y branding: PENDIENTE (siguiente).
- JF-006 Prototipos UI responsive: PENDIENTE.
- JF-007 Auth/perfil/preferencias + primeras migraciones propias: PENDIENTE.
- JF-008 Catálogo ejercicios + migraciones catálogo: PENDIENTE.
- JF-009 Rutinas/plantillas/versionado + migraciones planificación base: PENDIENTE.
- JF-010 Calendario/programación + migraciones agenda: PENDIENTE.
- JF-011 Registro/ejecución entrenamientos + migraciones ejecución (guardar progreso desde inicio): PENDIENTE.
- JF-012 Asistencia y recuperación: PENDIENTE.
- JF-013 Historial y correcciones: PENDIENTE.
- JF-014 Guardado local y sincronización: PENDIENTE.
- JF-015 Dashboard personal: PENDIENTE.
- JF-016 Pruebas integrales MVP: PENDIENTE.

Nota: migraciones se desarrollan progresivamente con cada módulo; no hay big-bang previo.
