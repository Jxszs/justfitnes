<script setup lang="ts">
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { operationId } from '@/composables/useWorkoutSync';
import { change } from '@/routes/corrections';
import {
    labels,
    type Snapshot,
    type Choice,
    type Exercise,
    type Series,
    type Manual,
} from '@/types/history';
const props = defineProps<{
    detail: Snapshot | null;
    chosen: Manual | null;
    catalog: Choice[];
}>();
const dialog = ref<HTMLDialogElement>();
const action = ref(''),
    busy = ref(false),
    errors = ref<string[]>([]),
    reason = ref(''),
    token = ref('');
const row = ref<Exercise>(),
    series = ref<Series>();
const name = ref(''),
    date = ref(''),
    status = ref(''),
    notes = ref(''),
    attendance = ref('');
const exercise = ref<number | null>(null),
    variant = ref<number | null>(null);
const choice = computed(() =>
    props.catalog.find((c) => c.id === exercise.value),
);
type Amount = number | '' | null;
const set = ref({
    weight: null as Amount,
    unit: 'kg',
    reps: null as Amount,
    seconds: null as Amount,
    distance: null as Amount,
    distance_unit: 'km',
    load: 'external',
    scope: 'total',
    side: 'both',
    failure: false,
    done: false,
    purpose: 'work',
});
const mode = computed(() => row.value?.tracking_mode ?? '');
const asFree = ref(false),
    confirm = ref(false);
