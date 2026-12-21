<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { reschedule } from '@/routes/planning';
type Appointment = {
    session_kind: string;
    id: number;
    scheduled_date: string;
    scheduled_time: string | null;
    planning_status: string;
    completed_at: string | null;
    snapshot: { name: string };
};
const props = defineProps<{
    week: { id: number; revision: number };
    zone: string;
    today: string;
    dates: string[];
    slots: Appointment[];
    options: { id: number; name: string; routine: string }[];
    future: {
        id: number;
        name: string;
        scheduled_date: string;
        scheduled_time: string | null;
    }[];
    nextRevision: number | null;
}>();
const emit = defineEmits<{ saved: [message: string] }>();
const dialog = ref<HTMLDialogElement>();
const form = useForm({
    week: 0,
    revision: 0,
    next_revision: null as number | null,
    zone: '',
    date: '',
    action: '',
    retrospective: false,
    source: null as number | null,
    target: null as number | null,
    template: null as number | null,
});
const source = computed(() => props.slots.find((s) => s.id === form.source));
const at = (date: string) =>
    props.slots.filter((s) => s.scheduled_date === date);
const pending = (s: Appointment) =>
    s.session_kind !== 'recovery' &&
    !s.completed_at &&
    ['planned', 'rescheduled'].includes(s.planning_status);
const destination = computed(() => at(form.date));
const possible = computed(() =>
    props.dates.filter(
        (d) =>
            (form.retrospective ? d <= props.today : d >= props.today) &&
            d !== source.value?.scheduled_date &&
            (!at(d).length || at(d).some(pending)),
    ),
);
const label = (d: string) =>
    new Date(d + 'T12:00:00Z').toLocaleDateString('es-CL', {
        weekday: 'long',
        month: 'short',
        day: 'numeric',
        timeZone: 'UTC',
    });
