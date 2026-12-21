<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    ChartNoAxesCombined,
    History,
    Dumbbell,
} from '@lucide/vue';

import { useTrainingWeek } from '@/composables/useTrainingWeek';
import WeeklyOverview from '@/components/WeeklyOverview.vue';
import DashboardGoalCard from '@/components/DashboardGoalCard.vue';
import { index as recovery } from '@/routes/recovery';
import sleepIllustration from '../../images/dashboard/sleep.webp';
import { index as nutrition } from '@/routes/nutrition';
import mealIllustration from '../../images/dashboard/meal.webp';
import dropIllustration from '../../images/dashboard/drop.webp';
import trainingIllustration from '../../images/dashboard/training.webp';
import { computed, watch, ref, onMounted, onUnmounted } from 'vue';
import { history, calendar, progress } from '@/routes';
import StartWorkout from '@/components/StartWorkout.vue';
import { show } from '@/routes/workouts';
type Workout = {
    id: number;
    name: string;
    status: string;
    started_on_local_date: string;
};
const props = defineProps<{
    sleepToday: { value: number; goal: number | null };
    nutritionToday: {
        day: string;
        calories: { value: number; goal: number | null };
        water: { value: number; goal: number | null };
    };
    summary: {
        start: string;
        end: string;
        dates: string[];
        missed: string[];
        plan: {
            total: number;
            fulfilled: number;
            onDate: number;
            recovered: number;
        };
        execution: {
            exercises: number;
            completedExercises: number;
            sets: number;
            completedSets: number;
        };
        visits: number;
        completed: number;
        partial: number;
        withoutDetail: number;
        extraSessions: number;
        sets: number;
        extraSets: number;
        exercises: number;
        extraExercises: number;
        volume: number;
    };
    unconfirmed: { id: number; scheduled_date: string }[];
    openLogs: Workout[];
    recentLogs: Workout[];
    agenda: {
        id: number;
        planning_status: string;
        scheduled_date: string;
        scheduled_time: string | null;
        name: string;
    }[];
    ranges: {
        week_start_date: string;
        week_end_date: string;
        week_kind: string;
    }[];
}>();
import { exportDraft } from '@/composables/useWorkoutSync';
const page = usePage();
function manage(id: number, discard = false) {
    const key = 'justfit:workout:' + page.props.auth.user.id + ':' + id;
    const raw = localStorage.getItem(key);
    if (!raw) return scan();
    if (!discard) return exportDraft(id, raw);
    if (
        window.confirm(
            '¿Eliminar este borrador local? Se perderán los cambios que aún no se enviaron.',
        ) &&
        raw === localStorage.getItem(key)
    ) {
        localStorage.removeItem(key);
        scan();
    }
}
const drafts = ref<{ id: number; count: number }[]>([]);
function scan() {
    const prefix = 'justfit:workout:' + page.props.auth.user.id + ':';
    drafts.value = [];
    try {
        for (const key of Object.keys(localStorage)) {
            if (!key.startsWith(prefix)) continue;
            const id = Number(key.slice(prefix.length));
            if (!Number.isSafeInteger(id)) continue;
            try {
                const count = JSON.parse(localStorage.getItem(key) ?? 'null')
                    ?.queue?.length;
                if (count) drafts.value.push({ id, count });
            } catch {
                drafts.value.push({ id, count: 0 });
            }
        }
    } catch {
        /* Storage unavailable */
    }
}
onMounted(() => {
    scan();
    window.addEventListener('storage', scan);
});
onUnmounted(() => window.removeEventListener('storage', scan));
const week = useTrainingWeek(() => props.ranges);
const days = computed(() =>
    week.value.days.map((d) => {
        const range = props.ranges.find(
            (r) => r.week_start_date <= d.iso && r.week_end_date >= d.iso,
        );
        return {
            ...d,
            attended: props.summary.dates.includes(d.iso),
            missed: props.summary.missed.includes(d.iso),
            planned: !!range,
            adapted: range?.week_kind === 'adapted',
            sessions: props.agenda.filter((s) => s.scheduled_date === d.iso)
                .length,
        };
    }),
);
const today = computed(() => days.value.find((d) => d.active));
const sessions = computed(() =>
    props.agenda.filter((s) => s.scheduled_date === today.value?.iso),
);
const pending = computed(() =>
    props.unconfirmed.filter(
        (s) => s.scheduled_date < (today.value?.iso ?? ''),
    ),
);
const highlights = computed(() => [
    { label: 'Días activos', value: props.summary.dates.length },
    { label: 'Asistencias', value: props.summary.visits },
    { label: 'Series', value: props.summary.sets },
]);
const zone =
    page.props.calendarSettings?.timezone ||
    Intl.DateTimeFormat().resolvedOptions().timeZone;
