<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    ChartNoAxesCombined,
    History,
    Dumbbell,
} from '@lucide/vue';
import DashboardCard from '@/components/DashboardCard.vue';
import { useTrainingWeek } from '@/composables/useTrainingWeek';
import WeeklyOverview from '@/components/WeeklyOverview.vue';
import { computed, watch, ref, onMounted, onUnmounted } from 'vue';
import { history, calendar } from '@/routes';
import StartWorkout from '@/components/StartWorkout.vue';
import { show } from '@/routes/workouts';
type Workout = {
    id: number;
    name: string;
    status: string;
    started_on_local_date: string;
};
const props = defineProps<{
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
const week = useTrainingWeek();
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
const compliance = computed(() => [
    {
        label: 'Plan cumplido',
        value: props.summary.plan.fulfilled,
        color: 'bg-[var(--signal)]',
    },
    {
        label: 'En fecha original',
        value: props.summary.plan.onDate,
        color: 'bg-violet-500',
    },
]);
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
        { label: 'Volumen', value: s.volume.toLocaleString('es-CL') + ' kg' },
    ];
});
function alignWeek() {
    const zone =
        page.props.calendarSettings?.timezone ||
        Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (props.summary.start !== week.value.days[0].iso)
        router.reload({ data: { zone } });
}
onMounted(alignWeek);
watch(() => week.value.days[0].iso, alignWeek);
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
            <span class="text-sm text-muted-foreground">{{ week.date }}</span>
        </header>
        <WeeklyOverview :days="days" />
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
        <div class="grid gap-5 lg:grid-cols-[1.3fr_1fr]">
            <section
                class="jf-card relative isolate flex flex-col justify-between gap-7 overflow-hidden lg:row-span-2"
            >
                <div class="jf-stripes absolute inset-0 -z-10"></div>
                <h2
                    class="jf-title flex items-center gap-3 text-lg text-[var(--signal)]"
                >
                    <Dumbbell />Entrenamiento de hoy
                </h2>
                <div class="space-y-2">
                    <p
                        v-for="s in sessions"
                        :key="s.id"
                        class="text-2xl font-bold wrap-anywhere"
                    >
                        {{ s.scheduled_time?.slice(0, 5) }} {{ s.name }}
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
                        ><StartWorkout
                            v-else
                            :slot="s.id"
                            :status="s.planning_status"
                        />
                    </p>
                    <p v-if="!sessions.length" class="text-2xl font-bold">
                        {{
                            today?.planned
                                ? 'Día de descanso'
                                : 'Todavía no tienes un entrenamiento programado.'
                        }}
                    </p>
                </div>
                <Link
                    :href="
                        calendar({
                            query: {
                                date: today?.iso,
                                zone:
                                    page.props.calendarSettings?.timezone ||
                                    Intl.DateTimeFormat().resolvedOptions()
                                        .timeZone,
                            },
                        })
                    "
                    class="jf-action sm:self-start"
                >
                    {{ today?.planned ? 'Ver semana' : 'Planificar semana' }}
                    <ArrowUpRight class="size-5"
                /></Link>
                <div><StartWorkout /></div>
            </section>
            <DashboardCard
                title="Resumen semanal"
                :message="summary.start + ' → ' + summary.end"
                :icon="ChartNoAxesCombined"
            >
                <div class="mt-4 grid grid-cols-3 gap-2">
                    <div
                        v-for="item in highlights"
                        :key="item.label"
                        class="min-w-0 rounded-xl bg-muted p-2 sm:p-3"
                    >
                        <div class="text-xl font-bold tabular-nums">
                            {{ item.value }}
                        </div>
                        <div class="text-xs">{{ item.label }}</div>
                    </div>
                </div>
                <div v-if="summary.plan.total" class="mt-4 space-y-2 text-sm">
                    <div v-for="metric in compliance" :key="metric.label">
                        <div class="flex justify-between">
                            <span>{{ metric.label }}</span
                            ><strong
                                >{{ metric.value }} /
                                {{ summary.plan.total }}</strong
                            >
                        </div>
                        <div
                            class="mt-1 h-2 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full"
                                :class="metric.color"
                                :style="{
                                    width:
                                        (100 * metric.value) /
                                            summary.plan.total +
                                        '%',
                                }"
                            ></div>
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Recuperadas del plan · {{ summary.plan.recovered }}
                    </p>
                </div>
                <p v-else class="mt-4 text-sm text-muted-foreground">
                    Sin sesiones previstas en el plan original.
                </p>
                <dl class="mt-4 divide-y border-t text-sm">
                    <div
                        v-for="m in details"
                        :key="m.label"
                        class="flex flex-wrap justify-between gap-2 py-2"
                    >
                        <dt>{{ m.label }}</dt>
                        <dd class="font-medium tabular-nums">{{ m.value }}</dd>
                    </div>
                </dl>
                <p class="mt-2 text-xs text-muted-foreground">
                    Las parciales cuentan como asistencia. El volumen usa series
                    de trabajo confirmadas con carga externa o lastre.
                </p>
            </DashboardCard>
            <DashboardCard
                title="Últimas sesiones"
                :message="
                    recentLogs.length
                        ? 'Abre una sesión para revisar tus series.'
                        : 'Aún no has registrado entrenamientos.'
                "
                :icon="History"
                ><Link
                    v-for="log in recentLogs"
                    :key="log.id"
                    class="block border-b py-2 text-sm"
                    :href="history({ query: { workout: log.id } })"
                    >{{ log.name }} ·
                    {{ log.status === 'completed' ? 'Completo' : 'Parcial' }} ·
                    {{ log.started_on_local_date }}</Link
                ><Link
                    :href="history()"
                    class="mt-3 inline-flex min-h-11 items-center gap-1 text-sm font-bold text-[var(--signal)]"
                    >Ver historial <ArrowUpRight class="size-4" /></Link
            ></DashboardCard>
        </div>
    </div>
</template>
