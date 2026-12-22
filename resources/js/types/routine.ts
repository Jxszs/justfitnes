export type Amount = number | null | '';
export type Row = {
    exercise: number | null;
    variant: number | null;
    sets: number;
    min: Amount;
    max: Amount;
    weight: Amount;
    unit: string;
    seconds: Amount;
    distance: Amount;
    distance_unit: string;
    rest: Amount;
    optional: boolean;
    notes: string | null;
    label?: string;
    variant_name?: string | null;
    mode?: string;
};
export type Session = {
    archived?: boolean;
    name: string;
    minutes: Amount;
    notes: string | null;
    rows: Row[];
};
export type Draft = {
    name: string;
    goal: string | null;
    split: string;
    starts_on: string | null;
    auto_activate: boolean;
    ends_on: string | null;
    sessions: Session[];
};
export type Version = {
    calendar: Record<string, number[]>;
    loads: Record<
        string,
        { kind: string; points: { date: string; kg: number }[] }
    >;
    version_number: number;
    published_at: string;
    snapshot: Draft;
};
