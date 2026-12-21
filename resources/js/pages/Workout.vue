<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { dashboard, exercises, history } from '@/routes';
import { useWorkoutSync } from '@/composables/useWorkoutSync';

import type { Snapshot } from '@/lib/workoutMerge';
type Value = number | null | '';
type Actual = {
    actual_weight_milli: number | null;
    actual_weight_unit: string | null;
    actual_reps: number | null;
    actual_duration_seconds: number | null;
    actual_distance: number | null;
    actual_distance_unit: string | null;
    actual_load_type: string | null;
    actual_load_scope: string | null;
    side: string;
};
type Series = Actual & {
    id: number;
    set_number: number;
    set_purpose: string;
    is_extra: boolean;
    is_completed: boolean;
    planned_reps_min: number | null;
    planned_reps_max: number | null;
    planned_weight_milli: number | null;
    planned_weight_unit: string | null;
    planned_duration_seconds: number | null;
    planned_distance: number | null;
    planned_distance_unit: string | null;
    previous: (Actual & { previous_date: string }) | null;
    reached_failure: boolean;
    notes: string | null;
    is_precopied: boolean;
    version: number;
};
type Row = {
    id: number;
    exercise_id: number;
    name_snapshot: string;
    variant_snapshot: string | null;
    tracking_mode: string;
    is_substitution: boolean;
    substitution_reason: string | null;
    is_extra: boolean;
    sets: Series[];
    notes: string | null;
};
type Input = {
    set: number;
    weight: Value;
    unit: string;
    reps: Value;
    seconds: Value;
    distance: Value;
    distance_unit: string;
    scope: string;
    load: string;
    side: string;
    failure: boolean;
    done: boolean;
    notes: string | null;
    copied: boolean;
};
type WorkoutData = {
    log: {
        id: number;
        user_id: number;
        version: number;
        name: string;
        status: string;
        execution_kind: string;
        started_at: string;
        started_on_local_date: string;
        last_synced_at: string | null;
        resumed_at: string | null;
        duration_seconds: number;
        notes: string | null;
    };
    rows: Row[];
    catalog: {
        id: number;
        name: string;
        default_weight_unit: string | null;
        variants: { id: number; name: string }[];
    }[];
    unit: string;
    distanceUnit: string;
    showSeconds: boolean;
};
const props = defineProps<WorkoutData>();
const labels: Record<string, string> = {
    in_progress: 'En curso',
    paused: 'En pausa',
    completed: 'Completo',
    partial: 'Parcial',
    discarded: 'Descartado',
};
const active = computed(() => props.log.status === 'in_progress');
const paused = computed(() => props.log.status === 'paused');
const finished = computed(() => !active.value && !paused.value);
const notes = ref(props.log.notes ?? '');
const clock = ref(Date.now());
let timer: ReturnType<typeof setInterval>;
onMounted(() => {
    timer = setInterval(() => {
        clock.value = Date.now();
    }, 1000);
});
onUnmounted(() => clearInterval(timer));
const duration = computed(() => {
    const since = Date.parse(
        (props.log.resumed_at ?? props.log.started_at).replace(' ', 'T') + 'Z',
    );
    const total =
        props.log.duration_seconds +
        (active.value
            ? Math.max(0, Math.floor((clock.value - since) / 1000))
            : 0);
    return [Math.floor(total / 3600), Math.floor(total / 60) % 60, total % 60]
        .slice(0, props.showSeconds ? 3 : 2)
        .map((n) => String(n).padStart(2, '0'))
        .join(':');
});
const values = ref<Record<number, Input>>({});
function snapshot(source: WorkoutData): Snapshot {
    const result: Snapshot = {
        notes: { action: 'notes', notes: source.log.notes },
    };
    for (const row of source.rows)
        for (const s of row.sets) {
            const copy =
                !!s.previous &&
                s.version === 1 &&
                ['in_progress', 'paused'].includes(source.log.status);
            const a = copy && s.previous ? s.previous : s;
            result[s.id] = {
                action: 'set',
                set: s.id,
                weight:
                    a.actual_weight_milli === null
                        ? null
                        : a.actual_weight_milli / 1000,
                unit:
                    a.actual_weight_unit ??
                    s.planned_weight_unit ??
                    source.catalog.find((c) => c.id === row.exercise_id)
                        ?.default_weight_unit ??
                    source.unit,
                reps: a.actual_reps,
                seconds: a.actual_duration_seconds,
                distance: a.actual_distance,
                distance_unit:
                    a.actual_distance_unit ??
                    s.planned_distance_unit ??
                    source.distanceUnit,
                load: a.actual_load_type ?? 'external',
                scope: a.actual_load_scope ?? 'total',
                side: a.side ?? 'both',
                failure: !!s.reached_failure,
                notes: s.notes,
                done: !!s.is_completed,
                copied: copy || !!s.is_precopied,
            };
        }

    return result;
}
const initial = snapshot(props);
for (const item of Object.values(initial))
    if (item.set) values.value[item.set] = { ...item } as unknown as Input;
