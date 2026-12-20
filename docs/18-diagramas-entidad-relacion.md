# 18 - Diagramas entidad-relación (Mermaid)

## 1. Diagrama general MVP

```mermaid
erDiagram
    users ||--o| user_profiles : has
    users ||--o| user_preferences : has
    users ||--o{ exercises : owns
    users ||--o{ routines : owns
    users ||--o{ training_periods : owns
    users ||--o{ scheduled_sessions : owns
    users ||--o{ workout_sessions : owns
    users ||--o{ attendance_records : owns

    routines ||--o{ routine_versions : versions
    routine_versions ||--o{ session_templates : contains
    session_templates ||--o{ template_exercises : includes
    template_exercises ||--o{ template_sets : targets
    exercises ||--o{ template_exercises : planned_as

    training_periods ||--o{ weekly_plans : organizes
    training_periods ||--o{ scheduled_sessions : schedules
    weekly_plans ||--o{ scheduled_sessions : groups
    session_templates ||--o{ scheduled_sessions : instantiates

    scheduled_sessions ||--o{ workout_sessions : starts
    scheduled_sessions ||--o| attendance_records : tracks
    workout_sessions ||--o{ workout_exercises : contains
    workout_exercises ||--o{ workout_sets : contains
    workout_sessions ||--o{ workout_revisions : audits
    ATTENDANCE_RECORDS ||--o| ATTENDANCE_RECOVERIES : original_absence

    WORKOUT_SESSIONS {
        bigint id PK
        bigint user_id FK
        bigint scheduled_session_id FK
        datetime started_at
        string status
        datetime deleted_at
        datetime purge_after_at
    }
    WORKOUT_EXERCISES {
        bigint id PK
        bigint workout_session_id FK
        bigint exercise_id FK
        string name_snapshot
        smallint order_index
    }
    WORKOUT_SETS {
        bigint id PK
        bigint workout_exercise_id FK
        int set_number
        string set_purpose
        string technique_type
        string measurement_type
        decimal planned_weight_value
        string planned_weight_unit
        decimal actual_weight_value
        string actual_weight_unit
        string actual_load_scope
        bool is_completed
        bool reached_failure
    }

    SCHEDULED_SESSION_EXERCISES {
        bigint id PK
        bigint scheduled_session_id FK
        bigint exercise_id FK
        smallint order_index
        string change_scope
        decimal target_weight_value
        string target_weight_unit
    }
```

## 2. Identidad

```mermaid
erDiagram
    users {
      bigint id PK
      string name
      string email
    }
    user_profiles {
      bigint id PK
      char ulid UK
      bigint user_id FK
      string display_name
    }
    user_preferences {
      bigint id PK
      char ulid UK
      bigint user_id FK
      string timezone
      string weight_unit
      tinyint week_starts_on
    }
    users ||--o| user_profiles : has
    users ||--o| user_preferences : has
```

## 3. Catálogo de ejercicios

```mermaid
erDiagram
    exercises ||--o{ exercise_variants : has
    exercises ||--o{ exercise_muscle_group : maps
    muscle_groups ||--o{ exercise_muscle_group : maps
    exercises ||--o{ exercise_equipment : uses
    equipment ||--o{ exercise_equipment : used_by
    exercises {
      bigint id PK
      bigint user_id FK
      string name
      string tracking_mode
      bool is_archived
    }
    exercise_variants {
      bigint id PK
      bigint exercise_id FK
      string name
    }
```

## 4. Rutinas y versiones

```mermaid
erDiagram
    routines ||--o{ routine_versions : has
    routine_versions ||--o{ session_templates : has
    session_templates ||--o{ template_exercises : has
    template_exercises ||--o{ template_sets : has
    exercises ||--o{ template_exercises : references
    routines {
      bigint id PK
      bigint user_id FK
      string name
      string status
      bool is_main
    }
    routine_versions {
      bigint id PK
      bigint routine_id FK
      int version_number
      string status
      datetime published_at
    }
    session_templates {
      bigint id PK
      bigint routine_version_id FK
      string name
      int order_index
    }
```

## 5. Planificación

```mermaid
erDiagram
    training_periods ||--o{ weekly_plans : has
    training_periods ||--o{ scheduled_sessions : has
    weekly_plans ||--o{ scheduled_sessions : contains
    scheduled_sessions ||--o{ schedule_exceptions : has
    scheduled_sessions ||--o{ reschedule_events : source
    training_periods {
      bigint id PK
      bigint routine_id FK
      bigint routine_version_id FK
      string planning_mode
      string status
      date starts_on
      date ends_on
    }
    scheduled_sessions {
      bigint id PK
      bigint user_id FK
      date original_scheduled_date
      date scheduled_date
      string planning_status
      string session_kind
    }
```

## 6. Entrenamientos

```mermaid
erDiagram
    workout_sessions ||--o{ workout_exercises : has
    workout_exercises ||--o{ workout_sets : has
    workout_sessions ||--o{ workout_revisions : has
    exercises ||--o{ workout_exercises : performed
    workout_sessions {
      bigint id PK
      bigint user_id FK
      bigint scheduled_session_id FK
      string status
      string execution_kind
      datetime started_at
      datetime finished_at
    }
    workout_sets {
      bigint id PK
      bigint workout_exercise_id FK
      decimal actual_weight_value
      string weight_unit
      int actual_reps
      bool is_completed
      bool is_extra
    }
```

## 7. Asistencia y recuperación

```mermaid
erDiagram
    scheduled_sessions ||--o| attendance_records : tracks
    workout_sessions ||--o| attendance_records : supports
    ATTENDANCE_RECORDS ||--o| ATTENDANCE_RECOVERIES : original_absence
    ATTENDANCE_RECORDS ||--o| ATTENDANCE_RECOVERIES : recovery_mark
    attendance_records {
      bigint id PK
      bigint scheduled_session_id FK
      bigint workout_session_id FK
      string attendance_status
      bool has_detail
    }
    ATTENDANCE_RECOVERIES {
      bigint id PK
      bigint original_attendance_record_id FK
      bigint recovery_attendance_record_id FK
      bigint recovery_workout_session_id FK
      date recovered_on_date
      string status
      string status
    }
```

## 8. Historial y correcciones

```mermaid
erDiagram
    workout_sessions ||--o{ workout_revisions : audited_by
    users ||--o{ workout_revisions : changed_by
    workout_revisions {
      bigint id PK
      bigint workout_session_id FK
      string entity_type
      bigint entity_id
      string action
      json before_json
      json after_json
      datetime created_at
    }
```

## 9. Ampliaciones futuras (conceptual)

```mermaid
erDiagram
    users ||--o{ device_registrations : owns
    users ||--o{ sync_operations : queues
    users ||--o{ body_metrics : tracks_future
    users ||--o{ coach_links : participates_future
    sync_operations {
      bigint id PK
      bigint user_id FK
      string entity_type
      string client_operation_id
      string status
    }
```
