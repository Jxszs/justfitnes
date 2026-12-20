# 06 - Módulos y responsabilidades

## Criterios de modularización

- Monolito modular Laravel (un solo despliegue, límites internos claros).
- Módulos por capacidad de negocio, no por tipo técnico.
- Dependencias unidireccionales y explícitas.
- El MVP prioriza `Identity`, `ExerciseCatalog`, `WorkoutPlans`, `Scheduling`, `Workouts`, `Attendance` y consultas de `Dashboard`.
- Los módulos futuros no se implementan en JF-003; solo se delimitan.

## Evaluaciones solicitadas

### Attendance: ¿módulo independiente o responsabilidad de Scheduling/Workouts?

**Recomendación: módulo independiente (de dominio/registro), con fronteras estrechas.**

- **A favor de independiente:** D05/D13 separan asistencia, cumplimiento del plan y cumplimiento de fechas; la asistencia puede registrarse sin detalle (D05.3/D06.3), recuperarse (D05.5), confirmarse retrospectivamente (D05.2) y existir sin una sesión realizada completa. Esto le da ciclo de vida propio.
- **En contra de mezclar en Scheduling:** Scheduling decide _qué se planeó y cuándo_; mezclarle estado de presencia real acopla agenda con hechos ocurridos.
- **En contra de mezclar en Workouts:** puede haber asistencia sin workout detallado y faltas sin workout. Workouts debe representar ejecución.
- **Límite práctico:** Attendance consume IDs/referencias de `ScheduledSession` y opcionalmente de `WorkoutSession`; no duplica planificación ni series. Sus consultas se exponen al Dashboard mediante queries.

### Dashboard: ¿dominio independiente o capa de consultas?

**Recomendación: capa de consultas (read model / query layer), no dominio independiente.**

- **A favor de capa de consultas:** el dashboard muestra "entrenamiento de hoy", pendientes, resumen semanal e historial; es composición de información de otros módulos (D13 exige separar métricas, no mezclarlas).
- **En contra de dominio independiente:** no posee reglas de negocio propias del mundo fitness más allá de presentar/filtrar/agregar datos existentes.
- **Implementación futura:** `Queries`/servicios de lectura por módulo + un agregador de dashboard en capa de aplicación (`app/Queries/Dashboard/*` o equivalente). No tablas "de dashboard" como fuente de verdad.
- **Excepción:** si en el futuro hay widgets configurables por usuario, esa configuración pertenecería a `Identity` (preferencias) o a un módulo de preferencias de UI, no al dominio de entrenamiento.

## Mapa de dependencias (MVP)

```mermaid
flowchart LR
    Identity --> ExerciseCatalog
    Identity --> WorkoutPlans
    Identity --> Scheduling
    Identity --> Workouts
    Identity --> Attendance

    ExerciseCatalog --> WorkoutPlans
    ExerciseCatalog --> Workouts

    WorkoutPlans --> Scheduling
    WorkoutPlans --> Workouts

    Scheduling --> Attendance
    Scheduling --> Workouts
    Workouts --> Attendance

    Dashboard[Dashboard / Queries] -.lee.-> Identity
    Dashboard -.lee.-> WorkoutPlans
    Dashboard -.lee.-> Scheduling
    Dashboard -.lee.-> Workouts
    Dashboard -.lee.-> Attendance
    Dashboard -.lee.-> ExerciseCatalog
```

Regla: las flechas sólidas indican dependencia de dominio/datos permitida. `Dashboard` solo consulta (lectura), no modifica invariantes de negocio.

## Módulos MVP