function open(a: string, r?: Exercise, s?: Series) {
    action.value = a;
    row.value = r;
    series.value = s;
    token.value = operationId();
    errors.value = [];
    reason.value = '';
    asFree.value = false;
    confirm.value = false;
    const log = props.detail?.log;
    name.value = log?.name ?? '';
    date.value = log?.started_on_local_date ?? '';
    status.value = log?.status ?? 'completed';
    notes.value = a === 'set' ? (s?.notes ?? '') : (log?.notes ?? '');
    attendance.value =
        props.chosen?.attendance_status === 'absent'
            ? 'absent'
            : (props.chosen?.declared_completion ?? 'present');
    exercise.value = a === 'exercise' ? (r?.exercise_id ?? null) : null;
    variant.value = a === 'exercise' ? (r?.exercise_variant_id ?? null) : null;
    if (s)
        set.value = {
            weight:
                s.actual_weight_milli === null
                    ? null
                    : s.actual_weight_milli / 1000,
            unit: s.actual_weight_unit ?? 'kg',
            reps: s.actual_reps,
            seconds: s.actual_duration_seconds,
            distance: s.actual_distance,
            distance_unit: s.actual_distance_unit ?? 'km',
            load: s.actual_load_type ?? 'external',
            scope: s.actual_load_scope ?? 'total',
            side: s.side ?? 'both',
            failure: !!s.reached_failure,
            done: !!s.is_completed,
            purpose: s.set_purpose,
        };
    dialog.value?.showModal();
}
defineExpose({ open });
function submit() {
    const entry = props.detail?.log ?? props.chosen;
    if (!entry || busy.value) return;
    const a = action.value;
    const payload = {
        action: a,
        version: entry.version,
        operation: token.value,
        reason: reason.value,
        zone: Intl.DateTimeFormat().resolvedOptions().timeZone,
        ...(a === 'info'
            ? {
                  name: name.value,
                  date: date.value,
                  status: status.value,
                  notes: notes.value,
              }
            : {}),
        ...(a === 'attendance' ? { attendance: attendance.value } : {}),
        ...(a === 'restore' ? { as_free: asFree.value } : {}),
        ...(a === 'purge' ? { confirm: confirm.value } : {}),
        ...(a === 'exercise' || a === 'add'
            ? { exercise: exercise.value, variant: variant.value }
            : {}),
        ...(row.value ? { row: row.value.id } : {}),
        ...(series.value ? { set: series.value.id } : {}),
        ...(a === 'set' ? { ...set.value, notes: notes.value } : {}),
    };
    busy.value = true;
    router.post(change.url(entry.id), payload, {
        preserveScroll: !['purge', 'trash'].includes(a),
        preserveState: 'errors',
        onSuccess: () => {
            dialog.value?.close();
        },
        onError: (e) => {
            errors.value = Object.values(e);
        },
        onFinish: () => {
            busy.value = false;
        },
    });
}
</script>
<template>
    <dialog
        ref="dialog"
        class="m-auto max-h-[90dvh] w-[94%] max-w-lg rounded-2xl border bg-card text-foreground backdrop:bg-black/60"
        aria-labelledby="title"
    >
        <form class="space-y-4 p-5" @submit.prevent="submit">
            <h2 id="title" class="text-xl font-bold">
                {{
                    (
                        {
                            trash: 'Enviar a papelera',
                            purge: 'Eliminar definitivamente',
                            restore: 'Restaurar entrenamiento',
                            more: 'Añadir serie',
                            remove_set: 'Quitar serie',
                            remove_exercise: 'Quitar ejercicio',
                            add: 'Añadir ejercicio',
                        } as Record<string, string>
                    )[action] ?? labels[action]
                }}
            </h2>
            <p class="text-sm wrap-anywhere text-muted-foreground">
                {{ row?.name_snapshot ?? detail?.log.name ?? chosen?.name }}
                {{ series ? ' · Serie ' + series.set_number : '' }}
            </p>
            <template v-if="action === 'info'">
                <label
                    >Nombre<input v-model.trim="name" maxlength="100" required
                /></label>
                <label
                    >Fecha del entrenamiento<input
                        v-model="date"
                        type="date"
                        required
                /></label>
                <p v-if="detail?.slot_date" class="text-sm">
                    La fecha programada se conserva para comparar la asistencia.
                </p>
                <label
                    >Resultado<select v-model="status">
                        <option value="completed">Completo</option>
                        <option value="partial">Parcial</option>
                    </select></label
                >
            </template>
            <label v-if="action === 'attendance'"
                >Asistencia<select v-model="attendance">
                    <option value="absent">No asistí</option>
                    <option value="present">Asistí sin detalle</option>
                    <option value="completed">Completo sin detalle</option>
                    <option value="partial">Parcial sin detalle</option>
                </select></label
            >
            <template v-if="action === 'exercise' || action === 'add'">
                <p v-if="action === 'exercise'" class="text-sm">
                    Puedes cambiar a ejercicios con las mismas medidas y
                    conservar las series.
                </p>
                <label
                    >Ejercicio<select
                        v-model="exercise"
                        required
                        @change="variant = null"
                    >
                        <option disabled :value="null">Selecciona</option>
                        <option
                            v-for="c in catalog.filter(
                                (x) => !row || x.tracking_mode === mode,
                            )"
                            :key="c.id"
                            :value="c.id"
                        >
                            {{ c.name }}
                        </option>
                    </select></label
                >
                <label
                    >Variante<select v-model="variant">
                        <option :value="null">Original</option>
                        <option
                            v-for="v in choice?.variants"
                            :key="v.id"
                            :value="v.id"
                        >
                            {{ v.name }}
                        </option>
                    </select></label
                >
            </template>
            <template v-if="action === 'set'">
                <div class="grid grid-cols-2 gap-3">
                    <label
                        >Tipo<select v-model="set.purpose">
                            <option value="work">Trabajo</option>
                            <option value="warmup">Calentamiento</option>
                        </select></label
                    >
                    <label
                        >Lado<select v-model="set.side">
                            <option value="both">Ambos</option>
                            <option value="left">Izquierdo</option>
                            <option value="right">Derecho</option>
                        </select></label
                    >
                    <template v-if="mode.includes('weight')">
                        <label
                            >Carga<select v-model="set.load">
                                <option value="external">Externa</option>
                                <option value="bodyweight">
                                    Peso corporal
                                </option>
                                <option value="added">Lastre</option>
                                <option value="assisted">Asistencia</option>
                            </select></label
                        >
                        <label
                            >Alcance<select v-model="set.scope">
                                <option value="total">Total</option>
                                <option value="per_dumbbell">
                                    Por mancuerna
                                </option>
                            </select></label
                        >
                        <template v-if="set.load !== 'bodyweight'">
                            <label
                                >Peso<input
                                    v-model.number="set.weight"
                                    type="number"
                                    step="0.001"
                                    min="0"
                                    max="99999"
                                    :required="set.done"
                            /></label>
                            <label
                                >Unidad registrada<select v-model="set.unit">
                                    <option>kg</option>
                                    <option>lb</option>
                                </select></label
                            >
                        </template></template
                    >
                    <label v-if="mode.includes('reps')"
                        >Repeticiones<input
                            v-model.number="set.reps"
                            type="number"
                            min="1"
                            max="9999"
                            :required="set.done"
                    /></label>
                    <label v-if="mode.includes('duration')"
                        >Tiempo (s)<input
                            v-model.number="set.seconds"
                            type="number"
                            min="1"
                            :required="set.done"
                    /></label>
                    <template v-if="mode.includes('distance')">
                        <label
                            >Distancia<input
                                v-model.number="set.distance"
                                type="number"
                                min="0.001"
                                step="0.001"
                                :required="set.done"
                        /></label>
                        <label
                            >Unidad<select v-model="set.distance_unit">
                                <option>km</option>
                                <option>mi</option>
                            </select></label
                        ></template
                    >
                </div>
                <label
                    ><input v-model="set.failure" type="checkbox" /> Al
                    fallo</label
                >
                <label
                    ><input v-model="set.done" type="checkbox" /> Serie
                    realizada</label
                >
            </template>
            <label v-if="['info', 'set'].includes(action)"
                >Notas<textarea v-model="notes" maxlength="1000" />
            </label>
            <p v-if="action === 'more' || action === 'add'">
                La nueva serie quedará sin confirmar hasta que registres sus
                datos.
            </p>
            <p v-if="action === 'trash'">
                Se retirará del historial y de las estadísticas. Se liberará la
                cita y, si recuperaba una falta, volverá a figurar como
                pendiente de recuperar. Podrás restaurarlo durante 30 días.
            </p>
            <template v-if="action === 'purge'"
                ><p>
                    Se eliminarán el entrenamiento, las series y sus revisiones.
                    Esta acción es irreversible.
                </p>
                <label
                    ><input v-model="confirm" required type="checkbox" />
                    Confirmo la eliminación definitiva</label
                ></template
            >
            <label
                v-if="
                    action === 'restore' &&
                    detail?.log &&
                    (detail.slot_date || detail.recovery)
                "
                ><input v-model="asFree" type="checkbox" /> Restaurar como libre
                sin modificar la cita actual</label
            >
            <label v-if="!['purge', 'attendance'].includes(action)"
                >Motivo opcional<input v-model="reason" maxlength="250"
            /></label>
            <p
                v-for="message in errors"
                :key="message"
                role="alert"
                class="text-destructive"
            >
                {{ message }}
            </p>
            <div class="flex flex-wrap gap-3">
                <button
                    :disabled="busy"
                    :class="
                        action === 'purge'
                            ? 'rounded-lg bg-red-700 p-3 text-white'
                            : 'jf-action'
                    "
                >
                    {{
                        action === 'purge'
                            ? 'Eliminar definitivamente'
                            : action === 'trash'
                              ? 'Enviar a papelera'
                              : action === 'restore'
                                ? 'Restaurar'
                                : 'Guardar cambio'
                    }}</button
                ><button
                    type="button"
                    :disabled="busy"
                    @click="dialog?.close()"
                >
                    Cancelar
                </button>
            </div>
        </form>
    </dialog>
</template>
<style scoped>
label {
    display: block;
    font-size: 0.875rem;
    min-width: 0;
}
input:not([type='checkbox']),
select,
textarea {
    display: block;
    width: 100%;
    min-width: 0;
    padding: 0.65rem;
    margin-top: 0.25rem;
    border: 1px solid var(--border);
    border-radius: 0.6rem;
    background: var(--background);
}
button {
    cursor: pointer;
    font-weight: 600;
}
</style>
