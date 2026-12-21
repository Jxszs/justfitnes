<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { athlete, index, propose } from '@/routes/coaching';
type Slot = {
    id: number;
    name: string;
    date: string;
    time: string | null;
    status: string;
    movable: boolean;
    min: string;
    max: string;
};
type LoggedSet = {
    id: number;
    purpose: string;
    reps: number | null;
    weight: number | null;
    unit: string | null;
    load: string | null;
    scope: string | null;
    side: string;
    seconds: number | null;
    distance: number | string | null;
    distanceUnit: string | null;
};
const props = defineProps<{
    linkId: number;
    name: string;
    date: string;
    start: string;
    end: string;
    permissions: { calendar: boolean; history: boolean; propose: boolean };
    agenda: Slot[];
    history: {
        page: number;
        more: boolean;
        items: {
            id: number;
            date: string;
            name: string;
            status: string;
            exercises: {
                id: number;
                name: string;
                variant: string | null;
                sets: LoggedSet[];
            }[];
        }[];
    } | null;
    routines: { id: number; name: string }[];
    sent: { id: number; title: string; kind: string; status: string }[];
}>();
const routineForm = useForm({ kind: 'routine', version: '', note: '' });
const moveForm = useForm({ kind: 'move', source: '', date: '', note: '' });
const date = ref(props.date);
watch(
    () => props.date,
    (value) => {
        date.value = value;
    },
);
const source = computed(() =>
    props.agenda.find((slot) => String(slot.id) === moveForm.source),
);
watch(source, () => {
    moveForm.date = '';
});
const proposalStatus: Record<string, string> = {
    pending: 'Pendiente',
    accepted: 'Aprobada',
    declined: 'Rechazada',
    cancelled: 'Cancelada',
};
const calendarStatus: Record<string, string> = {
    planned: 'Planificada',
    rescheduled: 'Reprogramada',
    in_progress: 'En curso',
    attended: 'Asistió',
    missed: 'Inasistencia',
    partial: 'Parcial',
    completed: 'Completa',
};
function go() {
    router.get(
        athlete.url(props.linkId),
        { date: date.value, history_page: props.history?.page ?? 1 },
        { preserveScroll: true },
    );
}
const pageLink = (page: number) =>
    athlete(props.linkId, { query: { date: props.date, history_page: page } });