| Módulo          | Objetivo                                       | Responsabilidades                                                                                        | Información que administra                                                            | Dependencias                                        | Límites                                                                                        | Casos de uso iniciales                                                             | Puede consultar                                                | Puede modificar                      | Etapa                                |
| --------------- | ---------------------------------------------- | -------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- | --------------------------------------------------- | ---------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- | -------------------------------------------------------------- | ------------------------------------ | ------------------------------------ |
| Identity        | Gestionar identidad y preferencias del titular | Cuenta/perfil, preferencias de unidad, zona horaria, inicio de semana, configuración personal            | Usuario, perfil, preferencias, unidades, timezone, inicio semanal                     | Laravel Fortify (auth existente)                    | No auth nueva; no roles/coaching reales; no permisos profesionales                             | Editar perfil; configurar kg/lb; configurar zona horaria/inicio semana             | Datos propios de usuario                                       | Solo datos propios de Identity       | MVP (base existe; extensión JF-007+) |
| ExerciseCatalog | Mantener catálogo de ejercicios reutilizable   | CRUD lógico de ejercicios, variantes, grupos musculares, equipamiento, tipo de registro, archivado       | Ejercicio, variante, etiquetas musculares/equipamiento, tipo de ejecución             | Identity                                            | No registra series realizadas; no planifica calendario                                         | Crear ejercicio; editar; archivar/restaurar; listar propios                        | Ejercicios propios (y futuros globales)                        | Ejercicios propios                   | MVP                                  |
| WorkoutPlans    | Definir la intención de entrenamiento          | Rutinas, divisiones, plantillas de sesión, ejercicios planificados, objetivos, versiones, períodos       | Rutina, versión, plantilla sesión, ejercicio planificado, período                     | Identity, ExerciseCatalog                           | No ejecuta entrenamientos; no asigna asistencias; no guarda series reales                      | Crear rutina; versionar; crear plantilla; definir objetivos                        | Catálogo, rutinas/versiones propias                            | Rutinas/versiones/plantillas propias | MVP                                  |
| Scheduling      | Convertir plan en agenda operable              | Generar sesiones programadas, descansos, mover/intercambiar, marcar semanas adaptadas, excepciones       | Planificación, sesión programada, movimiento/reprogramación, marca de semana adaptada | Identity, WorkoutPlans                              | No confirma ejecución real; no crea series; no borra historial                                 | Generar semana; mover sesión; intercambiar; adelantar sesión                       | Plan activo, sesiones programadas, reglas de semana            | Agenda y estado de planificación     | MVP                                  |
| Workouts        | Registrar la ejecución real                    | Iniciar/pausar/reanudar/finalizar sesión, series reales, sustituciones, extras, borradores, correcciones | Sesión realizada, ejercicio realizado, serie realizada, revisión                      | Identity, Scheduling, WorkoutPlans, ExerciseCatalog | No decide agenda futura salvo referencias; no calcula asistencia consolidada como fuente única | Iniciar entrenamiento; guardar serie; pausar; finalizar parcial/completo; corregir | Sesión programada, plantilla, último comparable, sesión actual | Ejecución propia y revisiones        | MVP                                  |
| Attendance      | Consolidar presencia/ausencia/recuperación     | Registrar asistencia, falta, confirmación pendiente, recuperación, asistencia sin detalle                | Registro de asistencia, vínculo recuperación, estado de confirmación                  | Identity, Scheduling, Workouts                      | No modifica series; no redefine planificación salvo vínculos explícitos autorizados            | Confirmar falta; registrar asistencia retrospectiva; marcar recuperada             | Sesiones programadas y realizadas                              | Registros de asistencia propios      | MVP                                  |
| Dashboard       | Exponer resumen operativo                      | Consultar hoy, pendientes, resumen semanal, accesos rápidos, historial resumido                          | Sin fuente de verdad propia (consultas/agregaciones)                                  | Todos los MVP (lectura)                             | No dominio transaccional; no reglas de negocio propias                                         | Ver hoy; ver pendientes; ver resumen semanal                                       | Módulos MVP                                                    | Ninguna (solo lectura)               | MVP (capa de consultas)              |

## Módulos futuros

