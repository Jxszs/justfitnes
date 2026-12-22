<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { history, progress, exercisePerformance } from '@/routes';

type Metric = 'load' | 'reps' | 'volume';
type Session = Record<Metric, number | null> & {
    workout: number;
    date: string;
    sets: number;
};
type RecordMark = {
    value: number;
    unit: string | null;
    date: string;
    workout: number;
};
type Group = {
    id: string;
    name: string;
    position: number;
    mode: string;
    load: string;
    scope: string;
    side: string;
    records: Partial<Record<'load' | 'reps', RecordMark>>;
    sessions: Session[];
    stagnation: {
        status: keyof typeof stagnationLabels;
        days: number;
        efforts: {
            date: string;
            workout: number;
            kg: number | null;
            reps: number;
        }[];
    };
};
const stagnationLabels = {
    unsupported: {
        title: 'Modalidad fuera de la evaluación',
        detail: 'La señal se calcula con repeticiones de peso corporal, carga externa o lastre.',
    },
    insufficient: {
        title: 'Datos insuficientes',
        detail: 'Se necesitan cinco días comparables en un intervalo de al menos 21 días, dentro de los últimos 56 días.',
    },
    stale: {
        title: 'Sin registros recientes',
        detail: 'Han pasado más de 21 días desde la última serie comparable.',
    },
    plateau: {
        title: 'Posible estancamiento',
        detail: 'La carga y las repeticiones se mantuvieron estables durante los cinco días evaluados.',
    },
    progress: {
        title: 'Progreso observado',
        detail: 'La última serie supera la primera y mantiene o supera el rendimiento de las demás.',
    },
    variable: {
        title: 'Rendimiento variable',
        detail: 'La carga y las repeticiones cambiaron de una forma que impide confirmar progreso sostenido o estancamiento.',
    },
} as const;
const props = defineProps<{
    choices: { id: string; name: string }[];
    selection: string | null;
    groups: Group[];
}>();
const metrics = {
    load: 'Carga máxima (kg)',
    reps: 'Repeticiones máximas',
    volume: 'Volumen (kg)',
};
const groupId = ref('');
const metric = ref<Metric>('load');
watch(
    () => props.groups,
    (groups) => {
        groupId.value = groups[0]?.id ?? '';
    },
    { immediate: true },
);
const group = computed(() =>
    props.groups.find((item) => item.id === groupId.value),
);
const series = computed(() => group.value?.sessions ?? []);
const available = computed(() =>
    (Object.keys(metrics) as Metric[]).filter((key) =>
        series.value.some((session) => session[key] !== null),
    ),
);
watch(
    available,
    (keys) => {
        if (!keys.includes(metric.value)) metric.value = keys[0] ?? 'load';
    },
    { immediate: true },
);
const points = computed(() =>
    series.value.flatMap((session) => {
        const value = session[metric.value];
        return value === null ? [] : [{ ...session, value }];
    }),
);
const peak = computed(() =>
    Math.max(1, ...points.value.map((point) => point.value)),
);
const latest = computed(() => points.value.at(-1));
const prior = computed(() => points.value.at(-2));
const delta = computed(() => {
    if (!latest.value || !prior.value) return null;
    return Number((latest.value.value - prior.value.value).toFixed(3));
});
const format = (n: number) =>
    n.toLocaleString('es-CL', { maximumFractionDigits: 3 });
const formattedDate = (date: string) =>
    new Date(date + 'T12:00:00Z').toLocaleDateString('es-CL', {
        dateStyle: 'medium',
        timeZone: 'UTC',
    });
