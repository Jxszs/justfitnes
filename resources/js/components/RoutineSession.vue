<script setup lang="ts">
import MuscleMap from '@/components/MuscleMap.vue';
import type { Muscle } from '@/types/muscle';
import { Link } from '@inertiajs/vue3';
import {
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChartNoAxesCombined,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { exercisePerformance } from '@/routes';
import type { Version, Row } from '@/types/routine';

const props = defineProps<{
    version: Version;
    musclesByExercise: Record<number, Muscle[]>;
    today: string;
    summary: (row: Row) => string;
}>();
const sessions = computed(() => props.version.snapshot.sessions);
const days = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
const dateOf = (s: string) => new Date(s + 'T12:00:00Z');
function shift(value: string, offset: number) {
    const d = dateOf(value);
    d.setUTCDate(d.getUTCDate() + offset);
    return d.toISOString().slice(0, 10);
}
const monday = (value: string) =>
    shift(value, -((dateOf(value).getUTCDay() + 6) % 7));
const dates = computed(() => Object.keys(props.version.calendar).sort());
const weeks = computed(() => [...new Set(dates.value.map(monday))]);
const chosen = ref<string | null>(null);
const date = computed(
    () =>
        chosen.value ??
        (weeks.value.includes(monday(props.today))
            ? props.today
            : (dates.value.find((d) => d >= props.today) ??
              dates.value.at(-1) ??
              '')),
);
const week = computed(() =>
    date.value
        ? Array.from({ length: 7 }, (_, i) => shift(monday(date.value), i))
        : [],
);
const position = computed(() => weeks.value.indexOf(week.value[0]));
const slots = computed(() => props.version.calendar[date.value] ?? []);
const manual = ref<number | null>(null);
const index = computed(
    () =>
        manual.value ??
        (date.value
            ? (slots.value[0] ?? -1)
            : Math.max(
                  0,
                  sessions.value.findIndex((s) => !s.archived),
              )),
);
const current = computed(() => sessions.value[index.value]);
const groupsFor = (row: Row) =>
    row.exercise ? (props.musclesByExercise[row.exercise] ?? []) : [];
const sessionMuscles = computed(
    () => current.value?.rows.flatMap(groupsFor) ?? [],
);
const expanded = ref(-1);
function choose(value: string, session: number | null = null) {
    chosen.value = value;
    manual.value = session;
    expanded.value = -1;
}
function move(offset: number) {
    const start = weeks.value[position.value + offset];
    if (start) choose(dates.value.find((d) => monday(d) === start) ?? start);
}
function label(value: string) {
    return dateOf(value).toLocaleDateString('es-CL', {
        weekday: 'long',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });
}
function names(value: string) {
    return (
        props.version.calendar[value]
            ?.map((i) => sessions.value[i]?.name)
            .join(', ') || 'Descanso'
    );
}
const load = (j: number) => props.version.loads[index.value + ':' + j];
const fmt = (n: number) =>
    n.toLocaleString('es-CL', { maximumFractionDigits: 3 });
const labels: Record<string, string> = {
    external: 'Carga externa',
    added: 'Lastre',
    per_dumbbell: 'Por mancuerna',
    left: 'Izquierda',
    right: 'Derecha',
    both: 'Ambos lados',
};
function points(j: number) {
    const list = load(j).points;
    const weights = list.map((p) => p.kg);
    const min = Math.min(...weights),
        span = Math.max(...weights) - min;
    return list.map((p, i) => ({
        ...p,
        x: (300 * (i + 0.5)) / list.length,
        y: span ? 64 - ((p.kg - min) * 54) / span : 37,
    }));
}
function change(j: number) {
    const list = load(j).points;
    const delta =
        Math.round((list[list.length - 1].kg - list[0].kg) * 1000) / 1000;
    return delta === 0
        ? 'Sin cambio'
        : (delta > 0 ? '+' : '') + fmt(delta) + ' kg';
}
</script>
<template>
    <section :aria-label="current?.name ?? 'Descanso'" class="space-y-3">
        <div class="overflow-hidden rounded-2xl bg-[#202329] text-white">
            <div class="relative isolate overflow-hidden px-4 py-4 sm:px-6">
                <svg
                    v-if="current"
                    aria-hidden="true"
                    viewBox="0 0 160 144"
                    class="pointer-events-none absolute -top-3 -right-1 -z-10 h-32 w-1/3 max-w-44 -rotate-[32deg] text-[var(--lime)]"
                >
                    <circle
                        v-for="n in 12"
                        :key="n"
                        cx="80"
                        cy="72"
                        :r="35 + n * 5"
                        stroke="currentColor"
                        fill="none"
                        opacity=".18"
                    />
                    <g fill="currentColor">
                        <rect x="8" y="66" width="144" height="12" rx="4" />
                        <rect
                            v-for="x in [20, 37, 108, 125]"
                            :key="x"
                            :x="x"
                            :y="x === 20 || x === 125 ? 46 : 31"
                            width="15"
                            :height="x === 20 || x === 125 ? 52 : 82"
                            rx="5"
                        />
                    </g>
                </svg>
                <div class="w-2/3" aria-live="polite">
                    <p
                        class="text-xs font-bold tracking-wider text-[var(--lime)] uppercase"
                    >
                        {{ date ? label(date) : 'Sesión ' + (index + 1) }}
                    </p>
                    <h3 class="my-1 text-3xl font-black uppercase italic">
                        {{ current?.name ?? 'Descanso' }}
                    </h3>
                    <p class="text-sm">
                        {{
                            current
                                ? (current.archived ? 'Archivada · ' : '') +
                                  current.rows.length +
                                  ' ejercicios' +
                                  (current.minutes
                                      ? ' · ' + current.minutes + ' min'
                                      : '')
                                : 'Sin sesión de esta rutina'
                        }}
                    </p>
                </div>
            </div>
            <div
                v-if="week.length"
                class="flex items-center border-t border-white/15 px-1"
            >
                <button
                    v-if="weeks.length > 1"
                    aria-label="Semana anterior"
                    :disabled="position === 0"
                    @click="move(-1)"
                >
                    <ChevronLeft class="size-5" />
                </button>
                <div
                    class="grid flex-1 grid-cols-7"
                    role="group"
                    aria-label="Semana de lunes a domingo"
                >
                    <button
                        v-for="(d, i) in week"
                        :key="d"
                        class="day"
                        :aria-label="label(d) + ' · ' + names(d)"
                        :aria-current="d === today ? 'date' : undefined"
                        :aria-pressed="date === d"
                        @click="choose(d)"
                    >
                        <span class="text-xs">{{ days[i] }}</span
                        ><b class="block text-lg">{{ d.slice(-2) }}</b>
                    </button>
                </div>
                <button
                    v-if="weeks.length > 1"
                    aria-label="Semana siguiente"
                    :disabled="position === weeks.length - 1"
                    @click="move(1)"
                >
                    <ChevronRight class="size-5" />
                </button>
            </div>
        </div>
        <button
            v-if="!date && dates.length"
            class="jf-link"
            @click="
                chosen = null;
                manual = null;
                expanded = -1;
            "
        >
            Volver a la semana
        </button>
        <div v-if="slots.length > 1 || !date" class="flex flex-wrap gap-2">
            <button
                v-for="i in date ? slots : sessions.map((_, i) => i)"
                :key="i"
                class="rounded-xl border px-3 text-sm aria-pressed:border-[var(--signal)] aria-pressed:bg-muted"
                :aria-pressed="index === i"
                @click="choose(date, i)"
            >
                {{ sessions[i].name }}
            </button>
        </div>
        <details
            v-if="
                date &&
                sessions.some(
                    (_, i) =>
                        !dates.some((d) => version.calendar[d].includes(i)),
                )
            "
        >
            <summary class="cursor-pointer text-sm">Todas las sesiones</summary>
            <button
                v-for="(s, i) in sessions"
                :key="i"
                class="mr-3 underline"
                @click="
                    choose(
                        dates.find((d) => version.calendar[d].includes(i)) ??
                            '',
                        i,
                    )
                "
            >
                {{ s.name }}
            </button>
        </details>
        <template v-if="current"
            ><MuscleMap
                v-if="current.rows.length"
                title="Músculos de la sesión"
                :groups="sessionMuscles"
            />
            <p v-if="current.notes" class="text-sm">{{ current.notes }}</p>
            <p v-if="!current.rows.length">
                Esta sesión todavía no tiene ejercicios.
            </p>
            <template v-else>
                <div
                    class="flex justify-between text-[11px] font-bold tracking-wide text-muted-foreground uppercase"
                >
                    <span>Ejercicio</span><span>Último máximo</span>
                </div>
                <ol class="divide-y overflow-hidden rounded-2xl border">
                    <li
                        v-for="(r, j) in current.rows"
                        :key="j"
                        :class="{ 'bg-muted/60': expanded === j }"
                    >
                        <button
                            class="flex w-full items-center gap-2 px-3 py-3 text-left"
                            :aria-expanded="expanded === j"
                            @click="expanded = expanded === j ? -1 : j"
                        >
                            <span class="text-xs text-muted-foreground">{{
                                String(j + 1).padStart(2, '0')
                            }}</span>
                            <span class="min-w-0 flex-1"
                                ><strong class="block"
                                    >{{ r.label || 'Ejercicio'
                                    }}{{
                                        r.variant_name
                                            ? ' · ' + r.variant_name
                                            : ''
                                    }}</strong
                                >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{
                                        summary({
                                            ...r,
                                            label: undefined,
                                            variant_name: undefined,
                                            notes: null,
                                        })
                                    }}</span
                                >
                                <span v-if="r.notes" class="block text-xs">{{
                                    r.notes
                                }}</span></span
                            >
                            <b
                                class="text-sm whitespace-nowrap"
                                :class="{
                                    'text-[var(--signal)]': expanded === j,
                                }"
                                >{{
                                    load(j)
                                        ? fmt(load(j).points.at(-1)!.kg) + ' kg'
                                        : '—'
                                }}</b
                            >
                            <ChevronDown
                                class="size-4 shrink-0"
                                :class="{ 'rotate-180': expanded === j }"
                            />
                        </button>
                        <div
                            v-if="expanded === j"
                            class="space-y-3 px-2 pb-3 sm:px-4"
                        >
                            <MuscleMap
                                title="Músculos del ejercicio"
                                :groups="groupsFor(r)"
                            />
                            <div v-if="load(j)" class="mx-auto max-w-lg">
                                <div
                                    class="flex flex-wrap justify-between gap-1 text-xs"
                                >
                                    <span
                                        >{{
                                            load(j)
                                                .kind.split(':')
                                                .map((k) => labels[k])
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                        · Máximo por sesión</span
                                    ><b v-if="load(j).points.length > 1">{{
                                        change(j)
                                    }}</b>
                                </div>
                                <svg
                                    viewBox="0 0 300 74"
                                    preserveAspectRatio="none"
                                    class="mt-2 h-20 w-full text-[var(--signal)]"
                                    role="img"
                                    :aria-label="
                                        'Cargas en kg: ' +
                                        load(j)
                                            .points.map((p) => fmt(p.kg))
                                            .join('; ')
                                    "
                                >
                                    <path
                                        d="M0 10H300 M0 37H300 M0 64H300"
                                        stroke="currentColor"
                                        opacity=".2"
                                        stroke-dasharray="3 4"
                                    />
                                    <polyline
                                        :points="
                                            points(j)
                                                .map((p) => p.x + ',' + p.y)
                                                .join(' ')
                                        "
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="2.5"
                                        stroke-linejoin="round"
                                    />
                                    <circle
                                        v-for="(pt, n) in points(j)"
                                        :key="n"
                                        :cx="pt.x"
                                        :cy="pt.y"
                                        r="3"
                                        fill="currentColor"
                                    />
                                </svg>
                                <div class="flex text-center text-[11px]">
                                    <span
                                        v-for="(pt, n) in load(j).points"
                                        :key="n"
                                        class="min-w-0 flex-1"
                                        >{{ fmt(pt.kg) }}<br /><span
                                            class="text-muted-foreground"
                                            >{{
                                                pt.date
                                                    .slice(5)
                                                    .split('-')
                                                    .reverse()
                                                    .join('/')
                                            }}</span
                                        ></span
                                    >
                                </div>
                            </div>
                            <p v-else class="text-xs text-muted-foreground">
                                Sin cargas confirmadas para este ejercicio en
                                esta sesión.
                            </p>
                            <Link
                                v-if="r.exercise"
                                class="jf-link mt-2 text-sm"
                                :href="
                                    exercisePerformance({
                                        query: {
                                            series:
                                                r.exercise +
                                                ':' +
                                                (r.variant ?? 0),
                                        },
                                    })
                                "
                                ><ChartNoAxesCombined
                                    aria-hidden="true"
                                    class="size-4"
                                />Ver progreso</Link
                            >
                        </div>
                    </li>
                </ol></template
            >
        </template>
    </section>
</template>
<style scoped>
button {
    cursor: pointer;
    min-height: 44px;
}
button:disabled {
    opacity: 0.35;
    cursor: default;
}
.day {
    padding-top: 9px;
    color: #c8cbd1;
}
.day::after {
    display: block;
    content: '';
    width: 70%;
    margin: 6px auto 0;
    height: 4px;
    border-radius: 4px 4px 0 0;
}
.day[aria-pressed='true'] {
    color: var(--lime);
}
.day[aria-pressed='true']::after {
    background: currentColor;
}
</style>