const {
    choices,
    resolve,
    online,
    lastSync,
    enqueue,
    flush,
    status,
    busy,
    pending,
    error,
    locked,
    conflict,
    download,
    reload,
} = useWorkoutSync(props.log, initial, snapshot, (item) => {
    if (item.action === 'set' && item.set && values.value[item.set])
        values.value[item.set] = { ...item } as unknown as Input;
    if (item.action === 'notes') notes.value = String(item.notes ?? '');
});
const count = computed(
    () => Object.values(values.value).filter((s) => s.done).length,
);
const all = computed(() => Object.keys(values.value).length);
function save(s: Series) {
    const v = values.value[s.id];
    enqueue({
        ...v,
        action: 'set',
        weight: v.load === 'bodyweight' ? null : v.weight,
    });
}
function confirmSet(row: Row, s: Series) {
    const v = values.value[s.id];
    const mode = row.tracking_mode;
    if (
        !v.done &&
        ((mode.includes('reps') &&
            (!v.reps || !Number.isInteger(v.reps) || v.reps < 1)) ||
            (mode.includes('weight') &&
                v.load !== 'bodyweight' &&
                (v.weight == null ||
                    v.weight === '' ||
                    v.weight < 0 ||
                    v.weight > 99999)) ||
            (mode.includes('duration') && !v.seconds) ||
            (mode.includes('distance') && !v.distance))
    ) {
        error.value = 'Completa las medidas de la serie antes de confirmarla.';
        return;
    }
    v.done = !v.done;
    save(s);
}
function convert(v: Input) {
    if (v.weight !== null && v.weight !== '')
        v.weight =
            Math.round(
                Number(v.weight) *
                    (v.unit === 'kg' ? 2.20462262185 : 0.45359237) *
                    1000,
            ) / 1000;
    v.unit = v.unit === 'kg' ? 'lb' : 'kg';
}
function target(s: Series) {
    return [
        s.planned_reps_min
            ? s.planned_reps_min +
              (s.planned_reps_max && s.planned_reps_max !== s.planned_reps_min
                  ? '–' + s.planned_reps_max
                  : '') +
              ' reps'
            : '',
        s.planned_weight_milli != null
            ? s.planned_weight_milli / 1000 + ' ' + s.planned_weight_unit
            : '',
        s.planned_duration_seconds ? s.planned_duration_seconds + ' s' : '',
        s.planned_distance
            ? s.planned_distance + ' ' + s.planned_distance_unit
            : '',
    ]
        .filter(Boolean)
        .join(' · ');
}
const picker = ref<HTMLDialogElement>(),
    replacement = ref<number | null>(null),
    choice = ref<number | null>(null),
    variant = ref<number | null>(null),
    reason = ref('');