const historyLink = (workout: number) => history({ query: { workout } });
function choose(event: Event) {
    router.get(
        exercisePerformance.url(),
        { series: (event.target as HTMLSelectElement).value },
        { preserveScroll: true },
    );
}
function label(item: Group) {
    const loads: Record<string, string> = {
        external: 'Carga externa',
        added: 'Lastre',
        assisted: 'Asistencia',
        bodyweight: 'Peso corporal',
    };
    const sides: Record<string, string> = {
        left: 'Izquierda',
        right: 'Derecha',
        both: 'Ambos lados',
    };
    const modes: Record<string, string> = {
        weight_reps: 'Peso y repeticiones',
        reps: 'Repeticiones',
        weight_duration: 'Peso y duración',
        duration: 'Duración',
        distance_duration: 'Distancia y duración',
    };
    return [
        item.name,
        item.position ? 'Ejercicio ' + item.position : '',
        modes[item.mode],
        loads[item.load],
        item.scope === 'per_dumbbell' ? 'Por mancuerna' : '',
        sides[item.side],
    ]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <Head title="Rendimiento por ejercicio" />
    <div class="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-8">
        <header class="space-y-2">
            <Link :href="progress()" class="jf-link">← Progreso</Link>
            <h1 class="jf-title text-3xl sm:text-5xl">
                Rendimiento por ejercicio
            </h1>
        </header>
        <p v-if="!choices.length" class="jf-card">
            Registra una serie de trabajo y finaliza el entrenamiento para ver
            su evolución.
        </p>
        <template v-else>
            <div class="jf-card grid gap-4 sm:grid-cols-2">
                <label class="min-w-0 space-y-1 text-sm font-semibold">
                    <span>Ejercicio y variante</span>
                    <select
                        class="w-full rounded-lg border bg-background p-2"
                        :value="selection"
                        @change="choose"
                    >
                        <option
                            v-for="item in choices"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }}
                        </option>
                    </select>
                </label>
                <label
                    v-if="group"
                    class="min-w-0 space-y-1 text-sm font-semibold"
                    ><span>Sesiones comparables</span>
                    <select
                        v-model="groupId"
                        class="w-full rounded-lg border bg-background p-2"
                    >
                        <option
                            v-for="item in groups"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ label(item) }}
                        </option>
                    </select>
                </label>
            </div>
            <p v-if="!group" class="jf-card">
                Aún no hay series de trabajo confirmadas para este ejercicio y
                variante. Sus cargas, repeticiones y volumen aparecerán aquí al
                finalizar un entrenamiento.
            </p>
            <template v-else>
                <section class="jf-card space-y-4">
                    <h2 class="text-xl font-bold">Evolución</h2>
                    <p class="text-sm text-muted-foreground">
                        Últimos 12 entrenamientos comparables. Solo series de
                        trabajo confirmadas.
                    </p>
                    <p v-if="!available.length" class="text-sm">
                        Estas sesiones no tienen valores de carga, repeticiones
                        o volumen.
                    </p>
                    <template v-else>
                        <div
                            class="flex flex-wrap gap-2"
                            aria-label="Métrica de rendimiento"
                            role="group"
                        >
                            <button
                                v-for="key in available"
                                :key="key"
                                type="button"
                                class="rounded-lg border px-3 py-2 text-sm font-semibold aria-pressed:bg-muted"
                                :aria-pressed="metric === key"
                                @click="metric = key"
                            >
                                {{ metrics[key] }}
                            </button>
                        </div>
                        <div
                            v-if="latest"
                            class="rounded-lg bg-muted p-3 text-sm"
                            aria-live="polite"
                        >
                            Última sesión con dato
                            <strong>{{ format(latest.value) }}</strong>
                            <span v-if="delta !== null">
                                · {{ delta > 0 ? '+' : ''
                                }}{{ format(delta) }} frente a la anterior con
                                dato</span
                            >
                        </div>
                        <ol class="space-y-3">
                            <li
                                v-for="point in points"
                                :key="point.workout"
                                class="space-y-1"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2 text-sm"
                                >
                                    <Link
                                        :href="historyLink(point.workout)"
                                        class="jf-link"
                                        >{{ formattedDate(point.date) }}</Link
                                    >
                                    <span>{{ format(point.value) }}</span>
                                </div>
                                <div
                                    class="h-2 overflow-hidden rounded bg-muted"
                                    aria-hidden="true"
                                >
                                    <div
                                        class="h-full rounded bg-[var(--signal)]"
                                        :style="{
                                            width:
                                                (point.value / peak) * 100 +
                                                '%',
                                        }"
                                    ></div>
                                </div>
                            </li>
                        </ol>
                        <p
                            v-if="metric === 'volume'"
                            class="text-sm text-muted-foreground"
                        >
                            Carga registrada en kg por repeticiones, con el
                            mismo cálculo que Historial. El peso corporal y la
                            asistencia quedan fuera del volumen.
                        </p>
                    </template>
                </section>
                <details :key="group.id + '-records'" class="jf-card space-y-3">
                    <summary class="cursor-pointer text-base font-bold">
                        Récords personales
                    </summary>
                    <p
                        v-if="!Object.keys(group.records).length"
                        class="text-sm text-muted-foreground"
                    >
                        Todavía no hay marcas de carga o repeticiones para esta
                        selección.
                    </p>
                    <div
                        v-for="(record, key) in group.records"
                        :key="key"
                        class="flex flex-wrap items-center justify-between gap-2 border-t py-2"
                    >
                        <template v-if="record">
                            <div>
                                <p>
                                    {{
                                        key === 'load'
                                            ? 'Mayor carga'
                                            : 'Más repeticiones en una serie'
                                    }}
                                </p>
                                <strong
                                    >{{ format(record.value) }}
                                    {{ record.unit ?? 'reps' }}</strong
                                >
                            </div>
                            <Link
                                :href="historyLink(record.workout)"
                                class="jf-link"
                                >Ver sesión del
                                {{ formattedDate(record.date) }}</Link
                            >
                        </template>
                    </div>
                </details>
                <details
                    :key="group.id + '-stagnation'"
                    class="jf-card space-y-3"
                >
                    <summary class="cursor-pointer text-base font-bold">
                        Detección de estancamiento
                    </summary>
                    <div aria-live="polite">
                        <p class="font-semibold">
                            {{
                                stagnationLabels[group.stagnation.status].title
                            }}
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{
                                stagnationLabels[group.stagnation.status].detail
                            }}
                        </p>
                    </div>
                    <details
                        v-if="group.stagnation.efforts.length"
                        class="space-y-2"
                    >
                        <summary class="cursor-pointer font-semibold">
                            Series evaluadas ·
                            {{ group.stagnation.efforts.length }}
                            {{
                                group.stagnation.efforts.length === 1
                                    ? 'día'
                                    : 'días'
                            }}
                        </summary>
                        <ul class="space-y-2 text-sm">
                            <li
                                v-for="effort in group.stagnation.efforts"
                                :key="effort.date"
                                class="flex flex-wrap items-baseline justify-between gap-2 border-t pt-2"
                            >
                                <Link
                                    :href="historyLink(effort.workout)"
                                    class="jf-link"
                                    >{{ formattedDate(effort.date) }}</Link
                                >
                                <span
                                    >{{
                                        effort.kg === null
                                            ? ''
                                            : format(effort.kg) + ' kg × '
                                    }}{{ effort.reps }} reps</span
                                >
                            </li>
                        </ul>
                    </details>
                </details>
            </template>
        </template>
    </div>
</template>