function setLabel(set: LoggedSet) {
    const load =
        set.load === 'added'
            ? 'Lastre'
            : set.load === 'assisted'
              ? 'Asistencia'
              : set.load === 'bodyweight'
                ? 'Peso corporal'
                : '';
    return [
        set.purpose === 'warmup' ? 'Calentamiento' : 'Trabajo',
        load,
        set.weight !== null
            ? set.weight / 1000 + ' ' + (set.unit ?? 'kg')
            : null,
        set.scope === 'per_dumbbell' ? 'Por mancuerna' : null,
        set.side === 'left'
            ? 'Izquierda'
            : set.side === 'right'
              ? 'Derecha'
              : null,
        set.reps ? set.reps + ' reps' : null,
        set.seconds ? set.seconds + ' s' : null,
        set.distance ? set.distance + ' ' + set.distanceUnit : null,
    ]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <Head :title="name + ' · Deportista'" />
    <div class="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-8">
        <header class="space-y-2">
            <Link :href="index()" class="jf-link"
                >← Entrenamiento asesorado</Link
            >
            <h1 class="jf-title text-3xl wrap-anywhere sm:text-5xl">
                {{ name }}
            </h1>
        </header>
        <section v-if="permissions.calendar" class="jf-card space-y-3">
            <h2 class="text-xl font-bold">Calendario</h2>
            <p class="text-sm">{{ start }} al {{ end }}</p>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="go">
                <label class="space-y-1">
                    <span class="block font-semibold">Fecha de la semana</span>
                    <input
                        v-model="date"
                        type="date"
                        required
                        class="rounded-lg border bg-background p-2"
                    />
                </label>
                <button class="jf-action">Ver semana</button>
            </form>
            <p v-if="!agenda.length" class="text-sm text-muted-foreground">
                Sin sesiones para esta semana.
            </p>
            <ul v-else class="space-y-2">
                <li v-for="slot in agenda" :key="slot.id" class="border-t pt-2">
                    <strong class="wrap-anywhere">{{ slot.name }}</strong>
                    <p class="text-sm">
                        {{ slot.date
                        }}{{ slot.time ? ' · ' + slot.time.slice(0, 5) : '' }} ·
                        {{ calendarStatus[slot.status] ?? slot.status }}
                    </p>
                </li>
            </ul>
            <form
                v-if="
                    permissions.propose && agenda.some((slot) => slot.movable)
                "
                class="space-y-3 border-t pt-3"
                @submit.prevent="
                    moveForm.post(propose.url(linkId), {
                        preserveScroll: true,
                        onSuccess: () => moveForm.reset(),
                    })
                "
            >
                <h3 class="font-semibold">Proponer cambio de fecha</h3>
                <label class="block max-w-md space-y-1">
                    <span class="block">Sesión pendiente</span>
                    <select
                        v-model="moveForm.source"
                        class="w-full rounded-lg border bg-background p-2"
                        required
                    >
                        <option value="" disabled>Elige una sesión</option>
                        <option
                            v-for="slot in agenda.filter(
                                (item) => item.movable,
                            )"
                            :key="slot.id"
                            :value="String(slot.id)"
                        >
                            {{ slot.date }} · {{ slot.name }}
                        </option>
                    </select>
                </label>
                <label v-if="source" class="block space-y-1">
                    <span class="block"
                        >Nuevo día libre de la misma semana</span
                    >
                    <input
                        v-model="moveForm.date"
                        class="rounded-lg border bg-background p-2"
                        :min="source.min"
                        :max="source.max"
                        required
                        type="date"
                    />
                </label>
                <label class="block max-w-md space-y-1"
                    ><span class="block">Nota opcional</span
                    ><textarea
                        v-model="moveForm.note"
                        class="w-full rounded-lg border bg-background p-2"
                        maxlength="500"
                    ></textarea>
                </label>
                <p
                    v-if="
                        moveForm.errors.date ||
                        moveForm.errors.source ||
                        moveForm.errors.note
                    "
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{
                        moveForm.errors.date ||
                        moveForm.errors.source ||
                        moveForm.errors.note
                    }}
                </p>
                <button
                    class="jf-action"
                    :disabled="moveForm.processing || !source"
                >
                    Enviar cambio para aprobación
                </button>
                <p v-if="moveForm.recentlySuccessful" role="status">
                    Propuesta enviada.
                </p>
            </form>
        </section>
        <section v-if="permissions.propose" class="jf-card space-y-3">
            <h2 class="text-xl font-bold">Proponer una rutina</h2>
            <p v-if="!routines.length">
                Crea una rutina en tu cuenta para compartir una copia.
            </p>
            <form
                v-else
                class="space-y-3"
                @submit.prevent="
                    routineForm.post(propose.url(linkId), {
                        preserveScroll: true,
                        onSuccess: () => routineForm.reset(),
                    })
                "
            >
                <label class="block max-w-md space-y-1">
                    <span class="block font-semibold">Una de mis rutinas</span>
                    <select
                        v-model="routineForm.version"
                        required
                        class="w-full rounded-lg border bg-background p-2"
                    >
                        <option value="" disabled>Elige una rutina</option>
                        <option
                            v-for="routine in routines"
                            :key="routine.id"
                            :value="String(routine.id)"
                        >
                            {{ routine.name }}
                        </option>
                    </select>
                </label>
                <label class="block max-w-md space-y-1"
                    ><span class="block">Nota opcional</span
                    ><textarea
                        v-model="routineForm.note"
                        class="w-full rounded-lg border bg-background p-2"
                        maxlength="500"
                    ></textarea>
                </label>
                <p class="text-sm text-muted-foreground">
                    Si el deportista aprueba, recibirá su propia copia como
                    borrador.
                </p>
                <p
                    v-if="routineForm.errors.version || routineForm.errors.note"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    {{ routineForm.errors.version || routineForm.errors.note }}
                </p>
                <button class="jf-action" :disabled="routineForm.processing">
                    Enviar rutina para aprobación
                </button>
                <p v-if="routineForm.recentlySuccessful" role="status">
                    Propuesta enviada.
                </p>
            </form>
        </section>
        <section v-if="sent.length" class="jf-card space-y-3">
            <h2 class="text-xl font-bold">Propuestas enviadas</h2>
            <p
                v-for="item in sent"
                :key="item.id"
                class="border-t pt-2 wrap-anywhere"
            >
                {{ item.title }} · {{ proposalStatus[item.status] }}
            </p>
        </section>
        <section v-if="history" class="jf-card space-y-3">
            <h2 class="text-xl font-bold">Historial de entrenamiento</h2>
            <p
                v-if="!history.items.length"
                class="text-sm text-muted-foreground"
            >
                Sin sesiones finalizadas en esta página.
            </p>
            <details
                v-for="log in history.items"
                :key="log.id"
                class="space-y-2 border-t pt-2"
            >
                <summary class="cursor-pointer font-semibold wrap-anywhere">
                    {{ log.date }} · {{ log.name }} ·
                    {{ log.status === 'partial' ? 'Parcial' : 'Completa' }}
                </summary>
                <p
                    v-if="!log.exercises.length"
                    class="text-sm text-muted-foreground"
                >
                    Sesión sin ejercicios registrados.
                </p>
                <div
                    v-for="exercise in log.exercises"
                    :key="exercise.id"
                    class="rounded-lg border p-3"
                >
                    <strong
                        >{{ exercise.name
                        }}{{
                            exercise.variant ? ' · ' + exercise.variant : ''
                        }}</strong
                    >
                    <ul class="text-sm">
                        <li v-for="set in exercise.sets" :key="set.id">
                            {{ setLabel(set) }}
                        </li>
                    </ul>
                </div>
            </details>
            <div class="flex flex-wrap gap-3">
                <Link
                    v-if="history.page > 1"
                    :href="pageLink(history.page - 1)"
                    class="jf-link"
                    preserve-scroll
                    >Anterior</Link
                >
                <Link
                    v-if="history.more"
                    :href="pageLink(history.page + 1)"
                    class="jf-link"
                    preserve-scroll
                    >Siguiente</Link
                >
            </div>
        </section>
    </div>
</template>
