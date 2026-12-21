<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';
import { destroy, goal, index, save } from '@/routes/recovery';

type Metric = 'sleepHours' | 'sleepQuality' | 'energy' | 'fatigue';
type Day = Record<Metric, number | null> & { id: number; day: string };
type Entry = Day & { notes: string | null; revision: number };
const props = defineProps<{
    day: string;
    today: string;
    zone: string;
    hasAccountZone: boolean;
    sleepGoal: number | null;
    start: string;
    entry: Entry | null;
    week: Day[];
    recent: string[];
    summary: Record<Metric, { average: number | null; count: number }>;
}>();
const page = usePage();
const metricLabels: Record<Metric, string> = {
    sleepHours: 'Horas dormidas',
    sleepQuality: 'Calidad del sueño',
    energy: 'Energía',
    fatigue: 'Fatiga',
};
const scales = [
    { key: 'sleepQuality', low: 'Muy mala', high: 'Muy buena' },
    { key: 'energy', low: 'Muy baja', high: 'Muy alta' },
    { key: 'fatigue', low: 'Muy baja', high: 'Muy alta' },
] as const;
const sleepTarget = useForm({ hours: '', zone: props.zone });
watch(
    [() => props.sleepGoal, () => props.zone],
    ([hours, zone]) => {
        sleepTarget.hours = hours === null ? '' : String(hours);
        sleepTarget.zone = zone;
    },
    { immediate: true },
);
const dateInput = ref(props.day);
const deleting = ref(false);
const saved = ref('');
const form = useForm({
    id: null as number | null,
    revision: 0,
    day: props.day,
    zone: props.zone,
    sleepHours: '',
    sleepQuality: null as number | null,
    energy: null as number | null,
    fatigue: null as number | null,
    notes: '',
});

function sync(entry: Entry | null = props.entry) {
    Object.assign(form, {
        id: entry?.id ?? null,
        revision: entry?.revision ?? 0,
        day: props.day,
        zone: props.zone,
        sleepHours: entry?.sleepHours != null ? String(entry.sleepHours) : '',
        sleepQuality: entry?.sleepQuality ?? null,
        energy: entry?.energy ?? null,
        fatigue: entry?.fatigue ?? null,
        notes: entry?.notes ?? '',
    });
    form.clearErrors();
}
watch(
    [() => props.day, () => props.zone],
    () => {
        dateInput.value = props.day;
        saved.value = '';
        sync();
    },
    { immediate: true },
);

const labelDate = (day: string) =>
    new Date(day + 'T12:00:00Z').toLocaleDateString('es-CL', {
        dateStyle: 'medium',
        timeZone: 'UTC',
    });
const dayLink = (date: string) => index({ query: { date, zone: props.zone } });
function shift(day: string, days: number) {
    const date = new Date(day + 'T12:00:00Z');
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
}
function metricValue(metric: Metric, value: number) {
    const amount = value.toLocaleString('es-CL', { maximumFractionDigits: 2 });
    return metric === 'sleepHours' ? amount + ' h' : amount + ' / 5';
}
function pickDate() {
    router.get(
        index.url(),
        { date: dateInput.value, zone: props.zone },
        { preserveScroll: true },
    );
}
function submit() {
    saved.value = '';
    form.put(save.url(), {
        preserveScroll: true,
        onSuccess: (response) => {
            sync(response.props.entry as Entry | null);
            saved.value = 'Registro guardado.';
        },
    });
}
function remove() {
    if (
        form.id === null ||
        !window.confirm('¿Eliminar el registro de recuperación de este día?')
    )
        return;
    router.delete(destroy.url(form.id), {
        data: { revision: form.revision, zone: props.zone },
        preserveScroll: true,
        onStart: () => {
            deleting.value = true;
            saved.value = '';
        },
        onFinish: () => {
            deleting.value = false;
        },
        onSuccess: () => {
            sync(null);
            saved.value = 'Registro eliminado.';
        },
    });
}
function reloadDay() {
    router.get(
        index.url(),
        { date: props.day, zone: props.zone },
        { preserveState: false, preserveScroll: true },
    );
}
onMounted(() => {
    const query = new URLSearchParams(window.location.search);
    const local = Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (
        !props.hasAccountZone &&
        !query.has('zone') &&
        local &&
        local !== props.zone
    ) {
        const date = query.get('date');
        router.get(
            index.url(),
            date ? { zone: local, date } : { zone: local },
            { replace: true },
        );
    }
});
</script>