function open(date: string, id?: number) {
    form.clearErrors();
    Object.assign(form, {
        week: props.week.id,
        revision: props.week.revision,
        zone: props.zone,
        next_revision: props.nextRevision,
        action: id ? 'move' : '',
        retrospective: !!id && date < props.today,
        source: id ?? null,
        date: id ? '' : date,
        target: null,
        template: null,
    });
    dialog.value?.showModal();
}
defineExpose({ open });
function reset() {
    form.source = null;
    form.template = null;
    form.clearErrors();
}
function submit() {
    const swap = form.action === 'move' && destination.value.length > 0;
    const message = swap
        ? 'Sesiones intercambiadas.'
        : form.action === 'advance'
          ? 'Sesión adelantada. Se liberó la cita original.'
          : form.action === 'move'
            ? 'Sesión movida.'
            : 'Sesión extra añadida.';
    form.post(reschedule.url(), {
        preserveScroll: true,
        onSuccess: () => {
            dialog.value?.close();
            emit('saved', message);
        },
    });
}
</script>
<template>
    <dialog
        ref="dialog"
        aria-labelledby="change-title"
        class="m-auto max-h-[90dvh] w-[94%] max-w-lg rounded-2xl border bg-card text-foreground backdrop:bg-black/60"
    >
        <form class="space-y-4 p-5" @submit.prevent="submit">
            <h2 id="change-title" class="text-xl font-bold">
                {{
                    form.action === 'move'
                        ? 'Reprogramar sesión'
                        : 'Entrenar en descanso'
                }}
            </h2>
            <template v-if="form.action === 'move' && source">
                <p class="wrap-anywhere">
                    {{ source.snapshot.name }} ·
                    {{ label(source.scheduled_date) }}
                    {{ source.scheduled_time?.slice(0, 5) }}
                </p>
                <label
                    >Destino esta semana<select
                        v-model="form.date"
                        required
                        @change="form.target = null"
                    >
                        <option disabled value="">Selecciona un día</option>
                        <option v-for="d in possible" :key="d" :value="d">
                            {{ label(d) }} ·
                            {{
                                !at(d).length
                                    ? 'Descanso'
                                    : at(d).length === 1
                                      ? at(d)[0].snapshot.name
                                      : at(d).length + ' sesiones'
                            }}
                        </option>
                    </select></label
                >
                <p v-if="!possible.length">
                    No quedan otros días disponibles esta semana.
                </p>
                <template v-if="destination.length">
                    <label v-if="destination.length > 1"
                        >Sesión que se intercambiará<select
                            v-model="form.target"
                            required
                        >
                            <option disabled :value="null">
                                Elige una sesión
                            </option>
                            <option
                                v-for="s in destination.filter(pending)"
                                :key="s.id"
                                :value="s.id"
                            >
                                {{ s.scheduled_time?.slice(0, 5) }}
                                {{ s.snapshot.name }}
                            </option>
                        </select></label
                    >
                    <p class="text-sm">
                        Se intercambiarán las sesiones. Cada fecha mantendrá su
                        horario.
                    </p></template
                >
                <p v-else-if="form.date" class="text-sm">
                    La sesión conservará su hora. Si el día original queda
                    vacío, pasará a descanso.
                </p>
            </template>
            <template v-else-if="form.date">
                <p class="capitalize">{{ label(form.date) }}</p>
                <label
                    >Qué quieres programar<select
                        v-model="form.action"
                        required
                        @change="reset"
                    >
                        <option disabled value="">Elige una opción</option>
                        <option value="free">Entrenamiento libre</option>
                        <option value="saved" :disabled="!options.length">
                            Sesión guardada
                        </option>
                        <option value="extra" :disabled="!future.length">
                            Extra · conservar la cita futura
                        </option>
                        <option value="advance" :disabled="!future.length">
                            Adelanto · liberar la cita futura
                        </option>
                    </select></label
                >
                <label v-if="form.action === 'saved'"
                    >Plantilla<select v-model="form.template" required>
                        <option :value="null" disabled>
                            Elige una plantilla
                        </option>
                        <option v-for="t in options" :key="t.id" :value="t.id">
                            {{ t.name }} · {{ t.routine }}
                        </option>
                    </select></label
                >
                <template
                    v-if="form.action === 'advance' || form.action === 'extra'"
                >
                    <label
                        >Próxima semana<select v-model="form.source" required>
                            <option :value="null" disabled>
                                Elige una sesión
                            </option>
                            <option
                                v-for="s in future"
                                :key="s.id"
                                :value="s.id"
                            >
                                {{ label(s.scheduled_date) }}
                                {{ s.scheduled_time?.slice(0, 5) }} ·
                                {{ s.name }}
                            </option>
                        </select></label
                    >
                    <p class="text-sm">
                        {{
                            form.action === 'extra'
                                ? 'Se creará una copia independiente y se mantendrá la próxima cita.'
                                : 'La sesión original pasará a este día y dejará de aparecer en su fecha futura.'
                        }}
                    </p>
                </template>
                <p
                    v-else-if="!future.length"
                    class="text-sm text-muted-foreground"
                >
                    No hay sesiones disponibles para adelantar de la próxima
                    semana.
                </p>
            </template>
            <p
                v-for="error in form.errors"
                :key="error"
                role="alert"
                class="text-destructive"
            >
                {{ error }}
            </p>
            <div class="flex flex-wrap gap-4">
                <button
                    class="jf-action"
                    :disabled="form.processing || !form.action || !form.date"
                >
                    {{
                        form.action === 'move'
                            ? destination.length
                                ? 'Intercambiar'
                                : 'Mover sesión'
                            : form.action === 'advance'
                              ? 'Confirmar adelanto'
                              : 'Añadir extra'
                    }}</button
                ><button
                    type="button"
                    :disabled="form.processing"
                    @click="dialog?.close()"
                >
                    Cancelar
                </button>
            </div>
        </form>
    </dialog>
</template>
<style scoped>
select {
    display: block;
    width: 100%;
    margin-top: 0.4rem;
    background: var(--background);
    border: 1px solid var(--border);
    border-radius: 0.6rem;
    padding: 0.65rem;
}
button {
    cursor: pointer;
}
button:disabled {
    opacity: 0.45;
}
</style>