const picked = computed(() => props.catalog.find((c) => c.id === choice.value));
function choose(id: number | null) {
    replacement.value = id;
    choice.value = null;
    variant.value = null;
    reason.value = '';
    picker.value?.showModal();
}
function insert() {
    if (!choice.value) return;
    enqueue({
        action: replacement.value ? 'replace' : 'add',
        ...(replacement.value ? { row: replacement.value } : {}),
        exercise: choice.value,
        variant: variant.value,
        reason: reason.value,
    });
    picker.value?.close();
}
function end(action: string) {
    if (
        window.confirm(
            action === 'discarded'
                ? '¿Descartar el entrenamiento y liberar la sesión programada?'
                : '¿Cerrar como ' +
                      labels[action].toLowerCase() +
                      ' con ' +
                      count.value +
                      ' series confirmadas? Las pendientes no se contarán.',
        )
    )
        enqueue({ action, ended_at: Math.floor(Date.now() / 1000) });
}
</script>
<template>
    <Head title="Entrenamiento" />
    <div class="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-8">
        <header class="space-y-2">
            <Link :href="dashboard.url()" class="text-sm font-semibold"
                >← Inicio</Link
            >
            <h1 class="jf-title text-3xl wrap-anywhere sm:text-5xl">
                {{ log.name }}
            </h1>
            <p class="text-sm text-muted-foreground">
                {{ log.started_on_local_date }} · {{ labels[log.status] }}
            </p>
        </header>
        <div
            class="sticky top-0 z-10 space-y-2 rounded-2xl border bg-card p-3 shadow-md"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <strong
                    v-if="log.execution_kind === 'retrospective'"
                    class="text-sm"
                    >Registro pasado · Sin duración medida</strong
                ><strong
                    v-else
                    :aria-label="
                        showSeconds
                            ? 'Duración en horas, minutos y segundos'
                            : 'Duración en horas y minutos'
                    "
                    class="text-xl text-[var(--signal)] tabular-nums sm:text-2xl"
                    >{{ duration }}</strong
                ><span class="text-sm font-medium"
                    >{{ count }} / {{ all }}
                    <span class="sm:hidden">{{
                        all === 1 ? 'serie' : 'series'
                    }}</span
                    ><span class="hidden sm:inline">{{
                        all === 1 ? 'serie confirmada' : 'series confirmadas'
                    }}</span></span
                >
                <button
                    v-if="!finished"
                    class="pill"
                    :disabled="locked || !online"
                    @click="enqueue({ action: active ? 'pause' : 'resume' })"
                >
                    {{ active ? 'Pausar' : 'Continuar' }}
                </button>
            </div>
            <div class="h-1.5 overflow-hidden rounded bg-muted">
                <div
                    class="h-full bg-[var(--signal)] transition-[width]"
                    :style="{ width: (all ? (count * 100) / all : 0) + '%' }"
                ></div>
            </div>
        </div>
        <div
            v-if="!finished || pending || conflict || error"
            class="space-y-1 px-1"
        >
            <p
                v-if="!finished || pending"
                class="text-xs text-muted-foreground"
                role="status"
            >
                {{ online ? 'En línea' : 'Sin conexión' }} · {{ status }} ·
                Pendientes: {{ pending }}
                <span v-if="lastSync" class="block sm:ml-1 sm:inline">
                    Última sincronización: {{ lastSync }}</span
                >
                <button
                    v-if="online && pending && !busy && !conflict"
                    class="underline"
                    @click="flush"
                >
                    Reintentar
                </button>
            </p>
            <p v-if="!online && active" class="text-sm">
                Puedes registrar las series cargadas y tus notas. Para pausar,
                añadir o sustituir ejercicios necesitas conexión. Si finalizas,
                el cierre se enviará al reconectar.
            </p>
            <p v-if="error" role="alert" class="text-sm text-destructive">
                {{ error }}
            </p>

            <section
                v-if="choices.length"
                class="space-y-3 rounded-lg border p-3 text-sm"
            >
                <h2>Elige qué valores conservar</h2>
                <fieldset v-for="c in choices" :key="c.id" class="break-words">
                    <legend>{{ c.label }}</legend>
                    <label class="block"
                        ><input
                            v-model="c.useLocal"
                            type="radio"
                            :value="true"
                            :name="c.id"
                        />
                        Este dispositivo · {{ c.local }}</label
                    >
                    <label class="block"
                        ><input
                            v-model="c.useLocal"
                            type="radio"
                            :value="false"
                            :name="c.id"
                        />
                        Servidor · {{ c.remote }}</label
                    >
                </fieldset>
                <button
                    class="jf-action"
                    :disabled="choices.some((c) => c.useLocal === undefined)"
                    @click="resolve"
                >
                    Aplicar y sincronizar
                </button>
            </section>
            <div
                v-if="conflict || pending"
                class="flex flex-wrap gap-3 text-sm"
            >
                <button @click="download">Descargar cambios locales</button
                ><button v-if="conflict" :disabled="!online" @click="reload">
                    Recargar servidor
                </button>
            </div>
        </div>
        <p v-if="paused">
            En pausa sin vencimiento. Puedes continuar, finalizar o descartar
            esta sesión.
        </p>
        <article v-for="row in rows" :key="row.id" class="jf-card space-y-4">
            <header class="flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0 wrap-anywhere">
                    <h2 class="text-xl font-bold">
                        {{ row.name_snapshot }} {{ row.variant_snapshot }}
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            row.is_substitution
                                ? 'Sustitución · ' +
                                  (row.substitution_reason ?? 'Solo por hoy')
                                : row.is_extra
                                  ? 'Ejercicio extra'
                                  : 'Planificado'
                        }}
                        {{ row.notes }}
                    </p>
                </div>
                <button
                    v-if="active && !row.sets.some((s) => values[s.id].done)"
                    class="pill"
                    :disabled="locked || !online"
                    @click="choose(row.id)"
                >
                    Sustituir
                </button>
            </header>
            <div
                v-for="s in row.sets"
                :key="s.id"
                class="space-y-3 rounded-xl border p-3 sm:p-5"
                :class="
                    values[s.id].done
                        ? 'border-emerald-500/60 bg-emerald-500/5'
                        : 'bg-background'
                "
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2 text-sm"
                >
                    <b
                        >{{
                            s.set_purpose === 'warmup'
                                ? 'Calentamiento'
                                : 'Serie'
                        }}
                        {{ s.set_number }} {{ s.is_extra ? '· Extra' : '' }}</b
                    >
                    <span v-if="target(s)" class="text-muted-foreground"
                        >Objetivo · {{ target(s) }}</span
                    >
                </div>
                <p
                    v-if="
                        values[s.id].copied && s.previous && !values[s.id].done
                    "
                    class="text-xs text-muted-foreground"
                >
                    Referencia del {{ s.previous.previous_date }} · Sin
                    confirmar
                </p>
                <fieldset
                    v-if="!finished || values[s.id].done"
                    :disabled="!active || locked || values[s.id].done"
                    class="space-y-2"
                    @input="save(s)"
                    @change="save(s)"
                >
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <template v-if="row.tracking_mode.includes('weight')">
                            <label v-if="values[s.id].load !== 'bodyweight'"
                                >Peso ({{ values[s.id].unit }})<input
                                    v-model.number="values[s.id].weight"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    step="0.001"
                                    max="99999"
                            /></label>
                            <label
                                >Carga<select v-model="values[s.id].load">
                                    <option value="external">Externa</option>
                                    <option value="bodyweight">Corporal</option>
                                    <option value="added">Lastre</option>
                                    <option value="assisted">Asistencia</option>
                                </select></label
                            >
                        </template>
                        <label v-if="row.tracking_mode.includes('reps')"
                            >Repeticiones<input
                                v-model.number="values[s.id].reps"
                                inputmode="numeric"
                                type="number"
                                min="1"
                                max="9999"
                        /></label>
                        <label v-if="row.tracking_mode.includes('duration')"
                            >Tiempo (s)<input
                                v-model.number="values[s.id].seconds"
                                inputmode="numeric"
                                type="number"
                                min="1"
                        /></label>
                        <label v-if="row.tracking_mode.includes('distance')"
                            >Distancia ({{ values[s.id].distance_unit }})<input
                                v-model.number="values[s.id].distance"
                                type="number"
                                inputmode="decimal"
                                min="0.001"
                                step="0.001"
                        /></label>
                        <label
                            >Lado<select v-model="values[s.id].side">
                                <option value="both">Ambos</option>
                                <option value="left">Izquierdo</option>
                                <option value="right">Derecho</option>
                            </select></label
                        >
                    </div>
                    <div class="flex flex-wrap items-center gap-3 text-sm">
                        <template
                            v-if="
                                row.tracking_mode.includes('weight') &&
                                values[s.id].load !== 'bodyweight'
                            "
                        >
                            <select
                                v-model="values[s.id].scope"
                                class="max-w-44"
                                aria-label="Alcance de carga"
                            >
                                <option value="total">Peso total</option>
                                <option value="per_dumbbell">
                                    Por mancuerna
                                </option>
                            </select>
                            <button
                                v-if="active && !values[s.id].done"
                                type="button"
                                class="underline"
                                @click="
                                    convert(values[s.id]);
                                    save(s);
                                "
                            >
                                Pasar a
                                {{ values[s.id].unit === 'kg' ? 'lb' : 'kg' }}
                            </button>
                        </template>
                        <label
                            ><input
                                v-model="values[s.id].failure"
                                type="checkbox"
                            />
                            Al fallo</label
                        >
                    </div>
                    <input
                        v-if="!finished || values[s.id].notes"
                        v-model="values[s.id].notes"
                        aria-label="Notas de serie"
                        placeholder="Nota de la serie"
                        maxlength="1000"
                    />
                </fieldset>
                <button
                    v-if="active"
                    :disabled="locked"
                    :class="values[s.id].done ? 'pill' : 'jf-action'"
                    @click="confirmSet(row, s)"
                >
                    {{
                        values[s.id].done
                            ? '✓ Confirmada · Editar'
                            : 'Confirmar serie'
                    }}
                </button>
                <p v-else class="text-sm">
                    {{ values[s.id].done ? '✓ Confirmada' : 'Sin confirmar' }}
                </p>
                <button
                    v-if="active && !values[s.id].done"
                    class="pill"
                    :disabled="locked || !online"
                    @click="enqueue({ action: 'remove_set', set: s.id })"
                >
                    Quitar serie
                </button>
            </div>
            <div v-if="active" class="flex flex-wrap gap-3">
                <button
                    class="pill"
                    :disabled="locked || !online"
                    @click="
                        enqueue({
                            action: 'more',
                            row: row.id,
                            purpose: 'work',
                        })
                    "
                >
                    + Serie</button
                ><button
                    class="pill"
                    :disabled="locked || !online"
                    @click="
                        enqueue({
                            action: 'more',
                            row: row.id,
                            purpose: 'warmup',
                        })
                    "
                >
                    + Calentamiento
                </button>
            </div>
        </article>
        <div v-if="active" class="flex flex-wrap gap-3">
            <button
                class="pill"
                :disabled="locked || !online"
                @click="choose(null)"
            >
                + Añadir ejercicio</button
            ><Link
                v-if="!catalog.length"
                class="underline"
                :href="exercises.url()"
                >Crear ejercicio en el catálogo</Link
            >
        </div>
        <label v-if="!finished || notes"
            >Notas del entrenamiento<textarea
                v-model="notes"
                :disabled="!active || locked"
                maxlength="1000"
                @input="enqueue({ action: 'notes', notes })"
            />
        </label>
        <div v-if="!finished" class="jf-card space-y-3">
            <h2 class="font-bold">Finalizar entrenamiento</h2>
            <p class="text-sm text-muted-foreground">
                Solo las series confirmadas cuentan. Puedes dejar la sesión
                pendiente sin fecha de vencimiento.
            </p>
            <div class="flex flex-wrap gap-3">
                <button
                    class="jf-action"
                    :disabled="locked"
                    @click="end('completed')"
                >
                    Completo</button
                ><button
                    class="pill"
                    :disabled="locked"
                    @click="end('partial')"
                >
                    Parcial
                </button>
                <button
                    v-if="active"
                    class="pill"
                    :disabled="locked || !online"
                    @click="enqueue({ action: 'pause' })"
                >
                    Dejar pendiente
                </button>
                <button
                    class="text-destructive"
                    :disabled="locked"
                    @click="end('discarded')"
                >
                    Descartar
                </button>
            </div>
        </div>
        <Link v-else :href="dashboard.url()" class="jf-action"
            >Volver al inicio</Link
        >
        <Link
            v-if="finished && log.status !== 'discarded'"
            class="block font-bold underline"
            :href="history.url({ query: { workout: log.id } })"
            >Revisar y corregir en Historial</Link
        >
        <dialog
            ref="picker"
            class="m-auto max-h-[90dvh] w-[94%] max-w-lg rounded-2xl border bg-card text-foreground backdrop:bg-black/60"
        >
            <form class="space-y-4 p-5" @submit.prevent="insert">
                <h2 class="text-xl font-bold">
                    {{
                        replacement
                            ? 'Sustituir solo en este entrenamiento'
                            : 'Añadir ejercicio'
                    }}
                </h2>
                <p v-if="replacement" class="text-sm">
                    El borrador de este ejercicio se reemplazará. Tu plantilla
                    seguirá igual.
                </p>
                <label
                    >Ejercicio<select
                        v-model="choice"
                        required
                        @change="variant = null"
                    >
                        <option disabled :value="null">Selecciona</option>
                        <option v-for="e in catalog" :key="e.id" :value="e.id">
                            {{ e.name }}
                        </option>
                    </select></label
                >
                <label
                    >Variante<select v-model="variant">
                        <option :value="null">Original</option>
                        <option
                            v-for="v in picked?.variants"
                            :key="v.id"
                            :value="v.id"
                        >
                            {{ v.name }}
                        </option>
                    </select></label
                >
                <label v-if="replacement"
                    >Motivo<input
                        v-model="reason"
                        maxlength="200"
                        placeholder="Máquina ocupada"
                /></label>
                <div class="flex gap-4">
                    <button
                        class="jf-action"
                        :disabled="!choice || locked || !online"
                    >
                        Aplicar</button
                    ><button type="button" @click="picker?.close()">
                        Cancelar
                    </button>
                </div>
            </form>
        </dialog>
    </div>
</template>
<style scoped>
button {
    cursor: pointer;
    font-weight: 600;
}
button:disabled {
    cursor: default;
    opacity: 0.55;
}
.pill {
    border: 1px solid var(--border);
    border-radius: 0.7rem;
    padding: 0.6rem 0.8rem;
    font-size: 0.875rem;
}
label {
    display: block;
    font-size: 0.875rem;
    min-width: 0;
}
input:not([type='checkbox']),
textarea,
select {
    display: block;
    width: 100%;
    min-width: 0;
    margin-top: 0.2rem;
    padding: 0.6rem;
    border-radius: 0.6rem;
    border: 1px solid var(--border);
    background: var(--background);
    font-size: 1rem;
}
</style>
