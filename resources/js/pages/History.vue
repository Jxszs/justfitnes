<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import HistoryEditor from '@/components/HistoryEditor.vue';
import { history } from '@/routes';
import {
    labels,
    describe,
    type Session,
    type Snapshot,
    type Manual,
    type Choice,
} from '@/types/history';
type RecordItem = {
    name: string;
    weight: number;
    unit: string;
    load: string;
    scope: string;
    side: string;
    date: string;
};
const props = defineProps<{
    logs: Session[];
    manuals: Manual[];
    chosen: Manual | null;
    detail: Snapshot | null;
    catalog: Choice[];
    revisions: {
        id: number;
        occurred_at: string;
        action: string;
        reason: string | null;
    }[];
    compare: { before: Snapshot | Manual; after: Snapshot | Manual } | null;
    stats: {
        volume: number;
        count: number;
        streak: number;
        records: RecordItem[];
    };
}>();
const editor = ref<InstanceType<typeof HistoryEditor>>();
const tabs = ['Entrenamientos', 'Asistencia', 'Papelera'];
const tab = ref(0),
    search = ref(''),
    from = ref(''),
    to = ref(''),
    status = ref('');
const normalize = (value: string) =>
    value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
function matches(name: string, d: string) {
    return (
        (!from.value || from.value <= d) &&
        (!to.value || d <= to.value) &&
        normalize(name).includes(normalize(search.value))
    );
}
const logsFiltered = computed(() =>
    props.logs.filter(
        (l) =>
            !!l.deleted_at === (tab.value === 2) &&
            (!status.value || l.status === status.value) &&
            matches(
                [l.name, ...l.exercises].join(' '),
                l.started_on_local_date,
            ),
    ),
);
const attendance = computed(() =>
    props.manuals.filter((m) => matches(m.name, m.recorded_for_date)),
);
const log = computed(() => props.detail?.log);
const reference = (revision: number) =>
    history.url({
        query: props.detail
            ? { workout: props.detail.log.id, revision }
            : { manual: props.chosen?.id, revision },
    });
const format = (date: string) =>
    new Date(date.replace(' ', 'T') + 'Z').toLocaleString('es-CL');
