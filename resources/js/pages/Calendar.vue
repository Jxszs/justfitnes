<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, onMounted } from 'vue';
import { calendar, routines } from '@/routes';
import { save } from '@/routes/planning';
import AttendancePanel from '@/components/AttendancePanel.vue';
import type { Attendance, FreeLog } from '@/types/attendance';
import { show } from '@/routes/workouts';
import TrainingYear from '@/components/TrainingYear.vue';
import TrainingMonth from '@/components/TrainingMonth.vue';
import RescheduleDialog from '@/components/RescheduleDialog.vue';
const dialog = ref<InstanceType<typeof RescheduleDialog>>();
const eventNames: Record<string, string> = {
    move: 'Movimiento',
    swap: 'Intercambio',
    extra: 'Copia extra',
    advance: 'Adelanto',
    free: 'Sesión libre',
    saved: 'Plantilla extra',
};
type Choice = {
    id: number;
    name: string;
    routine: string;
    routine_id: number;
    version_number: number;
    is_main: number;
    starts_on: string | null;
    ends_on: string | null;
};
type Slot = {
    attendance: Attendance | null;
    id: number;
    original_scheduled_date: string;
    session_kind: string;
    completed_at: string | null;
    scheduled_date: string;
    scheduled_time: string | null;
    session_template_id: number | null;
    planning_status: string;
    snapshot: {
        name: string;
        routine: string;
        version: number;
        minutes: number | null;
        notes: string | null;
        rows: {
            label: string;
            variant_name?: string;
            sets: number;
            min?: number;
            max?: number;
            weight?: number;
            unit?: string;
            seconds?: number;
            distance?: number;
            distance_unit?: string;
            rest?: number;
        }[];
    };
};
type Week = {
    revision: number;
    id: number;
    name: string;
    goal: string | null;
    week_kind: string;
    training_days: number;
    is_locked: number;
    period_revision: number;
    planning_mode: string;
    ends_on: string;
    routine_id: number;
};
type Entry = { template: number; time: string };
const props = defineProps<{
    activity: Record<string, { sessions: number; sets: number }>;
    start: string;
    today: string;
    zone: string;
    options: Choice[];
    week: Week | null;
    slots: Slot[];
    saved: string[];
    focus: string;
    freeLogs: FreeLog[];
    metrics: {
        total: number;
        fulfilled: number;
        onDate: number;
        recovered: number;
    };
    markers: {
        planning_status?: string;
        attendance_status: string | null;
        scheduled_date: string;
        week_kind: string;
        session_kind: string;
    }[];
    events: {
        id: number;
        event_type: string;
        before_date: string | null;
        after_date: string;
        details: { name: string; other: string | null };
    }[];
    future: {
        id: number;
        scheduled_date: string;
        scheduled_time: string | null;
        name: string;
    }[];
    nextRevision: number | null;
}>();
const settings = usePage().props.calendarSettings;
const zone =
    settings?.timezone || Intl.DateTimeFormat().resolvedOptions().timeZone;
