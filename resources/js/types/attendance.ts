export type Attendance = {
    attendance_status: 'present' | 'present_no_detail' | 'absent' | 'recovered';
    has_detail: number;
    declared_completion: string | null;
    workout_session_id: number | null;
    recovery_status: string | null;
    recovery_workout_session_id: number | null;
    recovered_on_date: string | null;
};
export type FreeLog = {
    id: number;
    workout_session_id: number;
    recorded_for_date: string;
    name: string;
    recovery: number | null;
    status: string;
};
