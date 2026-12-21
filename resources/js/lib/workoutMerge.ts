export type Payload = { action: string; set?: number; [key: string]: unknown };
export type Snapshot = Record<string, Payload>;
export const target = (item: Payload) => String(item.set ?? 'notes');
export type Choice = {
    id: string;
    label: string;
    local: string;
    remote: string;
    useLocal?: boolean;
};
const groups = [
    ['Carga', 'weight', 'unit', 'scope', 'load'],
    ['Distancia', 'distance', 'distance_unit'],
    ['Repeticiones', 'reps'],
    ['Tiempo', 'seconds'],
    ['Lado', 'side'],
    ['Al fallo', 'failure'],
    ['Confirmada', 'done'],
    ['Notas', 'notes'],
    ['Precopiada', 'copied'],
];
function display(value: unknown) {
    if (value === true) return 'Sí';
    if (value === false) return 'No';
    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : '';
}
const labels: Record<string, string> = {
    external: 'Externa',
    bodyweight: 'Corporal',
    assisted: 'Asistida',
    added: 'Lastre',
    total: 'total',
    per_dumbbell: 'por mancuerna',
    left: 'Izquierdo',
    right: 'Derecho',
    both: 'Ambos',
};
export function combine(
    base: Payload,
    local: Payload,
    remote: Payload,
    choices: Choice[],
) {
    const merged = { ...remote };
    for (const [label, ...fields] of groups) {
        const different = (a: Payload, b: Payload) =>
            fields.some((k) => display(a[k]) !== display(b[k]));
        if (!different(local, base) || !different(local, remote)) continue;
        if (different(remote, base)) {
            const describe = (a: Payload) =>
                fields
                    .map((k) => {
                        const value = display(a[k]);
                        return ['scope', 'side', 'load'].includes(k)
                            ? (labels[value] ?? value)
                            : value;
                    })
                    .join(' ')
                    .trim() || 'Vacío';
            const id = target(local) + ':' + label;
            const choice = choices.find((c) => c.id === id);
            if (!choice)
                choices.push({
                    id,
                    label:
                        (local.set ? 'Serie #' + local.set : 'Sesión') +
                        ' · ' +
                        label,
                    local: describe(local),
                    remote: describe(remote),
                });
            if (!choice?.useLocal) continue;
        }
        for (const k of fields) {
            if (k in local) merged[k] = local[k];
            else delete merged[k];
        }
    }
    return merged;
}