function shift(start: string, n: number) {
    const date = new Date(start + 'T12:00:00Z');
    date.setUTCDate(date.getUTCDate() + n);
    return date.toISOString().slice(0, 10);
}
const label = (date: string) =>
    new Date(date + 'T12:00:00Z').toLocaleDateString('es-CL', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
const dates = computed(() =>
    Array.from({ length: 7 }, (_, i) => shift(props.start, i)),
);
const grouped = computed(() =>
    dates.value.map((date) =>
        props.slots.filter((s) => s.scheduled_date === date),
    ),
);
const choices = computed(() =>
    props.options.filter(
        (x, i, list) =>
            list.findIndex((o) => o.routine_id === x.routine_id) === i,
    ),
);
const editing = ref(false),
    notice = ref('');
const form = useForm({
    start: props.start,
    zone,
    weeks: 1,
    count: 3,
    routine: 0,
    mode: 'weekly_fixed',
    distribution: 'restart',
    scope: 'new',
    day: 0,
    revision: 0,
    days: [] as Entry[][],
});
const sequence = computed(() =>
    props.options.filter((t) => t.routine_id === form.routine),
);
const allowed = computed(() =>
    form.mode === 'hybrid' || props.week ? props.options : sequence.value,
);
const trainingDays = computed(
    () => grouped.value.filter((d) => d.length).length,
);
const selected = computed(() => form.days.filter((d) => d.length).length);
const available = computed(
    () => dates.value.filter((d) => d >= props.today).length,
);
function go(date?: string, replace = false, keepMonth = false) {
    notice.value = '';
    router.get(
        calendar.url(),
        { date, zone },
        { replace, preserveState: keepMonth, preserveScroll: keepMonth },
    );
}
onMounted(() => {
    if (
        !settings?.timezone &&
        zone !== props.zone &&
        !new URLSearchParams(window.location.search).has('date')
    )
        go(undefined, true);
});
function begin(scope: string, index = 0) {
    form.clearErrors();
    notice.value = '';
    Object.assign(form, {
        start: props.start,
        zone,
        weeks: 1,
        count: Math.min(3, available.value),
        routine: props.week?.routine_id ?? choices.value[0]?.routine_id ?? 0,
        mode: props.week?.planning_mode ?? 'weekly_fixed',
        distribution: props.week ? 'custom' : 'restart',
        scope,
        day: index,
        revision: props.week?.period_revision ?? 0,
        days: grouped.value.map((slots) =>
            slots.map((s) => ({
                template: s.session_template_id ?? 0,
                time: s.scheduled_time?.slice(0, 5) ?? '',
            })),
        ),
    });
    editing.value = true;
}
function suggest() {
    if (form.distribution === 'custom' || !sequence.value.length) return;
    let n = 0;
    for (const day of form.days)
        for (const entry of day)
            entry.template = sequence.value[n++ % sequence.value.length].id;
}
function add(i: number) {
    form.days[i].push({
        template: sequence.value[0]?.id ?? allowed.value[0]?.id ?? 0,
        time: '',
    });
    suggest();
}
function remove(i: number, j: number) {
    form.days[i].splice(j, 1);
    suggest();
}
function clear() {
    form.days = dates.value.map(() => []);
}
function submit() {
    if (
        form.scope === 'remaining' &&
        !window.confirm(
            '¿Aplicar esta distribución al mismo día de todas las semanas restantes de este período?',
        )
    )
        return;
    form.post(save.url(), {
        onSuccess: () => {
            editing.value = false;
            notice.value = 'Planificación guardada.';
            window.scrollTo(0, 0);
        },
    });
}
function original(id: number) {
    return id
        ? props.slots.find((s) => s.session_template_id === id)?.snapshot.name
        : 'Entrenamiento libre';
}
const preview = computed(() => {
    const list = sequence.value;
    if (!list.length || form.distribution !== 'rotate' || form.weeks < 2)
        return '';
    const n = form.days.flat().length;
    return Array.from(
        { length: n },
        (_, i) => list[(n + i) % list.length].name,
    ).join(' → ');
});
</script>
<template>
    <Head title="Calendario" />
    <div class="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="jf-title text-3xl sm:text-5xl">Calendario</h1>
            <button
                v-if="
                    !editing && available && options.length && !week?.is_locked
                "
                class="jf-action"
                @click="begin(week ? 'week' : 'new')"
            >
                {{ week ? 'Editar semana' : 'Planificar semana' }}
            </button>
        </header>
        <section v-if="week && !editing" class="jf-card space-y-2">
            <p class="font-semibold">
                {{ week.name }} · hasta el {{ label(week.ends_on) }}
            </p>
            <p v-if="week.goal">{{ week.goal }}</p>
            <button
                v-if="dates[6] === week.ends_on"
                class="pill"
                @click="go(shift(week.ends_on, 1))"
            >
                Ver semana posterior al bloque
            </button>
            <Link
                v-if="dates[6] === week.ends_on"
                :href="routines({ query: { continuidad: week.routine_id } })"
                class="jf-link"
            >
                Opciones de continuidad
            </Link>
        </section>
        <TrainingYear
            v-if="!editing"
            :focus="focus"
            :activity="activity"
            @pick="go($event, false, true)"
        />
        <TrainingMonth
            v-if="!editing"
            :focus="focus"
            :first="settings?.firstDay ?? 1"
            :today="today"
            :start="start"
            :end="dates[6]"
            :markers="[
                ...markers,
                ...freeLogs.map((l) => ({
                    scheduled_date: l.recorded_for_date,
                    session_kind: l.recovery ? 'recovery' : 'extra',
                    week_kind: 'habitual',
                    attendance_status: 'present',
                })),
            ]"
            :local-today="today"
            @pick="go($event, false, true)"
        />
        <RescheduleDialog
            v-if="week && !editing"
            ref="dialog"
            :zone="zone"
            :week="week"
            :today="today"
            :dates="dates"
            :slots="slots"
            :options="options"
            :future="future"
            :next-revision="nextRevision"
            @saved="notice = $event"
        />
        <section class="jf-card space-y-4">
            <div class="flex items-center justify-between gap-2">
                <button
                    aria-label="Semana anterior"
                    class="pill"
                    :disabled="editing"
                    @click="go(shift(start, -1))"
                >
                    ←
                </button>
                <h2 class="text-center text-base font-bold sm:text-xl">
                    {{ label(start) }} – {{ label(dates[6]) }} ·
                    {{ dates[6].slice(0, 4) }}
                </h2>
                <button
                    aria-label="Semana siguiente"
                    class="pill"
                    :disabled="editing"
                    @click="go(shift(start, 7))"
                >
                    →
                </button>
            </div>
            <p
                v-if="
                    week &&
                    (new Date(start + 'T12:00:00Z').getUTCDay() || 7) !==
                        (settings?.firstDay ?? 1)
                "
                class="text-sm"
            >
                Este plan mantiene su semana original. Tu preferencia se aplica
                a las semanas sin plan.
            </p>
            <div v-if="!editing" class="flex flex-wrap items-center gap-2">
                <button class="pill" @click="go()">Hoy</button>
                <input
                    type="date"
                    :value="start"
                    aria-label="Ir a fecha"
                    @change="go(($event.target as HTMLInputElement).value)"
                />
                <select
                    v-if="saved.length"
                    aria-label="Semanas guardadas"
                    :value="week ? start : ''"
                    @change="go(($event.target as HTMLSelectElement).value)"
                >
                    <option disabled value="">Semanas guardadas</option>
                    <option v-for="date in saved" :key="date" :value="date">
                        {{ date }}
                    </option>
                </select>
            </div>
            <div v-if="week" class="flex flex-wrap items-center gap-3 text-sm">
                <strong
                    class="rounded-lg px-3 py-1"
                    :class="
                        week.week_kind === 'adapted'
                            ? 'bg-blue-100 text-blue-900'
                            : 'bg-emerald-100 text-emerald-900'
                    "
                    >{{
                        week.week_kind === 'adapted'
                            ? 'Semana adaptada'
                            : 'Semana habitual'
                    }}</strong
                >
                <span class="wrap-anywhere"
                    >{{ week.name }} · {{ trainingDays }}
                    {{ trainingDays === 1 ? 'día' : 'días' }} ·
                    {{ slots.length }}
                    {{ slots.length === 1 ? 'sesión' : 'sesiones' }} · Hasta
                    {{ week.ends_on }}</span
                >
            </div>
            <p v-else-if="!editing" class="text-muted-foreground">
                Esta semana aún no tiene planificación.
            </p>
            <p v-if="!options.length" class="text-sm">
                Para planificar necesitas una sesión con ejercicios disponibles.
                <Link class="font-bold underline" :href="routines.url()"
                    >Ver mis rutinas</Link
                >
            </p>
        </section>
        <p v-if="notice" role="status">{{ notice }}</p>
        <template v-if="!editing">
            <section
                v-if="metrics.total"
                class="grid gap-3 rounded-xl border p-4 text-sm sm:grid-cols-2"
            >
                <div>
                    Sesiones cumplidas
                    <strong class="text-lg"
                        >{{ metrics.fulfilled }} / {{ metrics.total }}</strong
                    >
                </div>
                <div>
                    En la fecha original
                    <strong class="text-lg"
                        >{{ metrics.onDate }} / {{ metrics.total }}</strong
                    >
                </div>
                <p class="text-muted-foreground sm:col-span-2">
                    Plan original de esta semana ·
                    {{ metrics.recovered }}
                    {{
                        metrics.recovered === 1 ? 'recuperada' : 'recuperadas'
                    }}. Las parciales cuentan como asistencia. Las extras no
                    aumentan el cumplimiento.
                </p>
            </section>
            <details v-if="events.length" class="rounded-xl border p-4">
                <summary class="cursor-pointer font-bold">
                    Cambios de agenda · {{ events.length }}
                </summary>
                <p
                    v-for="event in events"
                    :key="event.id"
                    class="mt-3 border-t pt-2 text-sm wrap-anywhere"
                >
                    <strong
                        >{{ eventNames[event.event_type] }} ·
                        {{ event.details.name }}</strong
                    >
                    {{ event.details.other ? ' ↔ ' + event.details.other : ''
                    }}<br />
                    {{
                        event.before_date
                            ? label(event.before_date) + ' → '
                            : ''
                    }}{{ label(event.after_date) }}
                </p>
            </details>
            <section
                v-for="(date, i) in dates"
                :key="date"
                class="day grid gap-3 rounded-xl border p-4 sm:grid-cols-[8rem_1fr_auto]"
                :class="date === today ? 'border-[var(--signal)] bg-card' : ''"
            >
                <h3 class="font-bold capitalize">
                    {{ label(date) }}
                    <span
                        v-if="date === today"
                        class="block text-xs text-[var(--signal)]"
                        >Hoy</span
                    >
                </h3>
                <div class="min-w-0 space-y-3 wrap-anywhere">
                    <Link
                        v-for="free in freeLogs.filter(
                            (l) => l.recorded_for_date === date,
                        )"
                        :key="free.id"
                        class="block rounded-xl border p-3 text-sm"
                        :href="show.url(free.workout_session_id)"
                        >✓ {{ free.name }} ·
                        {{ free.status === 'partial' ? 'Parcial' : 'Completo' }}
                        · {{ free.recovery ? 'Recuperación' : 'Extra' }} →</Link
                    >
                    <p
                        v-if="
                            !grouped[i].length &&
                            !freeLogs.some((l) => l.recorded_for_date === date)
                        "
                        class="text-muted-foreground"
                    >
                        {{ week ? 'Descanso' : 'Sin planificar' }}
                    </p>
                    <button
                        v-if="
                            week &&
                            !week.is_locked &&
                            date >= today &&
                            !grouped[i].length
                        "
                        class="pill"
                        @click="dialog?.open(date)"
                    >
                        Entrenar en descanso
                    </button>
                    <div
                        v-for="slot in grouped[i]"
                        :key="slot.id"
                        class="space-y-2"
                    >
                        <details class="rounded-xl bg-muted p-3">
                            <summary class="cursor-pointer font-semibold">
                                {{ slot.scheduled_time?.slice(0, 5) }}
                                {{ slot.snapshot.name }}
                                <span
                                    v-if="slot.snapshot.version"
                                    class="text-sm font-normal text-muted-foreground"
                                >
                                    · {{ slot.snapshot.routine }} · v{{
                                        slot.snapshot.version
                                    }}</span
                                >
                                <strong
                                    v-if="slot.session_kind === 'extra'"
                                    class="text-sm text-[var(--signal)]"
                                >
                                    · Extra</strong
                                >
                                <strong
                                    v-else-if="slot.session_kind === 'advance'"
                                    class="text-sm text-[var(--signal)]"
                                >
                                    · Adelanto</strong
                                >
                                <span
                                    v-if="slot.original_scheduled_date !== date"
                                    class="text-xs"
                                >
                                    · Antes
                                    {{
                                        label(slot.original_scheduled_date)
                                    }}</span
                                >
                            </summary>
                            <p
                                v-if="slot.snapshot.minutes"
                                class="mt-2 text-sm"
                            >
                                {{ slot.snapshot.minutes }} min
                            </p>
                            <p class="my-2 text-sm">
                                {{ slot.snapshot.notes }}
                            </p>
                            <p
                                v-for="(r, j) in slot.snapshot.rows"
                                :key="j"
                                class="border-t py-2 text-sm"
                            >
                                {{ r.label }} {{ r.variant_name }} ·
                                {{ r.sets }} series
                                {{ r.min ? '× ' + r.min : ''
                                }}{{
                                    r.max && r.max !== r.min ? '–' + r.max : ''
                                }}
                                {{
                                    r.weight != null
                                        ? ' · ' + r.weight + ' ' + r.unit
                                        : ''
                                }}
                                {{ r.seconds ? ' · ' + r.seconds + ' s' : '' }}
                                {{
                                    r.distance
                                        ? ' · ' +
                                          r.distance +
                                          ' ' +
                                          r.distance_unit
                                        : ''
                                }}
                                {{
                                    r.rest != null
                                        ? ' · Descanso ' + r.rest + ' s'
                                        : ''
                                }}
                            </p>
                        </details>
                        <AttendancePanel
                            :slot="slot"
                            @saved="notice = $event"
                            :today="today"
                            :zone="zone"
                            :free="freeLogs"
                        />
                        <button
                            v-if="
                                week &&
                                !week.is_locked &&
                                slot.session_kind !== 'recovery' &&
                                !slot.completed_at &&
                                ['planned', 'rescheduled'].includes(
                                    slot.planning_status,
                                )
                            "
                            class="pill"
                            @click="dialog?.open(date, slot.id)"
                        >
                            {{
                                date < today
                                    ? 'Reorganizar fechas pasadas'
                                    : 'Reprogramar'
                            }}
                        </button>
                    </div>
                </div>
                <button
                    v-if="
                        week &&
                        !week.is_locked &&
                        date >= today &&
                        grouped[i].every(
                            (s) =>
                                s.session_kind !== 'recovery' &&
                                ['planned', 'rescheduled'].includes(
                                    s.planning_status,
                                ),
                        ) &&
                        options.length
                    "
                    class="pill self-start justify-self-start"
                    @click="begin('day', i)"
                >
                    Editar día
                </button>
            </section>
        </template>
        <form v-else class="space-y-4" @submit.prevent="submit">
            <section v-if="!week" class="jf-card space-y-4">
                <h2 class="text-lg font-bold">1. Define tu semana</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label
                        >Días de entrenamiento<select
                            v-model.number="form.count"
                            @change="clear"
                        >
                            <option v-for="n in available" :key="n" :value="n">
                                {{ n }}
                            </option>
                        </select></label
                    >
                    <label
                        >Semanas consecutivas<input
                            v-model.number="form.weeks"
                            type="number"
                            required
                            min="1"
                            max="26"
                    /></label>
                    <label
                        >Rutina base<select
                            v-model.number="form.routine"
                            @change="clear"
                        >
                            <option
                                v-for="c in choices"
                                :key="c.routine_id"
                                :value="c.routine_id"
                            >
                                {{ c.routine }}
                                {{ c.is_main ? '· Principal' : '' }}
                            </option>
                        </select></label
                    >
                    <label
                        >Modalidad<select v-model="form.mode" @change="clear">
                            <option value="weekly_fixed">Semanal fija</option>
                            <option value="hybrid">
                                Híbrida · combinar rutinas
                            </option>
                        </select></label
                    >
                    <label
                        >Distribución<select
                            v-model="form.distribution"
                            @change="suggest"
                        >
                            <option value="restart">
                                Reiniciar cada semana
                            </option>
                            <option value="rotate">Rotación continua</option>
                            <option value="custom">Personalizada</option>
                        </select></label
                    >
                </div>
                <p class="text-sm text-muted-foreground">
                    Del {{ start }} al
                    {{ shift(start, 7 * (form.weeks || 1) - 1) }}. Cada fecha
                    cuenta una vez aunque tenga varias sesiones.
                </p>
                <p
                    v-if="sequence[0]?.starts_on || sequence[0]?.ends_on"
                    class="text-sm"
                >
                    Vigencia de la rutina ·
                    {{ sequence[0].starts_on || 'Inicio libre' }} —
                    {{ sequence[0].ends_on || 'Sin límite' }}
                </p>
                <h2 class="font-bold">
                    2. Elige los días · {{ selected }} de {{ form.count }}
                </h2>
                <div class="grid grid-cols-4 gap-2 sm:grid-cols-7">
                    <button
                        v-for="(date, i) in dates"
                        :key="date"
                        type="button"
                        class="pill"
                        :aria-pressed="!!form.days[i].length"
                        :disabled="
                            date < today ||
                            (!form.days[i].length && selected >= form.count)
                        "
                        @click="
                            form.days[i].length
                                ? ((form.days[i] = []), suggest())
                                : add(i)
                        "
                    >
                        {{ label(date) }}
                    </button>
                </div>
                <p v-if="available < 7" class="text-sm">
                    Para empezar con siete días disponibles, elige la semana
                    siguiente.
                </p>
                <p v-if="preview" class="text-sm">
                    La próxima semana · {{ preview }}
                </p>
                <p class="text-sm text-muted-foreground">
                    Al cambiar una sesión manualmente se usará distribución
                    personalizada. Las fechas sin sesiones serán descansos.
                </p>
            </section>
            <section v-else class="jf-card">
                <label v-if="form.scope !== 'week'"
                    >Aplicar cambios<select v-model="form.scope">
                        <option value="day">Solo este día</option>
                        <option value="remaining">
                            Este día y el mismo día de las semanas restantes
                        </option>
                    </select></label
                >
                <h2 v-else class="font-bold">Cambiar solo esta semana</h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    Quita todas las sesiones de un día para dejarlo como
                    descanso. Las rutinas originales no cambian.
                </p>
            </section>
            <template v-for="(day, i) in form.days" :key="dates[i]">
                <section
                    v-if="
                        dates[i] >= today &&
                        (form.scope === 'week' ||
                            (form.scope === 'new'
                                ? day.length
                                : i === form.day))
                    "
                    class="jf-card space-y-3"
                >
                    <h3 class="font-bold capitalize">
                        {{ label(dates[i]) }}
                        {{ day.length ? '' : ' · Descanso' }}
                    </h3>
                    <div
                        v-for="(entry, j) in day"
                        :key="j"
                        class="grid items-end gap-2 sm:grid-cols-[1fr_9rem_auto]"
                    >
                        <label
                            >Sesión {{ j + 1
                            }}<select
                                v-model.number="entry.template"
                                required
                                @change="form.distribution = 'custom'"
                            >
                                <option
                                    v-if="
                                        !allowed.some(
                                            (t) => t.id === entry.template,
                                        )
                                    "
                                    :value="entry.template"
                                    disabled
                                >
                                    {{ original(entry.template) }}
                                    {{
                                        entry.template
                                            ? '· Versión anterior'
                                            : ''
                                    }}
                                </option>
                                <option
                                    v-for="option in allowed"
                                    :key="option.id"
                                    :value="option.id"
                                >
                                    {{ option.name }} · {{ option.routine }} ·
                                    v{{ option.version_number }}
                                </option>
                            </select></label
                        >
                        <label
                            >Hora opcional<input
                                v-model="entry.time"
                                type="time"
                        /></label>
                        <button
                            type="button"
                            class="pill"
                            @click="remove(i, j)"
                        >
                            Quitar
                        </button>
                    </div>
                    <button
                        type="button"
                        class="pill"
                        :disabled="day.length >= 4"
                        @click="add(i)"
                    >
                        + Añadir sesión
                    </button>
                </section>
            </template>
            <p
                v-for="message in form.errors"
                :key="message"
                role="alert"
                class="text-destructive"
            >
                {{ message }}
            </p>
            <div class="flex flex-wrap gap-3">
                <button
                    class="jf-action"
                    :disabled="
                        form.processing || (!week && selected !== form.count)
                    "
                >
                    Guardar planificación</button
                ><button
                    class="pill"
                    type="button"
                    :disabled="form.processing"
                    @click="editing = false"
                >
                    Cancelar
                </button>
            </div>
        </form>
    </div>
</template>
<style scoped>
button {
    cursor: pointer;
    font-weight: 600;
}
button:disabled {
    opacity: 0.45;
    cursor: default;
}
.pill,
input,
select {
    background: var(--background);
    border: 1px solid var(--border);
    border-radius: 0.65rem;
    padding: 0.6rem;
    font-size: 0.875rem;
    max-width: 100%;
    min-width: 0;
}
label {
    display: block;
    font-size: 0.875rem;
    min-width: 0;
}
label input,
label select {
    display: block;
    width: 100%;
    margin-top: 0.25rem;
}
.pill[aria-pressed='true'] {
    background: var(--lime);
    color: #141613;
}
.pill:hover:not(:disabled) {
    border-color: var(--signal);
}
</style>
