# 05 - Backlog

Fuente funcional: `Maestro-v1.txt`, `Revision-MVP.md`, `Trazabilidad-MVP.md` (D01-D13 aprobados como referencia; decisiones abiertas marcadas como pendientes).

## Leyenda

- Estado: `PENDIENTE` / `EN_CURSO` / `BLOQUEADO` / `HECHO`
- Prioridad: `P0` crítica MVP, `P1` necesaria para cerrar MVP

## Backlog por etapas

| ID       | Prioridad | Estado                                  | Descripción                                                  | Dependencias   | Criterio de aceptación base                                                                                     |
| -------- | --------- | --------------------------------------- | ------------------------------------------------------------ | -------------- | --------------------------------------------------------------------------------------------------------------- |
| JF-001   | P0        | HECHO                                   | Diagnóstico de entorno y referencia técnica                  | -              | Informe verificable del entorno                                                                                 |
| JF-002   | P0        | HECHO                                   | Validación de base existente, documentación y repo Git local | JF-001         | Base funcional + docs + commit inicial validado                                                                 |
| JF-003   | P0        | HECHO                                   | Arquitectura modular y modelo de dominio (documentación)     | JF-002         | Arquitectura, módulos, reglas, estados y docs coherentes; sin cambios funcionales                               |
| JF-004   | P0        | HECHO (diseño, pendiente aprobación)    | Modelo relacional y diccionario de datos                     | JF-003         | ERD/diccionario/índices/integridad/validación conceptual documentados; sin migraciones                          |
| JF-004.1 | P0        | HECHO (auditoría/corrección documental) | Auditoría y corrección del modelo relacional                 | JF-004         | DB-001..DB-011 resueltos, diccionario por columna, ERD/índices/validación/visores actualizados; sin migraciones |
| JF-004.2 | P0        | HECHO documental                        | Cierre del diseño                                            | JF-004.1       | Validar el esquema al implementar cada módulo                                                                   |
| JF-005   | P0        | HECHO                                   | Interfaz responsive provisional                              | JF-004.2       | Acceso, navegación, estados vacíos y pruebas                                                                    |
| JF-006   | P0        | HECHO                                   | Autenticación, perfil y preferencias (T03)                   | JF-005         | A03                                                                                                             |
| JF-007   | P0        | COMPLETADO                              | Catálogo de ejercicios                                       | JF-006         | A04                                                                                                             |
| JF-008   | P0        | COMPLETADO                              | Rutinas y plantillas                                         | JF-007         | A05, A06                                                                                                        |
| JF-009   | P0        | COMPLETADO                              | Planificación semanal                                        | JF-008         | A07                                                                                                             |
| JF-010   | P0        | COMPLETADO                              | Calendario y reprogramación                                  | JF-009         | A12                                                                                                             |
| JF-011   | P0        | COMPLETADO                              | Registro y guardado progresivo                               | JF-010         | A08                                                                                                             |
| JF-012   | P0        | COMPLETADO                              | Asistencia y recuperación                                    | JF-011         | A09                                                                                                             |
| JF-013   | P0        | COMPLETADO                              | Historial y correcciones                                     | JF-012         | A10, A11                                                                                                        |
| JF-014   | P0        | COMPLETADO                              | Sincronización offline                                       | JF-011         | D10                                                                                                             |
| JF-015   | P1        | COMPLETADO                              | Dashboard con datos reales                                   | JF-013         | A13                                                                                                             |
| JF-016   | P0        | COMPLETADO                              | Pruebas integrales                                           | JF-014, JF-015 | A14                                                                                                             |
| JF-017   | P1        | COMPLETADO                              | Refinamiento visual                                          | JF-016         | Revisar flujos responsive                                                                                       |
| JF-018   | P0        | COMPLETADO                              | Auditoría funcional del MVP                                  | JF-017         | [Informe y pruebas](23-auditoria-funcional-mvp.md)                                                              |
| JF-019   | P0        | COMPLETADO                              | Corregir discrepancias del MVP                               | JF-018         | [Correcciones y criterios](23-auditoria-funcional-mvp.md#cierre-de-jf-019)                                      |
| JF-020   | P0        | COMPLETADO                              | Pruebas de uso móvil                                         | JF-019         | [Validación física sin duplicados](24-pruebas-moviles.md)                                                       |
| JF-021   | P0        | COMPLETADO                              | Preparación para producción                                  | JF-020         | [Configuración y ensayo de restauración](25-preparacion-produccion.md)                                          |
| JF-022   | P0        | APLAZADO                                | Despliegue y publicación                                     | JF-021         | Hosting y dominio por definir                                                                                   |
| JF-023   | P1        | COMPLETADO                              | Análisis de rendimiento por ejercicio                        | JF-015         | Evolución, récords con enlace y sesiones comparables                                                            |
| JF-024   | P1        | COMPLETADO                              | Detección de estancamientos por ejercicio                    | JF-023         | Cinco días comparables en al menos 21 días y evidencia enlazada al historial                                    |
| JF-025   | P1        | COMPLETADO                              | MVP de entrenador                                            | JF-024         | [Invitación, permisos, propuestas y revocación](26-mvp-entrenador.md)                                           |
| JF-026   | P0        | COMPLETADO                              | Divisiones, plantillas y continuidad del MVP personal        | JF-025         | Siete divisiones, activación por fecha y continuidad versionada                                                 |
| JF-027   | P1        | COMPLETADO                              | MVP de nutrición personal                                    | JF-026         | [Catálogo, comidas, agua, metas e historial](27-nutricion-personal.md)                                          |
| JF-028   | P1        | COMPLETADO                              | MVP de recuperación personal                                 | JF-027         | [Sueño, energía, fatiga y resumen de siete días](28-recuperacion-personal.md)                                   |
| JF-029   | P1        | COMPLETADO                              | Tarjetas de metas y rutina en Inicio                         | JF-027         | Calorías, agua, sueño y cumplimiento semanal con datos reales                                                   |

## Mapeo con trazabilidad previa (Maestro/Revisión)

| Nuevo          | Referencia previa                        | Nota                                                         |
| -------------- | ---------------------------------------- | ------------------------------------------------------------ |
| JF-001         | T00 parcial / diagnóstico                | Hecho                                                        |
| JF-002         | T02 parcial / base técnica               | Hecho                                                        |
| JF-003         | T00/T01 arquitectura y modelo conceptual | Hecho (documental)                                           |
| JF-004         | T01/T02 diseño físico BD                 | Diseño completado, pendiente aprobación antes de migraciones |
| JF-005         | UI base                                  | Sustituye propuesta anterior de branding como JF-003         |
| JF-006         | T03                                      | Perfil personal, preferencias y calendario                   |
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

## Cierre de JF-017

Se revisaron Inicio, registro de entrenamientos, Rutinas, Ejercicios, Historial, Calendario y Progreso en Chrome. Las pruebas de interfaz cubren los temas claro y oscuro y anchos de móvil, tableta y escritorio.