| Módulo          | Objetivo                         | Responsabilidades                                      | Información que administra                      | Dependencias                                 | Límites                                             | Casos de uso futuros                          | Puede consultar              | Puede modificar                 | Etapa    |
| --------------- | -------------------------------- | ------------------------------------------------------ | ----------------------------------------------- | -------------------------------------------- | --------------------------------------------------- | --------------------------------------------- | ---------------------------- | ------------------------------- | -------- |
| Performance     | Analítica de progreso            | PRs, volumen, tendencias, estancamientos, comparativas | Métricas derivadas/materializadas               | Workouts, Attendance, WorkoutPlans           | No captura datos fuente; no corrige historial       | Ver PR; detectar estancamiento                | Historial de ejecución       | Métricas derivadas propias      | Post-MVP |
| Coaching        | Gestión entrenador-asesorado     | Vínculos, permisos, propuestas, aprobación titular     | Relación coach-atleta, invitaciones, propuestas | Identity, WorkoutPlans, Workouts, Attendance | Sin acceso sin consentimiento; no rompe aislamiento | Vincular coach; proponer cambio               | Datos autorizados del atleta | Propuestas/vínculos autorizados | Post-MVP |
| Nutrition       | Seguimiento nutricional          | Comidas, calorías, macros, objetivos nutricionales     | Registros nutricionales                         | Identity                                     | No afecta ejecución de series MVP                   | Registrar comida; definir macros              | Perfil/preferencias          | Nutrición propia                | Post-MVP |
| Recovery        | Sueño y recuperación             | Sueño, descanso percibido, fatiga                      | Registros de recuperación                       | Identity                                     | No sustituye asistencia                             | Registrar sueño                               | Perfil/calendario            | Recuperación propia             | Post-MVP |
| BodyTracking    | Medidas corporales               | Peso corporal, medidas, composición                    | Mediciones corporales                           | Identity                                     | No confundir con carga levantada                    | Registrar peso corporal                       | Historial corporal           | Mediciones propias              | Post-MVP |
| Recommendations | Recomendaciones basadas en datos | Sugerencias de carga/progresión/hábitos                | Reglas/sugerencias explicables                  | Performance, Workouts, Recovery, Nutrition   | No aplicar cambios silenciosos                      | Sugerir progresión                            | Métricas e historial         | Sugerencias (no datos fuente)   | Post-MVP |
| Notifications   | Recordatorios y avisos           | Recordatorios, pendientes, avisos de confirmación      | Notificación y preferencias de entrega          | Scheduling, Attendance, Identity             | No inventar asistencia; no spam                     | Recordar entrenamiento; pedir confirmar falta | Agenda/pendientes            | Estado de notificación          | Post-MVP |
| Administration  | Operación y soporte              | Auditoría operativa, catálogos globales, soporte       | Configuración global/auditoría                  | Identity y módulos según caso                | No acceso a datos privados sin política explícita   | Gestionar catálogo global                     | Datos permitidos por rol     | Configuración global            | Post-MVP |

## Reglas de dependencia

- `Identity` no depende de módulos fitness.
- `ExerciseCatalog` no depende de planificación/ejecución.
- `WorkoutPlans` no depende de `Workouts` ni `Attendance`.
- `Scheduling` depende de `WorkoutPlans`, no de resultados de rendimiento.
- `Workouts` puede consultar planificación pero no reescribir plantillas históricas.
- `Attendance` referencia planificación/ejecución, pero no almacena series.
- `Dashboard` solo lee; no se convierte en "módulo dios".
- Módulos futuros se incorporan por detrás de contratos/consultas estables, sin romper MVP.

## Decisiones pendientes que afectan módulos

- D01: orden de entrega semanal/ciclos/híbrida.
- D02.3: propagación de cambios futuros entre sesiones vinculadas.
- D04.2: intercambio cuando hay varias sesiones en destino.
- D04.6: disparadores exactos de "semana adaptada" en casos límite.
- D10: estrategia técnica de sincronización/conflictos.