</script>
<template>
    <Head title="Historial" />
    <div class="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="jf-title text-3xl sm:text-5xl">Historial</h1>
            <Link v-if="detail || chosen" :href="history.url()" class="pill"
                >← Volver al historial</Link
            >
        </header>
        <template v-if="!detail && !chosen">
            <div class="jf-stats">
                <div>
                    <strong class="block text-xl">{{ stats.count }}</strong
                    >Series de trabajo
                </div>
                <div class="min-w-0 wrap-anywhere">
                    <strong class="block text-xl"
                        >{{ stats.volume.toLocaleString('es-CL') }} kg</strong
                    >Volumen
                </div>
                <div>
                    <strong class="block text-xl">{{ stats.streak }}</strong
                    >Mejor racha en días
                </div>
            </div>
            <details class="jf-card">
                <summary class="cursor-pointer font-bold">
                    Mejores cargas · {{ stats.records.length }}
                </summary>
                <p class="my-3 text-sm text-muted-foreground">
                    Solo series de trabajo confirmadas con peso externo o
                    lastre. El volumen suma peso registrado por repeticiones en
                    kg, sin duplicar los valores por mancuerna.
                </p>
                <p
                    v-for="(r, i) in stats.records"
                    :key="i"
                    class="border-t py-2 text-sm wrap-anywhere"
                >
                    <b>{{ r.name }} · {{ r.weight }} {{ r.unit }}</b>
                    {{ r.load === 'added' ? '· Lastre' : '' }}
                    {{
                        r.scope === 'per_dumbbell'
                            ? '· Por mancuerna'
                            : '· Total'
                    }}
                    {{
                        r.side === 'left'
                            ? '· Izquierda'
                            : r.side === 'right'
                              ? '· Derecha'
                              : ''
                    }}
                    · {{ r.date }}
                </p>
            </details>
            <nav
                class="flex flex-wrap gap-2"
                aria-label="Secciones del historial"
            >
                <button
                    v-for="(label, i) in tabs"
                    :key="label"
                    class="pill flex-auto px-2! text-xs! sm:flex-none sm:text-sm!"
                    :aria-pressed="tab === i"
                    @click="
                        tab = i;
                        status = '';
                    "
                >
                    {{ label }}
                </button>
            </nav>
            <div class="grid grid-cols-2 gap-2 lg:grid-cols-4">
                <label class="col-span-2 lg:col-span-1"
                    >Buscar<input
                        v-model="search"
                        type="search"
                        placeholder="Sesión o ejercicio"
                /></label>
                <label>Desde<input v-model="from" type="date" /></label
                ><label>Hasta<input v-model="to" type="date" /></label>
                <label class="col-span-2 lg:col-span-1" v-if="tab !== 1"
                    >Resultado<select v-model="status">
                        <option value="">Todos</option>
                        <option value="completed">Completo</option>
                        <option value="partial">Parcial</option>
                    </select></label
                >
            </div>
            <p v-if="tab === 2" class="text-sm text-muted-foreground">
                Los entrenamientos de la papelera quedan fuera de las
                estadísticas. El plazo de recuperación es de 30 días.
            </p>
            <template v-if="tab === 1">
                <p v-if="!attendance.length" class="jf-card">
                    No hay asistencias manuales ni faltas para estos filtros.
                </p>
                <Link
                    v-for="a in attendance"
                    :key="a.id"
                    class="jf-card block wrap-anywhere"
                    :href="history.url({ query: { manual: a.id } })"
                    ><strong>{{ a.name }}</strong> · {{ a.recorded_for_date }} ·
                    {{ labels[a.attendance_status] }}
                    {{ labels[a.declared_completion ?? ''] }} →</Link
                >
            </template>
            <template v-else>
                <p v-if="!logsFiltered.length" class="jf-card">
                    {{
                        tab === 2
                            ? 'No hay entrenamientos en la papelera para estos filtros.'
                            : 'No hay entrenamientos que mostrar.'
                    }}
                </p>
                <Link
                    v-for="l in logsFiltered"
                    :key="l.id"
                    :href="history.url({ query: { workout: l.id } })"
                    class="jf-card block space-y-2 wrap-anywhere hover:border-[var(--signal)]"
                >
                    <p class="text-sm font-semibold text-[var(--signal)]">
                        {{ l.started_on_local_date }} · {{ labels[l.status] }}
                    </p>
                    <h2 class="text-xl font-bold">{{ l.name }} →</h2>
                    <p class="text-sm text-muted-foreground">
                        {{
                            l.exercises.join(' · ') ||
                            'Sin ejercicios registrados'
                        }}
                    </p>
                    <p v-if="l.purge_after_at" class="text-sm">
                        Vence el {{ format(l.purge_after_at) }}
                    </p>
                </Link></template
            >
        </template>
        <template v-else>
            <HistoryEditor
                ref="editor"
                :detail="detail"
                :chosen="chosen"
                :catalog="catalog"
            />
            <article
                v-if="detail && log"
                class="jf-card space-y-4 wrap-anywhere"
            >
                <h2 class="text-2xl font-bold">{{ log.name }}</h2>
                <p>
                    {{ log.started_on_local_date }} · {{ labels[log.status] }}
                    {{ log.deleted_at ? '· En papelera' : '' }}
                </p>
                <p v-if="detail.slot_date">Cita del {{ detail.slot_date }}</p>
                <p v-if="detail.recovery">Recuperación del plan</p>
                <p v-if="log.notes">{{ log.notes }}</p>
                <div v-if="log.deleted_at" class="flex flex-wrap gap-3">
                    <button class="jf-action" @click="editor?.open('restore')">
                        Restaurar
                    </button>
                    <button
                        class="pill text-destructive"
                        @click="editor?.open('purge')"
                    >
                        Eliminar definitivamente
                    </button>
                </div>
                <div v-else class="flex flex-wrap gap-3">
                    <button class="jf-action" @click="editor?.open('info')">
                        Editar entrenamiento</button
                    ><button class="pill" @click="editor?.open('add')">
                        + Ejercicio</button
                    ><button
                        class="pill text-destructive"
                        @click="editor?.open('trash')"
                    >
                        Enviar a papelera
                    </button>
                </div>
            </article>
            <article v-else-if="chosen" class="jf-card space-y-3">
                <h2 class="text-xl font-bold">
                    {{ chosen.name }} · {{ chosen.recorded_for_date }}
                </h2>
                <p>
                    {{ labels[chosen.attendance_status] }}
                    {{ labels[chosen.declared_completion ?? ''] }}
                </p>
                <button class="jf-action" @click="editor?.open('attendance')">
                    Corregir asistencia
                </button>
            </article>
            <section
                v-for="r in detail?.rows"
                :key="r.id"
                class="jf-card space-y-4 wrap-anywhere"
            >
                <h3 class="text-lg font-bold">
                    {{ r.name_snapshot }} {{ r.variant_snapshot }}
                </h3>
                <div v-if="!log?.deleted_at" class="flex flex-wrap gap-2">
                    <button class="pill" @click="editor?.open('exercise', r)">
                        Cambiar ejercicio</button
                    ><button class="pill" @click="editor?.open('more', r)">
                        + Serie</button
                    ><button
                        class="pill"
                        @click="editor?.open('remove_exercise', r)"
                    >
                        Quitar ejercicio
                    </button>
                </div>
                <div
                    v-for="s in r.sets"
                    :key="s.id"
                    class="flex flex-wrap items-center justify-between gap-3 border-t pt-3 text-sm"
                >
                    <p>{{ describe(s) }}</p>
                    <div v-if="!log?.deleted_at" class="flex gap-3">
                        <button
                            class="font-semibold underline"
                            @click="editor?.open('set', r, s)"
                        >
                            Editar serie</button
                        ><button @click="editor?.open('remove_set', r, s)">
                            Quitar
                        </button>
                    </div>
                </div>
            </section>
            <section class="jf-card space-y-3">
                <h2 class="text-xl font-bold">
                    Revisiones · {{ revisions.length }}
                </h2>
                <p v-if="!revisions.length">
                    Este registro conserva sus datos originales.
                </p>
                <div v-if="compare" class="grid gap-4 text-sm md:grid-cols-2">
                    <div
                        v-for="(state, k) in compare"
                        :key="k"
                        class="min-w-0 rounded-lg border p-3 wrap-anywhere"
                    >
                        <strong class="text-[var(--signal)]">{{
                            k === 'before' ? 'Antes' : 'Después'
                        }}</strong>
                        <template v-if="'log' in state">
                            <p>
                                {{ state.log.name }} ·
                                {{ state.log.started_on_local_date }} ·
                                {{ labels[state.log.status] }}
                                {{ state.log.deleted_at ? '· Papelera' : '' }}
                            </p>
                            <p>{{ state.log.notes }}</p>
                            <div
                                v-for="r in state.rows"
                                :key="r.id"
                                class="mt-2 border-t pt-2"
                            >
                                <b
                                    >{{ r.name_snapshot }}
                                    {{ r.variant_snapshot }}</b
                                >
                                <p v-for="s in r.sets" :key="s.id">
                                    {{ describe(s) }}
                                </p>
                            </div>
                        </template>
                        <p v-else>
                            {{ labels[state.attendance_status] }}
                            {{ labels[state.declared_completion ?? ''] }}
                        </p>
                    </div>
                </div>
                <Link
                    v-for="revision in revisions"
                    :key="revision.id"
                    :href="reference(revision.id)"
                    preserve-scroll
                    class="block border-t pt-3 text-sm wrap-anywhere"
                >
                    <b
                        >{{ labels[revision.action] }} ·
                        {{ format(revision.occurred_at) }}</b
                    >
                    {{ revision.reason }}
                    <span class="underline">Comparar</span>
                </Link>
            </section>
        </template>
    </div>
</template>
<style scoped>
button {
    cursor: pointer;
}
.pill {
    border: 1px solid var(--border);
    border-radius: 0.7rem;
    padding: 0.6rem 0.85rem;
    font-size: 0.875rem;
    font-weight: 600;
}
.pill[aria-pressed='true'] {
    background: var(--lime);
    color: #141613;
}
label {
    display: block;
    min-width: 0;
    font-size: 0.875rem;
}
input,
select {
    width: 100%;
    display: block;
    min-width: 0;
    margin-top: 0.25rem;
    background: var(--background);
    border: 1px solid var(--border);
    border-radius: 0.6rem;
    padding: 0.65rem;
}
</style>
