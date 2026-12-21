<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { calendar } from '@/routes';
import { store } from '@/routes/attendance';
import { show } from '@/routes/workouts';
import StartWorkout from '@/components/StartWorkout.vue';
import type { Attendance, FreeLog } from '@/types/attendance';
const emit = defineEmits<{ saved: [message: string] }>();
const props = defineProps<{
    slot: {
        id: number;
        scheduled_date: string;
        session_kind: string;
        original_scheduled_date: string;
        planning_status: string;
        attendance: Attendance | null;
    };
    today: string;
    zone: string;
    free: FreeLog[];
}>();
const entry = computed(() => props.slot.attendance);
const missed = computed(() => entry.value?.attendance_status === 'absent');
const recovery = computed(() => props.slot.session_kind === 'recovery');
const past = computed(() => props.slot.scheduled_date < props.today);
const eligible = computed(() =>
    props.free.filter(
        (l) =>
            !l.recovery &&
            l.recorded_for_date > props.slot.scheduled_date &&
            l.recorded_for_date <= props.today,
    ),
);
const panel = ref(false);
const form = useForm({
    action: '',
    date: props.slot.scheduled_date,
    zone: props.zone,
    completion: '',
    destination: '',
    record: null as number | null,
});
function send(action: string) {
    if (
        action === 'absent' &&
        !window.confirm(
            '¿Confirmar la inasistencia del ' + props.slot.scheduled_date + '?',
        )
    )
        return;
    if (
        action === 'cancel' &&
        !window.confirm(
            '¿Cancelar la recuperación y conservar la falta original?',
        )
    )
        return;
    if (
        action === 'link' &&
        !window.confirm(
            '¿Usar este entrenamiento como recuperación de la sesión perdida?',
        )
    )
        return;
    form.date = props.slot.scheduled_date;
    form.action = action;
    form.post(store.url(props.slot.id), {
        preserveScroll: true,
        onSuccess: () => {
            emit(
                'saved',
                action === 'absent'
                    ? 'Inasistencia confirmada.'
                    : action === 'book'
                      ? 'Recuperación programada.'
                      : action === 'cancel'
                        ? 'Recuperación cancelada.'
                        : action === 'link'
                          ? 'Recuperación vinculada.'
                          : 'Asistencia registrada.',
            );
            panel.value = false;
            form.reset();
        },
    });
}
</script>
<template>
    <div class="space-y-2 text-sm">
        <p v-if="recovery" class="font-semibold">
            <Link
                class="underline"
                :href="
                    calendar({
                        query: { date: slot.original_scheduled_date, zone },
                    })
                "
                >Recuperación del {{ slot.original_scheduled_date }} →</Link
            >
        </p>
        <template v-if="entry">
            <template v-if="missed">
                <p class="font-semibold text-red-600 dark:text-red-400">
                    Inasistencia confirmada
                </p>
                <template v-if="entry.recovery_status === 'planned'">
                    <p>
                        Recuperación programada para el
                        <Link
                            v-if="entry.recovered_on_date"
                            class="underline"
                            :href="
                                calendar({
                                    query: {
                                        date: entry.recovered_on_date,
                                        zone,
                                    },
                                })
                            "
                            >{{ entry.recovered_on_date }} →</Link
                        >
                    </p>
                    <button
                        class="chip"
                        :disabled="form.processing"
                        @click="send('cancel')"
                    >
                        Cancelar recuperación
                    </button>
                </template>
                <template v-else>
                    <button class="chip" @click="panel = !panel">
                        {{ panel ? 'Cerrar' : 'Recuperar sesión' }}
                    </button>
                    <div v-if="panel" class="space-y-3 rounded-lg border p-3">
                        <p>
                            Elige un día posterior dentro de una semana
                            guardada. Si ya tiene entrenamiento, ambas sesiones
                            se conservan.
                        </p>
                        <label
                            >Fecha de recuperación<input
                                v-model="form.destination"
                                type="date"
                                :min="slot.scheduled_date"
                        /></label>
                        <button
                            class="jf-action"
                            :disabled="!form.destination || form.processing"
                            @click="send('book')"
                        >
                            Programar recuperación
                        </button>
                        <template v-if="eligible.length">
                            <label
                                >O vincula un entrenamiento libre ya
                                realizado<select v-model="form.record">
                                    <option :value="null" disabled>
                                        Selecciona una sesión
                                    </option>
                                    <option
                                        v-for="log in eligible"
                                        :key="log.id"
                                        :value="log.id"
                                    >
                                        {{ log.recorded_for_date }} ·
                                        {{ log.name }} #{{
                                            log.workout_session_id
                                        }}
                                    </option>
                                </select></label
                            >
                            <button
                                class="chip"
                                :disabled="!form.record || form.processing"
                                @click="send('link')"
                            >
                                Vincular entrenamiento
                            </button>
                        </template>
                    </div></template
                ></template
            >
            <p
                v-else-if="entry.attendance_status === 'recovered'"
                class="font-semibold text-blue-600 dark:text-blue-400"
            >
                Falta recuperada el
                <Link
                    v-if="entry.recovered_on_date"
                    class="underline"
                    :href="
                        calendar({
                            query: { date: entry.recovered_on_date, zone },
                        })
                    "
                    >{{ entry.recovered_on_date }} →</Link
                >
                <Link
                    v-if="entry.recovery_workout_session_id"
                    :href="show.url(entry.recovery_workout_session_id)"
                    class="underline"
                    >Ver entrenamiento</Link
                >
            </p>
            <template v-else>
                <p class="font-semibold text-emerald-700 dark:text-emerald-400">
                    ✓ Asistí
                    {{
                        entry.declared_completion === 'partial'
                            ? '· Parcial'
                            : entry.declared_completion === 'completed'
                              ? '· Completo'
                              : ''
                    }}
                    {{ entry.has_detail ? '' : '· Sin detalle' }}
                </p>
                <Link
                    v-if="entry.workout_session_id"
                    :href="show.url(entry.workout_session_id)"
                    class="underline"
                    >Ver registro</Link
                >
            </template>
        </template>
        <StartWorkout
            v-else-if="slot.planning_status === 'in_progress'"
            :slot="slot.id"
            status="in_progress"
        />
        <template
            v-else-if="
                slot.scheduled_date <= today &&
                ['planned', 'rescheduled'].includes(slot.planning_status)
            "
        >
            <p
                v-if="past"
                class="font-semibold text-amber-700 dark:text-amber-400"
            >
                Pendiente de confirmar · ¿Entrenaste ese día?
            </p>
            <div class="flex flex-wrap gap-2">
                <StartWorkout :slot="slot.id" :retrospective="past" />
                <button class="chip" @click="panel = !panel">
                    {{ panel ? 'Cerrar' : 'Asistí sin detalle' }}
                </button>
                <button
                    v-if="!recovery"
                    class="chip"
                    :disabled="form.processing"
                    @click="send('absent')"
                >
                    No asistí
                </button>
            </div>
            <div v-if="panel" class="space-y-3 rounded-lg border p-3">
                <p>
                    Se registrará tu asistencia sin crear series, pesos ni
                    porcentajes de ejecución.
                </p>
                <label
                    >Cómo entrenaste<select v-model="form.completion">
                        <option value="">Solo asistencia</option>
                        <option value="completed">Completo</option>
                        <option value="partial">Parcial</option>
                    </select></label
                >
                <button
                    class="jf-action"
                    :disabled="form.processing"
                    @click="send('present')"
                >
                    Confirmar asistencia
                </button>
            </div>
        </template>
        <p
            v-for="message in form.errors"
            :key="message"
            role="alert"
            class="text-destructive"
        >
            {{ message }}
        </p>
    </div>
</template>
<style scoped>
button {
    cursor: pointer;
}
button:disabled {
    opacity: 0.5;
    cursor: default;
}
.chip {
    border: 1px solid var(--border);
    border-radius: 0.65rem;
    padding: 0.55rem 0.8rem;
    font-weight: 600;
}
input,
select {
    display: block;
    min-width: 0;
    width: 100%;
    padding: 0.6rem;
    margin-top: 0.3rem;
    border: 1px solid var(--border);
    border-radius: 0.65rem;
    background: var(--background);
}
</style>