<template>
    <Head title="Recuperación personal" />
    <div class="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-8">
        <header class="space-y-3">
            <h1 class="jf-title text-3xl sm:text-5xl">Recuperación personal</h1>
            <div class="flex flex-wrap items-center gap-3">
                <Link :href="dayLink(shift(day, -1))" class="chip"
                    >Día anterior</Link
                >
                <Link
                    v-if="day < today"
                    :href="dayLink(shift(day, 1))"
                    class="chip"
                    >Día siguiente</Link
                >
                <Link
                    v-if="day !== today"
                    :href="dayLink(today)"
                    class="jf-link"
                    >Hoy</Link
                >
            </div>
            <form
                class="flex flex-wrap items-end gap-2"
                @submit.prevent="pickDate"
            >
                <label class="space-y-1"
                    ><span class="block">Fecha del registro</span>
                    <input
                        v-model="dateInput"
                        type="date"
                        :max="today"
                        required
                        class="rounded-lg border bg-background p-2"
                    />
                </label>
                <button class="jf-action">Ver día</button>
            </form>
        </header>

        <details class="jf-card space-y-3">
            <summary class="cursor-pointer font-semibold">
                Mi meta de sueño
            </summary>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="
                    sleepTarget.put(goal.url(), { preserveScroll: true })
                "
            >
                <label class="space-y-1"
                    ><span class="block">Horas de sueño al día</span>
                    <input
                        v-model="sleepTarget.hours"
                        inputmode="decimal"
                        class="w-full rounded-lg border bg-background p-2"
                    />
                </label>
                <button class="jf-action" :disabled="sleepTarget.processing">
                    Guardar meta de sueño
                </button>
            </form>
            <p class="text-sm text-muted-foreground">
                Se aplica desde hoy. Deja el campo vacío para quitar la meta.
            </p>
            <p
                v-if="sleepTarget.errors.hours"
                role="alert"
                class="text-destructive"
            >
                {{ sleepTarget.errors.hours }}
            </p>
            <p v-if="sleepTarget.recentlySuccessful" role="status">
                Meta de sueño guardada.
            </p>
        </details>
        <section class="jf-card space-y-4">
            <h2 class="text-xl font-bold">Registro del {{ labelDate(day) }}</h2>
            <form class="space-y-3" @submit.prevent="submit">
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="space-y-1">
                        <span class="block font-medium">Horas dormidas</span>
                        <input
                            v-model="form.sleepHours"
                            inputmode="decimal"
                            aria-describedby="sleep-help"
                            class="w-full rounded-lg border bg-background p-2"
                        />
                        <span
                            id="sleep-help"
                            class="block text-sm text-muted-foreground"
                            >Registra el sueño en el día en que despertaste. Por
                            ejemplo, 7,5 equivale a 7 horas y 30 minutos.</span
                        >
                    </label>
                    <label
                        v-for="scale in scales"
                        :key="scale.key"
                        class="space-y-1"
                    >
                        <span
                            :id="'recovery-label-' + scale.key"
                            class="block font-medium"
                            >{{ metricLabels[scale.key] }}</span
                        >
                        <select
                            v-model="form[scale.key]"
                            :aria-labelledby="'recovery-label-' + scale.key"
                            class="w-full rounded-lg border bg-background p-2"
                        >
                            <option :value="null">Sin dato</option>
                            <option
                                v-for="score in 5"
                                :key="score"
                                :value="score"
                            >
                                {{ score
                                }}{{
                                    score === 1
                                        ? ' · ' + scale.low
                                        : score === 5
                                          ? ' · ' + scale.high
                                          : ''
                                }}
                            </option>
                        </select>
                    </label>
                </div>
                <label class="block space-y-1">
                    <span class="block font-medium">Nota opcional</span>
                    <textarea
                        v-model="form.notes"
                        maxlength="500"
                        rows="2"
                        class="w-full rounded-lg border bg-background p-2"
                    ></textarea>
                </label>
                <ul
                    v-if="form.hasErrors"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    <li
                        v-for="[key, message] in Object.entries(
                            form.errors,
                        ).filter(([key]) => key !== 'entry')"
                        :key="key"
                    >
                        {{ message }}
                    </li>
                </ul>
                <div
                    v-if="page.props.errors.entry"
                    class="flex flex-wrap items-center gap-3 text-sm"
                    role="alert"
                >
                    <p class="text-destructive">
                        {{ page.props.errors.entry }}
                    </p>
                    <button type="button" class="jf-link" @click="reloadDay">
                        Recargar día
                    </button>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <button
                        class="jf-action"
                        :disabled="form.processing || deleting"
                    >
                        Guardar recuperación
                    </button>
                    <button
                        v-if="form.id !== null"
                        type="button"
                        class="jf-link"
                        :disabled="form.processing || deleting"
                        @click="remove"
                    >
                        Eliminar registro
                    </button>
                    <p v-if="saved" role="status" class="text-sm">
                        {{ saved }}
                    </p>
                </div>
            </form>
        </section>

        <section class="jf-card space-y-4">
            <div>
                <h2 class="text-xl font-bold">Resumen de 7 días</h2>
                <p class="text-sm text-muted-foreground">
                    {{ labelDate(start) }} al {{ labelDate(day) }}
                </p>
            </div>
            <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div
                    v-for="(item, key) in summary"
                    :key="key"
                    class="min-w-0 rounded-lg bg-muted p-3"
                >
                    <dt class="text-sm">{{ metricLabels[key] }}</dt>
                    <dd class="font-bold">
                        {{
                            item.average === null
                                ? 'Sin datos'
                                : metricValue(key, item.average)
                        }}
                    </dd>
                    <dd class="text-xs text-muted-foreground">
                        {{ item.count }}
                        {{
                            item.count === 1
                                ? 'día registrado'
                                : 'días registrados'
                        }}
                    </dd>
                </div>
            </dl>
            <p v-if="!week.length" class="text-sm text-muted-foreground">
                No hay registros en este período.
            </p>
            <ul v-else class="divide-y">
                <li v-for="item in week" :key="item.id" class="space-y-2 py-3">
                    <Link :href="dayLink(item.day)" class="jf-link">{{
                        labelDate(item.day)
                    }}</Link>
                    <dl class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                        <div v-for="(label, key) in metricLabels" :key="key">
                            <dt class="text-muted-foreground">{{ label }}</dt>
                            <dd>
                                {{
                                    item[key] === null
                                        ? 'Sin dato'
                                        : metricValue(key, item[key])
                                }}
                            </dd>
                        </div>
                    </dl>
                </li>
            </ul>
        </section>
        <section v-if="recent.length" class="jf-card space-y-3">
            <h2 class="text-xl font-bold">Fechas con registro</h2>
            <div class="flex flex-wrap gap-2">
                <Link
                    v-for="date in recent"
                    :key="date"
                    :href="dayLink(date)"
                    :aria-current="date === day ? 'date' : undefined"
                    class="chip"
                    >{{ labelDate(date) }}</Link
                >
            </div>
        </section>
    </div>
</template>
