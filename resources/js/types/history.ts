export type Session = {
    id: number;
    name: string;
    status: string;
    version: number;
    started_on_local_date: string;
    notes: string | null;
    deleted_at: string | null;
    purge_after_at: string | null;
    exercises: string[];
};
export type Manual = {
    id: number;
    version: number;
    name: string;
    recorded_for_date: string;
    attendance_status: string;
    declared_completion: string | null;
};
export type Series = {
    id: number;
    set_number: number;
    set_purpose: string;
    actual_reps: number | null;
    actual_weight_milli: number | null;
    actual_weight_unit: string | null;
    actual_load_type: string | null;
    actual_load_scope: string | null;
    actual_duration_seconds: number | null;
    actual_distance: number | null;
    actual_distance_unit: string | null;
    side: string;
    is_completed: boolean;
    reached_failure: boolean;
    notes: string | null;
};
export type Exercise = {
    id: number;
    name_snapshot: string;
    variant_snapshot: string | null;
    exercise_id: number;
    exercise_variant_id: number | null;
    tracking_mode: string;
    sets: Series[];
};
export type Snapshot = {
    log: Session;
    rows: Exercise[];
    attendance: Manual | null;
    slot_date: string | null;
    recovery: { recovered_on_date: string } | null;
};
export type Choice = {
    id: number;
    name: string;
    tracking_mode: string;
    variants: { id: number; name: string }[];
};
export const labels: Record<string, string> = {
    completed: 'Completo',
    partial: 'Parcial',
    absent: 'Inasistencia',
    present_no_detail: 'Asistí sin detalle',
    recovered: 'Falta recuperada',
    present: 'Asistí',
    info: 'Datos del entrenamiento',
    attendance: 'Asistencia',
    set: 'Corrección de serie',
    more: 'Serie añadida',
    add: 'Ejercicio añadido',
    exercise: 'Cambio de ejercicio',
    remove_set: 'Serie quitada',
    remove_exercise: 'Ejercicio quitado',
    trash: 'Enviado a papelera',
    restore: 'Restaurado',
};
export function describe(s: Series) {
    return [
        s.set_purpose === 'warmup' ? 'Calentamiento' : 'Serie ' + s.set_number,
        s.is_completed ? 'Confirmada' : 'Sin confirmar',
        s.actual_reps ? s.actual_reps + ' reps' : '',
        s.actual_weight_milli != null
            ? s.actual_weight_milli / 1000 + ' ' + s.actual_weight_unit
            : '',
        s.actual_load_type === 'added'
            ? 'Lastre'
            : s.actual_load_type === 'assisted'
              ? 'Asistencia'
              : s.actual_load_type === 'bodyweight'
                ? 'Peso corporal'
                : '',
        s.actual_load_scope === 'per_dumbbell' ? 'Por mancuerna' : '',
        s.side === 'left' ? 'Izquierda' : s.side === 'right' ? 'Derecha' : '',
        s.actual_duration_seconds ? s.actual_duration_seconds + ' s' : '',
        s.actual_distance
            ? s.actual_distance + ' ' + s.actual_distance_unit
            : '',
        s.reached_failure ? 'Al fallo' : '',
        s.notes,
    ]
        .filter(Boolean)
        .join(' · ');
}