const percent = computed(() =>
    props.summary.plan.total
        ? Math.round(
              (100 * props.summary.plan.fulfilled) / props.summary.plan.total,
          )
        : 0,
);
function formatDay(date: string) {
    return new Date(date + 'T12:00:00Z').toLocaleDateString('es-CL', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });
}
const details = computed(() => {
    const s = props.summary;
    return [
        {
            label: 'Completas / parciales',
            value: s.completed + ' / ' + s.partial,
        },
        { label: 'Asistencias sin detalle', value: s.withoutDetail },
        { label: 'Sesiones extra', value: s.extraSessions },
        {
            label: 'Ejercicios realizados',
            value: s.exercises + ' · ' + s.extraExercises + ' extra',
        },
        {
            label: 'Series de trabajo',
            value: s.sets + ' · ' + s.extraSets + ' extra',
        },
        ...(s.execution.sets
            ? [
                  {
                      label: 'Ejercicios del plan completados',
                      value:
                          s.execution.completedExercises +
                          '/' +
                          s.execution.exercises,
                  },
                  {
                      label: 'Series del plan realizadas',
                      value:
                          s.execution.completedSets +
                          '/' +
                          s.execution.sets +
                          ' · ' +
                          (
                              (100 * s.execution.completedSets) /
                              s.execution.sets
                          ).toLocaleString('es-CL', {
                              maximumFractionDigits: 2,
                          }) +
                          ' %',
                  },
              ]
            : []),
        { label: 'Volumen', value: s.volume.toLocaleString('es-CL') + ' kg' },
    ];
});
const nutritionLink = computed(() => nutrition.url({ query: { zone } }));
const routineHint = computed(() => {
    const session =
        sessions.value.find((s) =>
            ['planned', 'rescheduled', 'in_progress'].includes(
                s.planning_status,
            ),
        ) ?? sessions.value[0];
    if (session)
        return (
            session.name +
            (sessions.value.length > 1
                ? ' +' + (sessions.value.length - 1)
                : '') +
            ' hoy'
        );
    return today.value?.planned ? 'Día de descanso' : 'Abre el calendario';
});
const trainingLink = computed(() =>
    calendar.url({ query: { date: today.value?.iso, zone } }),
);
function alignWeek() {
    if (
        props.summary.start !== week.value.days[0].iso ||
        props.nutritionToday.day !== today.value?.iso
    )
        router.reload({ data: { zone } });
}
onMounted(alignWeek);
watch([() => today.value?.iso, () => week.value.days[0].iso], alignWeek);
</script>
<template>
    <Head title="Inicio" />
    <div class="mx-auto w-full max-w-7xl space-y-5 p-4 sm:p-6 xl:p-10">
        <section
            v-for="d in drafts"
            :key="d.id"
            class="space-y-2 rounded-lg border p-3"
        >
            <Link :href="show(d.id)"
                >Entrenamiento #{{ d.id }} ·
                {{ d.count ? d.count + ' pendientes' : 'Borrador ilegible' }} ·
                Revisar y sincronizar →</Link
            >
            <div class="flex gap-4 text-sm">
                <button @click="manage(d.id)">Descargar copia</button
                ><button @click="manage(d.id, true)">
                    Descartar borrador local
                </button>
            </div>
        </section>
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="jf-title text-3xl wrap-anywhere sm:text-4xl">
                Hola,
                {{
                    page.props.calendarSettings?.displayName ??
                    page.props.auth.user.name
                }}
            </h1>
            <span
                class="text-sm text-muted-foreground first-letter:uppercase"
                >{{ week.date }}</span
            >
        </header>
        <section aria-labelledby="daily-goals" class="space-y-2">
            <h2 id="daily-goals" class="text-lg font-bold">Metas y rutina</h2>
            <div class="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4">
                <DashboardGoalCard
                    label="Calorías"
                    :description="
                        nutritionToday.calories.goal === null
                            ? 'Hoy · Define una meta'
                            : 'Consumo de hoy'
                    "
                    :value="nutritionToday.calories.value"
                    :goal="nutritionToday.calories.goal"
                    unit="kcal"
                    :image="mealIllustration"
                    tone="meal"
                    :href="nutritionLink"
                />
                <DashboardGoalCard
                    label="Hidratación"
                    :description="
                        nutritionToday.water.goal === null
                            ? 'Hoy · Define una meta'
                            : 'Agua de hoy'
                    "
                    :value="nutritionToday.water.value"
                    :goal="nutritionToday.water.goal"
                    unit="ml"
                    :image="dropIllustration"
                    tone="water"
                    :href="nutritionLink"
                />
                <DashboardGoalCard
                    label="Sueño"
                    :description="
                        sleepToday.goal === null
                            ? 'Hoy · Define una meta'
                            : 'Horas registradas hoy'
                    "
                    :value="sleepToday.value"
                    :goal="sleepToday.goal"
                    unit="h"
                    :image="sleepIllustration"
                    tone="sleep"
                    :href="recovery.url({ query: { zone } })"
                />
                <DashboardGoalCard
                    label="Rutina planificada"
                    :description="routineHint"
                    :value="summary.plan.fulfilled"
                    :goal="summary.plan.total || null"
                    unit="sesiones de la semana"
                    :image="trainingIllustration"
                    tone="training"
                    :href="trainingLink"
                />
            </div>
        </section>
        <WeeklyOverview :zone="zone" :days="days" />
        <section v-if="pending.length" class="jf-card space-y-3">
            <h2 class="font-bold">¿Entrenaste en estas fechas?</h2>
            <p class="text-sm text-muted-foreground">
                {{ pending.length }}
                {{
                    pending.length === 1
                        ? 'sesión pendiente'
                        : 'sesiones pendientes'
                }}
                de confirmar. No se marcarán faltas automáticamente.
            </p>
            <div class="flex flex-wrap gap-2">
                <Link
                    v-for="date in [
                        ...new Set(pending.map((s) => s.scheduled_date)),
                    ].slice(0, 5)"
                    :key="date"
                    class="rounded-lg border px-3 py-2 text-sm font-semibold"
                    :href="
                        calendar({
                            query: {
                                date,
                                zone:
                                    page.props.calendarSettings?.timezone ||
                                    Intl.DateTimeFormat().resolvedOptions()
                                        .timeZone,
                            },
                        })
                    "
                    >Revisar {{ date }} →</Link
                >
            </div>
        </section>
        <section v-if="openLogs.length" class="jf-card space-y-3">
            <h2 class="font-bold">Entrenamientos pendientes</h2>
            <Link
                v-for="log in openLogs"
                :key="log.id"
                :href="show.url(log.id)"
                class="flex flex-wrap justify-between gap-2 border-t pt-3"
                ><span
                    >{{ log.name }} · {{ log.started_on_local_date }} ·
                    {{
                        log.status === 'paused' ? 'En pausa' : 'En curso'
                    }}</span
                ><strong>Retomar →</strong></Link
            >
        </section>
        <div
            class="grid grid-cols-1 gap-5 min-[1150px]:grid-cols-[1.16fr_1fr] min-[1150px]:grid-rows-[1fr_auto]"
        >
            <section
                class="jf-card jf-today relative isolate flex min-h-64 flex-col justify-between gap-6 overflow-hidden"
            >
                <img
                    src="/training.svg"
                    alt=""
                    class="pointer-events-none absolute top-1/2 right-0 -z-10 w-[47%] max-w-[330px] -translate-y-1/2"
                />
                <h2
                    class="flex items-center gap-2 text-xs font-bold tracking-widest text-[var(--lime)] uppercase"
                >
                    <Dumbbell class="size-5" />Entrenamiento de hoy
                </h2>
                <div class="w-[56%] space-y-3">
                    <div v-for="s in sessions" :key="s.id" class="space-y-2">
                        <p
                            v-if="s.scheduled_time"
                            class="font-semibold text-zinc-300 tabular-nums"
                        >
                            {{ s.scheduled_time.slice(0, 5) }}
                        </p>
                        <h3 class="jf-title text-2xl wrap-anywhere sm:text-4xl">
                            {{ s.name }}
                        </h3>
                        <span
                            v-if="
                                ['missed', 'recovered', 'attended'].includes(
                                    s.planning_status,
                                )
                            "
                            class="text-sm"
                            >{{
                                s.planning_status === 'attended'
                                    ? 'Asistí sin detalle'
                                    : s.planning_status === 'missed'
                                      ? 'Inasistencia'
                                      : 'Recuperada'
                            }}</span
                        >
                        <StartWorkout
                            v-else
                            class="jf-launch"
                            :slot="s.id"
                            :status="s.planning_status"
                        />
                    </div>
                    <template v-if="!sessions.length"
                        ><p class="jf-title text-3xl sm:text-4xl">
                            {{
                                today?.planned ? 'Día de descanso' : 'Día libre'
                            }}
                        </p>
                        <p class="text-sm text-zinc-300">
                            {{
                                today?.planned
                                    ? 'Tu plan reserva hoy para descansar.'
                                    : 'Sin sesiones programadas para hoy.'
                            }}
                        </p></template
                    >
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="calendar({ query: { date: today?.iso, zone } })"
                        :class="sessions.length ? 'jf-secondary' : 'jf-action'"
                        >{{ today?.planned ? 'Ver semana' : 'Planificar semana'
                        }}<ArrowUpRight class="size-4"
                    /></Link>
                    <StartWorkout class="jf-secondary" />
                </div>
            </section>

            <section
                class="jf-card min-w-0 min-[1150px]:col-start-2 min-[1150px]:row-span-2 min-[1150px]:row-start-1"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="flex items-center gap-2 text-xl font-bold">
                        <ChartNoAxesCombined
                            class="size-5 text-[var(--signal)]"
                        />Resumen semanal
                    </h2>
                    <Link :href="progress()" class="jf-link"
                        >Progreso <ArrowUpRight class="size-4"
                    /></Link>
                </div>
                <div class="my-5 flex items-center gap-4 sm:gap-7">
                    <div
                        class="relative grid size-24 shrink-0 place-items-center sm:size-28"
                    >
                        <svg
                            aria-hidden="true"
                            viewBox="0 0 100 100"
                            class="absolute inset-0 -rotate-90 fill-none stroke-[8]"
                        >
                            <circle
                                cx="50"
                                cy="50"
                                r="43"
                                class="stroke-muted"
                            />
                            <circle
                                v-if="
                                    summary.plan.fulfilled ||
                                    (!summary.plan.total &&
                                        summary.dates.length)
                                "
                                cx="50"
                                cy="50"
                                r="43"
                                pathLength="100"
                                :stroke-dasharray="
                                    (summary.plan.total
                                        ? percent
                                        : (summary.dates.length * 100) / 7) +
                                    ' 100'
                                "
                                stroke-linecap="round"
                                stroke="var(--signal)"
                            />
                        </svg>
                        <strong class="text-2xl tracking-tight tabular-nums">{{
                            summary.plan.total
                                ? percent + '%'
                                : summary.dates.length + '/7'
                        }}</strong>
                    </div>
                    <div class="flex-1 space-y-2 text-sm">
                        <p class="font-bold">
                            {{
                                summary.plan.total
                                    ? 'Plan cumplido'
                                    : 'Días activos'
                            }}
                        </p>
                        <template v-if="summary.plan.total">
                            <p class="text-muted-foreground">
                                {{ summary.plan.fulfilled }} de
                                {{ summary.plan.total }} sesiones
                            </p>
                            <p>En fecha original · {{ summary.plan.onDate }}</p>
                            <p>Recuperadas · {{ summary.plan.recovered }}</p>
                        </template>
                        <p v-else class="text-muted-foreground">
                            Días con asistencia esta semana. Aún no tienes un
                            plan semanal.
                        </p>
                    </div>
                </div>
                <div class="jf-stats">
                    <div v-for="item in highlights" :key="item.label">
                        <strong>{{ item.value }}</strong>{{ item.label }}
                    </div>
                </div>
                <dl class="mt-4 divide-y text-sm">
                    <div
                        v-for="m in details"
                        :key="m.label"
                        class="flex flex-wrap justify-between gap-2 py-2"
                    >
                        <dt class="text-muted-foreground">{{ m.label }}</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ m.value }}
                        </dd>
                    </div>
                </dl>
                <details
                    class="mt-3 text-xs leading-relaxed text-muted-foreground"
                >
                    <summary>Cómo se calcula</summary>
                    <p class="mt-2">
                        Las parciales cuentan como asistencia. El volumen usa
                        series de trabajo confirmadas con carga externa o
                        lastre.
                    </p>
                </details>
            </section>
            <section class="jf-card min-w-0">
                <div
                    class="mb-3 flex flex-wrap items-center justify-between gap-2"
                >
                    <h2 class="flex items-center gap-2 text-xl font-bold">
                        <History class="size-5 text-[var(--signal)]" />Últimas
                        sesiones
                    </h2>
                    <Link :href="history()" class="jf-link"
                        >Historial <ArrowUpRight class="size-4"
                    /></Link>
                </div>
                <p
                    v-if="!recentLogs.length"
                    class="py-3 text-sm text-muted-foreground"
                >
                    Aquí podrás revisar tus entrenamientos cuando termines la
                    primera sesión.
                </p>
                <Link
                    v-for="log in recentLogs"
                    :key="log.id"
                    class="flex items-center gap-3 border-t py-3 text-sm hover:text-[var(--signal)]"
                    :href="history({ query: { workout: log.id } })"
                >
                    <span class="min-w-0 flex-1"
                        ><strong class="block wrap-anywhere">{{
                            log.name
                        }}</strong
                        ><span class="text-xs text-muted-foreground">{{
                            formatDay(log.started_on_local_date)
                        }}</span></span
                    >
                    <span
                        class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold"
                        :class="
                            log.status === 'completed'
                                ? 'text-[var(--signal)]'
                                : 'text-violet-700 dark:text-violet-300'
                        "
                        >{{
                            log.status === 'completed' ? 'Completo' : 'Parcial'
                        }}</span
                    >
                    <ArrowUpRight class="size-4"
                /></Link>
            </section>
        </div>
    </div>
</template>
