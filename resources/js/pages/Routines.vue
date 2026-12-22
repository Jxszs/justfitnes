<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ChartNoAxesCombined, Layers3 } from '@lucide/vue';
import { ref, computed, nextTick } from 'vue';
import { importStarter, store, update, transition } from '@/routes/plans';
import { exercisePerformance, exercises } from '@/routes';

type Item = {
    id: number;
    name: string;
    normalized_name: string;
    tracking_mode: string;
    default_weight_unit: string | null;
    variants: { id: number; name: string }[];
};
type Amount = number | null | '';
type Row = {
    exercise: number | null;
    variant: number | null;
    sets: number;
    min: Amount;
    max: Amount;
    weight: Amount;
    unit: string;
    seconds: Amount;
    distance: Amount;
    distance_unit: string;
    rest: Amount;
    optional: boolean;
    notes: string | null;
    label?: string;
    variant_name?: string | null;
    mode?: string;
};
type Session = {
    archived?: boolean;
    name: string;
    minutes: Amount;
    notes: string | null;
    rows: Row[];
};
type Draft = {
    name: string;
    goal: string | null;
    split: string;
    starts_on: string | null;
    auto_activate: boolean;
    ends_on: string | null;
    sessions: Session[];
};
type Version = {
    version_number: number;
    published_at: string;
    snapshot: Draft;
};
const states = {
    draft: 'Borrador',
    active: 'Principal',
    ended: 'Finalizada',
    archived: 'Archivada',
};
type Plan = {
    id: number;
    name: string;
    status: keyof typeof states;
    auto_activate: boolean | number;
    versions: Version[];
};
const props = defineProps<{
    plans: Plan[];
    catalog: Item[];
    distanceUnit: string;
    today: string;
    starters: Record<
        string,
        { name: string; rows: { key: string; min: number; max: number }[] }[]
    >;
}>();
const session = (name: string): Session => ({
    name,
    minutes: null,
    notes: '',
    rows: [],
});
const blank = (): Draft => ({
    name: '',
    goal: '',
    split: 'Personalizada',
    starts_on: '',
    auto_activate: false,
    ends_on: '',
    sessions: [session('Sesión 1')],
});
const form = useForm({ ...blank(), base: 0, source: null as number | null });
const editing = ref(false),
    current = ref<number | null>(null),
    archived = ref(false),
    notice = ref(''),
    error = ref('');
const edition = ref('Personalizada');
const templateMode = ref<'empty' | 'suggested'>('empty');
const starterBusy = ref(false);
const starterError = ref('');
const page = usePage();
const focusedRoutine = computed(() =>
    new URLSearchParams(page.url.split('?')[1] ?? '').get('continuidad'),
);
const extensionEnds = ref<Record<number, string>>({});
const continuityTitle = ref('');
const selected = ref<Record<number, number>>({});
const visible = computed(() =>
    props.plans.filter((p) => (p.status === 'archived') === archived.value),
);
const version = (p: Plan) =>
    p.versions[selected.value[p.id] ?? 0] ?? p.versions[0];
const sessionsByPlan = ref<Record<number, number>>({});
const sessionIndex = (plan: Plan) => {
    const sessions = version(plan).snapshot.sessions;
    const selectedIndex = sessionsByPlan.value[plan.id];
    if (selectedIndex !== undefined && sessions[selectedIndex])
        return selectedIndex;
    const firstActive = sessions.findIndex((session) => !session.archived);
    return Math.max(0, firstActive);
};
const pickedSession = (plan: Plan) =>
    version(plan).snapshot.sessions[sessionIndex(plan)];
const item = (row: Row) => props.catalog.find((x) => x.id === row.exercise);
const library = computed(() =>
    props.plans
        .filter((p) => p.status !== 'archived')
        .flatMap((p) =>
            p.versions[0].snapshot.sessions
                .filter((s) => !s.archived)
                .map((s) => ({ from: p.name, session: s })),
        ),
);
function importSession(s: Session) {
    const copy: Session = JSON.parse(JSON.stringify(s));
    const first = form.sessions[0];
    if (
        form.sessions.length === 1 &&
        first.name === 'Sesión 1' &&
        !first.rows.length &&
        !first.minutes &&
        !first.notes
    ) {
        form.sessions.splice(0, 1, copy);
    } else {
        form.sessions.push(copy);
    }
}
function open(plan?: Plan, copy = false) {
    const v = plan ? version(plan) : null;
    current.value = plan && !copy ? plan.id : null;
    const draft: Draft = v ? JSON.parse(JSON.stringify(v.snapshot)) : blank();
    draft.auto_activate = Boolean(
        plan && !copy && plan.status === 'draft' && plan.auto_activate,
    );
    templateMode.value = 'empty';
    edition.value = props.starters[draft.split] ? draft.split : 'Personalizada';
    starterError.value = '';
    continuityTitle.value = '';
    if (copy) {
        draft.name = (draft.name + ' (copia)').slice(0, 100);
        draft.starts_on = '';
        draft.ends_on = '';
    }
    form.clearErrors();
    Object.assign(form, draft, {
        base: plan && !copy ? plan.versions[0].version_number : 0,
        source: copy ? null : (v?.version_number ?? null),
    });
    editing.value = true;
    notice.value = '';
    error.value = '';
    void nextTick(() => window.scrollTo(0, 0));
}
function preset() {
    if (
        (form.sessions.some((s) => s.rows.length || s.notes || s.minutes) ||
            form.sessions.length > 1 ||
            form.sessions[0]?.name !== 'Sesión 1') &&
        !window.confirm(
            '¿Reemplazar las sesiones del formulario por la división elegida?',
        )
    )
        return;
    const key = edition.value;
    const recipe = props.starters[key];
    if (!recipe) return;
    starterError.value = '';
    if (templateMode.value === 'empty') {
        form.split = key;
        form.sessions = recipe.map((s) => session(s.name));
        return;
    }
    router.post(
        importStarter.url(),
        { division: key },
        {
            preserveScroll: true,
            onStart: () => {
                starterBusy.value = true;
            },
            onFinish: () => {
                starterBusy.value = false;
            },
            onError: (errors) => {
                starterError.value =
                    errors.division || 'No se pudo cargar la plantilla.';
            },
            onSuccess: (page) => {
                const catalog = new Map(
                    (page.props.catalog as Item[]).map((e) => [
                        e.normalized_name,
                        e,
                    ]),
                );
                if (
                    recipe.some((s) => s.rows.some((r) => !catalog.has(r.key)))
                ) {
                    starterError.value =
                        'No se encontraron todos los ejercicios importados.';
                    return;
                }
                form.split = key;
                form.sessions = recipe.map((s) => ({
                    ...session(s.name),
                    rows: s.rows.map((r) => {
                        const exercise = catalog.get(r.key);
                        return {
                            ...newRow(),
                            exercise: exercise?.id ?? null,
                            min: r.min,
                            max: r.max,
                            unit: exercise?.default_weight_unit ?? 'kg',
                        };
                    }),
                }));
            },
        },
    );
}
function newRow(): Row {
    return {
        exercise: null,
        variant: null,
        sets: 3,
        min: null,
        max: null,
        weight: null,
        unit: 'kg',
        seconds: null,
        distance: null,
        distance_unit: props.distanceUnit,
        rest: 90,
        optional: false,
        notes: '',
    };
}
function add(s: Session) {
    s.rows.push(newRow());
}
function change(r: Row) {
    Object.assign(r, {
        variant: null,
        min: null,
        max: null,
        weight: null,
        seconds: null,
        distance: null,
        unit: item(r)?.default_weight_unit ?? 'kg',
    });
}
function move<T>(list: T[], i: number, step: number) {
    list.splice(i + step, 0, ...list.splice(i, 1));
}
function duplicate(s: Session) {
    const copy: Session = JSON.parse(JSON.stringify(s));
    copy.name = (s.name.replace(/ A$/, '') + ' B').slice(0, 80);
    copy.archived = false;
    form.sessions.push(copy);
}
function nextDay(date: string, days = 1) {
    const result = new Date(date + 'T12:00:00Z');
    result.setUTCDate(result.getUTCDate() + days);
    return result.toISOString().slice(0, 10);
}
function continueRoutine(p: Plan, mode: 'repeat' | 'modify' | 'new') {
    const previous = p.versions[0].snapshot;
    const starts = previous.ends_on ? nextDay(previous.ends_on) : props.today;
    open(mode === 'new' ? undefined : p, mode !== 'new');
    continuityTitle.value =
        mode === 'repeat'
            ? 'Repetir rutina'
            : mode === 'modify'
              ? 'Modificar para el siguiente bloque'
              : 'Empezar otra rutina';
    form.starts_on = starts < props.today ? props.today : starts;
    if (mode !== 'new') {
        form.name = (
            previous.name +
            (mode === 'repeat' ? ' (repetición)' : ' (nuevo bloque)')
        ).slice(0, 100);
        if (previous.starts_on && previous.ends_on) {
            const span = Math.round(
                (Date.parse(previous.ends_on) -
                    Date.parse(previous.starts_on)) /
                    86400000,
            );
            form.ends_on = nextDay(form.starts_on, span);
        }
    }
}
function extend(p: Plan) {
    notice.value = '';
    error.value = '';
    router.patch(
        transition.url(p.id),
        {
            action: 'extend',
            ends_on: extensionEnds.value[p.id],
            base: p.versions[0].version_number,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                error.value =
                    errors.ends_on ||
                    errors.sessions ||
                    errors.base ||
                    'No se pudo prolongar la rutina.';
            },
            onSuccess: () => {
                delete extensionEnds.value[p.id];
                notice.value =
                    p.status === 'ended'
                        ? 'Rutina prolongada como borrador. Puedes activarla cuando quieras.'
                        : 'Rutina principal prolongada.';
            },
        },
    );
}
function save() {
    form.transform((data) => ({
        ...data,
        sessions: data.sessions.map((s) => ({
            ...s,
            rows: s.rows.map((r) => ({
                exercise: r.exercise,
                variant: r.variant,
                sets: r.sets,
                min: r.min,
                max: r.max,
                weight: r.weight,
                unit: r.unit,
                seconds: r.seconds,
                distance: r.distance,
                distance_unit: r.distance_unit,
                rest: r.rest,
                optional: r.optional,
                notes: r.notes,
            })),
        })),
    }));
    const options = {
        onSuccess: () => {
            editing.value = false;
            archived.value = false;
            selected.value = {};
            notice.value = 'Rutina guardada.';
        },
    };
    if (current.value) {
        form.put(update.url(current.value), options);
    } else {
        form.post(store.url(), options);
    }
}
function act(p: Plan, action: string) {
    const main = props.plans.find((x) => x.status === 'active');
    if (
        action === 'activate' &&
        main &&
        !window.confirm(
            'Al activar ' +
                p.name +
                ' finalizará ' +
                main.name +
                '. ¿Continuar?',
        )
    )
        return;
    if (
        action === 'archive' &&
        p.status === 'active' &&
        !window.confirm('¿Archivar la principal y dejar de usarla?')
    )
        return;
    error.value = '';
    notice.value = '';
    router.patch(
        transition.url(p.id),
        { action },
        {
            onError: (e) => {
                error.value = e.action;
            },
            onSuccess: () => {
                archived.value = false;
                notice.value =
                    action === 'activate'
                        ? 'Rutina principal actualizada.'
                        : action === 'archive'
                          ? 'Rutina archivada.'
                          : 'Recuperada como borrador.';
            },
        },
    );
}
function summary(r: Row) {
    return [
        r.label,
        r.variant_name,
        r.sets + ' series',
        r.min
            ? r.min + (r.max && r.max !== r.min ? '–' + r.max : '') + ' reps'
            : '',
        r.weight != null && r.weight !== '' ? r.weight + ' ' + r.unit : '',
        r.seconds ? r.seconds + ' s' : '',
        r.distance ? r.distance + ' ' + r.distance_unit : '',
        r.rest != null && r.rest !== '' ? 'Descanso ' + r.rest + ' s' : '',
        r.optional ? 'Opcional' : '',
        r.notes,
    ]
        .filter(Boolean)
        .join(' · ');
}
</script>
<template>
    <Head title="Mis rutinas" />
    <div class="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="jf-title text-3xl sm:text-5xl">
                {{
                    editing
                        ? current
                            ? 'Editar rutina'
                            : continuityTitle || 'Nueva rutina'
                        : 'Mis rutinas'
                }}
            </h1>
            <button v-if="!editing" class="jf-action" @click="open()">
                + Nueva rutina
            </button>
        </header>
        <template v-if="!editing">
            <div class="flex flex-wrap gap-3">
                <button
                    v-for="a in [false, true]"
                    :key="String(a)"
                    class="chip"
                    :aria-pressed="archived === a"
                    @click="
                        archived = a;
                        notice = '';
                        error = '';
                    "
                >
                    {{ a ? 'Archivadas' : 'Guardadas' }}
                </button>
            </div>
            <p v-if="notice" role="status">{{ notice }}</p>
            <p v-if="error" role="alert" class="text-destructive">
                {{ error }}
            </p>
            <section v-if="!visible.length" class="jf-card text-center">
                <Layers3
                    class="mx-auto mb-4 size-12 rounded-xl bg-muted p-3 text-[var(--signal)]"
                />
                <h2 class="text-xl font-bold">
                    {{
                        archived
                            ? 'No hay rutinas archivadas.'
                            : 'Todavía no tienes rutinas.'
                    }}
                </h2>
                <p
                    v-if="!archived"
                    class="mx-auto mt-2 max-w-md text-muted-foreground"
                >
                    Empieza con Push / Pull / Legs, Torso / Pierna, Full body o
                    tu propia distribución.
                </p>
            </section>
            <p
                v-if="
                    !archived &&
                    plans.some((p) => p.status === 'draft') &&
                    !plans.some((p) => p.status === 'active')
                "
                class="text-sm text-muted-foreground"
            >
                Todavía no tienes una rutina principal. Activa un borrador
                vigente o espera la activación programada.
            </p>
            <article
                v-for="p in visible"
                :key="p.id"
                class="jf-card space-y-4 border-l-4! border-l-[var(--signal)]! wrap-anywhere"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-sm font-bold text-[var(--signal)]">
                            {{
                                p.auto_activate
                                    ? 'Activación automática programada'
                                    : states[p.status]
                            }}
                            ·
                            {{ version(p).snapshot.split }}
                        </p>
                        <h2 class="text-2xl font-bold">
                            {{ version(p).snapshot.name }}
                        </h2>
                    </div>
                    <label
                        >Historial<select
                            :value="selected[p.id] ?? 0"
                            @change="
                                selected[p.id] = Number(
                                    ($event.target as HTMLSelectElement).value,
                                );
                                delete sessionsByPlan[p.id];
                            "
                        >
                            <option
                                v-for="(v, i) in p.versions"
                                :key="v.version_number"
                                :value="i"
                            >
                                Versión {{ v.version_number }} ·
                                {{ v.published_at.slice(0, 10) }}
                                {{ i === 0 ? '(actual)' : '' }}
                            </option>
                        </select></label
                    >
                </div>
                <details v-if="selected[p.id]" class="rounded-xl border p-3">
                    <summary class="cursor-pointer font-semibold">
                        Comparar con la versión actual
                    </summary>
                    <div class="mt-3 grid gap-4 text-sm md:grid-cols-2">
                        <div
                            v-for="v in [version(p), p.versions[0]]"
                            :key="v.version_number"
                        >
                            <b
                                >V{{ v.version_number }} ·
                                {{ v.snapshot.name }}</b
                            >
                            <p>
                                {{ v.snapshot.goal }} · {{ v.snapshot.split }}
                            </p>
                            <p>
                                {{ v.snapshot.starts_on || 'Inicio libre' }} ·
                                {{ v.snapshot.ends_on || 'Sin fecha final' }}
                            </p>
                            <div
                                v-for="(s, i) in v.snapshot.sessions"
                                :key="i"
                                class="mt-2 border-t pt-2"
                            >
                                <strong
                                    >{{ s.name }}
                                    {{
                                        s.archived ? '(archivada)' : ''
                                    }}</strong
                                >
                                <p>
                                    {{ s.minutes ? s.minutes + ' min' : '' }}
                                    {{ s.notes }}
                                </p>
                                <p v-for="(r, j) in s.rows" :key="j">
                                    {{ summary(r) }}
                                </p>
                            </div>
                        </div>
                    </div>
                </details>
                <p v-if="version(p).snapshot.goal">
                    {{ version(p).snapshot.goal }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{ version(p).snapshot.starts_on || 'Inicio libre' }} ·
                    {{ version(p).snapshot.ends_on || 'Sin fecha final' }}
                </p>
                <div class="space-y-4">
                    <div
                        class="flex flex-wrap items-baseline justify-between gap-2"
                    >
                        <h3 class="font-semibold">Sesiones de la rutina</h3>
                        <span class="text-sm text-muted-foreground"
                            >{{
                                version(p).snapshot.sessions.length
                            }}
                            sesiones</span
                        >
                    </div>
                    <div
                        class="grid grid-cols-2 gap-2 sm:grid-cols-3"
                        role="group"
                        :aria-label="'Sesiones de ' + p.name"
                    >
                        <button
                            v-for="(s, i) in version(p).snapshot.sessions"
                            :key="i"
                            type="button"
                            class="flex min-w-0 items-center gap-2 rounded-xl border px-3 py-2.5 text-left text-sm transition-colors hover:border-[var(--signal)] aria-pressed:border-[var(--signal)] aria-pressed:bg-muted"
                            :aria-pressed="sessionIndex(p) === i"
                            @click="sessionsByPlan[p.id] = i"
                        >
                            <span
                                class="grid size-7 shrink-0 place-items-center rounded-lg bg-muted text-xs font-bold text-[var(--signal)]"
                                >{{ i + 1 }}</span
                            >
                            <span class="min-w-0 font-semibold wrap-anywhere">{{
                                s.name
                            }}</span>
                        </button>
                    </div>
                    <section
                        v-if="pickedSession(p)"
                        class="space-y-3 rounded-2xl border bg-muted/25 p-3 sm:p-4"
                        :aria-label="pickedSession(p)?.name"
                    >
                        <div
                            class="flex flex-wrap items-baseline justify-between gap-2"
                        >
                            <h4 class="text-lg font-bold">
                                {{ pickedSession(p)?.name }}
                            </h4>
                            <span class="text-xs text-muted-foreground">
                                {{
                                    pickedSession(p)?.archived
                                        ? 'Archivada · '
                                        : ''
                                }}{{
                                    pickedSession(p)?.rows.length
                                }}
                                ejercicios{{
                                    pickedSession(p)?.minutes
                                        ? ' · ' +
                                          pickedSession(p)?.minutes +
                                          ' min'
                                        : ''
                                }}
                            </span>
                        </div>
                        <p
                            v-if="pickedSession(p)?.notes"
                            class="text-sm text-muted-foreground"
                        >
                            {{ pickedSession(p)?.notes }}
                        </p>
                        <p
                            v-if="!pickedSession(p)?.rows.length"
                            class="text-sm text-muted-foreground"
                        >
                            Esta sesión todavía no tiene ejercicios.
                        </p>
                        <ol v-else class="divide-y">
                            <li
                                v-for="(r, j) in pickedSession(p)?.rows"
                                :key="j"
                                class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 py-3"
                            >
                                <div class="flex min-w-0 flex-1 gap-3">
                                    <span
                                        class="grid size-7 shrink-0 place-items-center rounded-lg border text-xs font-semibold"
                                        >{{ j + 1 }}</span
                                    >
                                    <div class="min-w-0">
                                        <p class="font-semibold wrap-anywhere">
                                            {{
                                                r.label ||
                                                item(r)?.name ||
                                                'Ejercicio'
                                            }}<span
                                                v-if="r.variant_name"
                                                class="text-muted-foreground"
                                            >
                                                · {{ r.variant_name }}</span
                                            >
                                        </p>
                                        <p
                                            class="text-sm text-muted-foreground"
                                        >
                                            {{
                                                summary({
                                                    ...r,
                                                    label: undefined,
                                                    variant_name: undefined,
                                                    notes: null,
                                                })
                                            }}
                                        </p>
                                        <p
                                            v-if="r.notes"
                                            class="mt-1 text-xs text-muted-foreground"
                                        >
                                            {{ r.notes }}
                                        </p>
                                    </div>
                                </div>
                                <Link
                                    v-if="r.exercise"
                                    :href="
                                        exercisePerformance({
                                            query: {
                                                series:
                                                    r.exercise +
                                                    ':' +
                                                    (r.variant ?? 0),
                                            },
                                        })
                                    "
                                    class="jf-link shrink-0 text-sm"
                                >
                                    <ChartNoAxesCombined
                                        aria-hidden="true"
                                        class="size-4"
                                    />
                                    Ver progreso
                                </Link>
                            </li>
                        </ol>
                    </section>
                </div>
                <div class="flex flex-wrap gap-3 border-t pt-4">
                    <button
                        v-if="p.status === 'draft' && !selected[p.id]"
                        class="jf-action"
                        @click="act(p, 'activate')"
                    >
                        Activar como principal
                    </button>
                    <button
                        v-if="['draft', 'active'].includes(p.status)"
                        class="chip"
                        @click="open(p)"
                    >
                        {{
                            selected[p.id]
                                ? 'Restaurar como nueva versión'
                                : 'Editar'
                        }}
                    </button>
                    <button class="chip" @click="open(p, true)">
                        Duplicar
                    </button>
                    <button
                        class="chip"
                        @click="act(p, archived ? 'restore' : 'archive')"
                    >
                        {{ archived ? 'Recuperar' : 'Archivar' }}
                    </button>
                </div>
                <details
                    v-if="!archived && !selected[p.id]"
                    :id="'continuidad-' + p.id"
                    :open="focusedRoutine === String(p.id) || undefined"
                    class="space-y-3 rounded-xl border p-3"
                >
                    <summary class="cursor-pointer font-semibold">
                        Continuidad de la rutina
                    </summary>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="chip"
                            @click="continueRoutine(p, 'repeat')"
                        >
                            Repetir rutina
                        </button>
                        <button
                            type="button"
                            class="chip"
                            @click="continueRoutine(p, 'modify')"
                        >
                            Modificar para el siguiente bloque
                        </button>
                        <button
                            type="button"
                            class="chip"
                            @click="continueRoutine(p, 'new')"
                        >
                            Empezar otra rutina
                        </button>
                    </div>
                    <form
                        v-if="
                            ['active', 'ended'].includes(p.status) &&
                            p.versions[0].snapshot.ends_on
                        "
                        class="flex flex-wrap items-end gap-3"
                        @submit.prevent="extend(p)"
                    >
                        <label :for="'new-end-' + p.id"
                            >Nueva fecha de fin
                            <input
                                :id="'new-end-' + p.id"
                                v-model="extensionEnds[p.id]"
                                type="date"
                                required
                                :min="
                                    nextDay(
                                        p.versions[0].snapshot.ends_on || today,
                                    )
                                "
                            />
                        </label>
                        <button class="jf-action">Prolongar rutina</button>
                    </form>
                    <p class="text-sm text-muted-foreground">
                        El historial y las citas guardadas conservan sus
                        objetivos. Programa las semanas del siguiente bloque
                        desde Calendario.
                    </p>
                </details>
            </article>
        </template>
        <form v-else class="space-y-5" @submit.prevent="save">
            <section class="jf-card space-y-4">
                <div class="grid gap-3 sm:grid-cols-2">
                    <label
                        >Nombre<input
                            v-model.trim="form.name"
                            required
                            maxlength="100"
                            placeholder="PPL hipertrofia"
                    /></label>
                    <label
                        >Objetivo<input
                            v-model="form.goal"
                            maxlength="200"
                            placeholder="Priorizar brazos"
                    /></label>
                    <label
                        >Inicio opcional<input
                            v-model="form.starts_on"
                            type="date"
                    /></label>
                    <label
                        >Fin opcional<input
                            v-model="form.ends_on"
                            type="date"
                            :min="form.starts_on || undefined"
                    /></label>
                </div>
                <label
                    v-if="
                        !plans.some(
                            (p) => p.id === current && p.status === 'active',
                        )
                    "
                    class="flex items-center gap-2"
                >
                    <input
                        v-model="form.auto_activate"
                        type="checkbox"
                        class="w-auto!"
                    />
                    Activar automáticamente en la fecha de inicio
                </label>
                <p class="text-sm text-muted-foreground">
                    Si mantienes la activación manual, esta rutina esperará tu
                    confirmación.
                </p>
                <label
                    >División<input
                        v-model="form.split"
                        required
                        maxlength="80"
                        list="splits"
                /></label>
                <datalist id="splits">
                    <option
                        v-for="key in new Set(
                            plans.map((p) => p.versions[0].snapshot.split),
                        )"
                        :key="key"
                    >
                        {{ key }}
                    </option>
                </datalist>
                <fieldset class="space-y-2 rounded-xl border p-3">
                    <legend class="font-semibold">Cargar una división</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label
                            >División de la plantilla<select v-model="edition">
                                <option
                                    v-for="(_, key) in starters"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ key }}
                                </option>
                            </select></label
                        >
                        <label
                            >Contenido<select v-model="templateMode">
                                <option value="empty">Estructura vacía</option>
                                <option value="suggested">
                                    Plantilla con ejercicios
                                </option>
                            </select></label
                        >
                    </div>
                    <p
                        v-if="templateMode === 'suggested'"
                        class="text-sm text-muted-foreground"
                    >
                        Se añaden al catálogo los ejercicios que falten. Las
                        cargas quedan por definir.
                    </p>
                    <button
                        type="button"
                        class="chip"
                        :disabled="starterBusy"
                        @click="preset"
                    >
                        Cargar plantilla
                    </button>
                    <p
                        v-if="starterError"
                        role="alert"
                        class="text-destructive"
                    >
                        {{ starterError }}
                    </p>
                </fieldset>
                <details v-if="library.length">
                    <summary class="cursor-pointer font-semibold">
                        Copiar sesión de otra rutina
                    </summary>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button
                            v-for="(entry, k) in library"
                            :key="k"
                            type="button"
                            class="chip"
                            :disabled="form.sessions.length >= 20"
                            @click="importSession(entry.session)"
                        >
                            {{ entry.from }} · {{ entry.session.name }}
                        </button>
                    </div>
                </details>
                <p v-if="!catalog.length">
                    Puedes guardar las sesiones vacías o
                    <Link class="underline" :href="exercises.url()"
                        >crear ejercicios en el catálogo</Link
                    >.
                </p>
            </section>
            <section
                v-for="(s, i) in form.sessions"
                :key="i"
                class="jf-card space-y-4"
            >
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="mr-auto text-lg font-bold">
                        Sesión {{ i + 1 }}
                    </h2>
                    <button
                        type="button"
                        :disabled="!i"
                        aria-label="Subir sesión"
                        @click="move(form.sessions, i, -1)"
                    >
                        ↑
                    </button>
                    <button
                        type="button"
                        :disabled="i === form.sessions.length - 1"
                        aria-label="Bajar sesión"
                        @click="move(form.sessions, i, 1)"
                    >
                        ↓
                    </button>
                    <button
                        type="button"
                        :disabled="form.sessions.length >= 20"
                        @click="duplicate(s)"
                    >
                        Duplicar sesión
                    </button>
                    <button
                        type="button"
                        :disabled="form.sessions.length === 1"
                        @click="form.sessions.splice(i, 1)"
                    >
                        Quitar sesión
                    </button>
                </div>
                <label
                    ><input v-model="s.archived" type="checkbox" /> Archivar
                    esta sesión</label
                >
                <div class="grid gap-3 sm:grid-cols-3">
                    <label
                        >Nombre de sesión<input
                            v-model="s.name"
                            maxlength="80"
                            required
                    /></label>
                    <label
                        >Duración (min)<input
                            v-model.number="s.minutes"
                            type="number"
                            min="1"
                            max="1440"
                    /></label>
                    <label
                        >Notas de sesión<input
                            v-model="s.notes"
                            maxlength="1000"
                    /></label>
                </div>
                <div
                    v-for="(r, j) in s.rows"
                    :key="j"
                    class="space-y-3 rounded-xl border bg-background p-3"
                >
                    <div class="flex items-center gap-4 text-sm">
                        <strong class="mr-auto">Ejercicio {{ j + 1 }}</strong>
                        <button
                            type="button"
                            :disabled="!j"
                            aria-label="Subir ejercicio"
                            @click="move(s.rows, j, -1)"
                        >
                            ↑
                        </button>
                        <button
                            type="button"
                            :disabled="j === s.rows.length - 1"
                            aria-label="Bajar ejercicio"
                            @click="move(s.rows, j, 1)"
                        >
                            ↓
                        </button>
                        <button type="button" @click="s.rows.splice(j, 1)">
                            Quitar
                        </button>
                    </div>
                    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                        <label class="col-span-2"
                            >Ejercicio<select
                                v-model="r.exercise"
                                required
                                @change="change(r)"
                            >
                                <option disabled :value="null">
                                    Selecciona un ejercicio
                                </option>
                                <option
                                    v-if="r.exercise && !item(r)"
                                    disabled
                                    :value="r.exercise"
                                >
                                    {{ r.label }} (archivado)
                                </option>
                                <option
                                    v-for="x in catalog"
                                    :key="x.id"
                                    :value="x.id"
                                >
                                    {{ x.name }}
                                </option>
                            </select></label
                        >
                        <label class="col-span-2"
                            >Variante<select v-model="r.variant">
                                <option :value="null">Original</option>
                                <option
                                    v-for="v in item(r)?.variants"
                                    :key="v.id"
                                    :value="v.id"
                                >
                                    {{ v.name }}
                                </option>
                            </select></label
                        >
                        <label
                            >Series<input
                                v-model.number="r.sets"
                                required
                                type="number"
                                min="1"
                                max="30"
                        /></label>
                        <template v-if="item(r)?.tracking_mode.includes('reps')"
                            ><label
                                >Reps mín.<input
                                    v-model.number="r.min"
                                    @change="!r.min && (r.max = null)"
                                    type="number"
                                    min="1"
                                    max="9999" /></label
                            ><label
                                >Reps máx.<input
                                    v-model.number="r.max"
                                    type="number"
                                    :min="r.min || 1"
                                    max="9999"
                                    :disabled="!r.min" /></label
                        ></template>
                        <template
                            v-if="item(r)?.tracking_mode.includes('weight')"
                            ><label
                                >Peso<input
                                    v-model.number="r.weight"
                                    type="number"
                                    min="0"
                                    step="0.001" /></label
                            ><label
                                >Unidad<select v-model="r.unit">
                                    <option>kg</option>
                                    <option>lb</option>
                                </select></label
                            ></template
                        >
                        <label
                            v-if="item(r)?.tracking_mode.includes('duration')"
                            >Tiempo (s)<input
                                v-model.number="r.seconds"
                                type="number"
                                min="1"
                        /></label>
                        <template
                            v-if="item(r)?.tracking_mode.includes('distance')"
                            ><label
                                >Distancia<input
                                    v-model.number="r.distance"
                                    type="number"
                                    min="0.001"
                                    step="0.001" /></label
                            ><label
                                >Unidad<select v-model="r.distance_unit">
                                    <option>km</option>
                                    <option>mi</option>
                                </select></label
                            ></template
                        >
                        <label
                            >Descanso (s)<input
                                v-model.number="r.rest"
                                type="number"
                                min="0"
                        /></label>
                        <label class="col-span-2"
                            >Notas<input v-model="r.notes" maxlength="500"
                        /></label>
                        <label class="self-center"
                            ><input v-model="r.optional" type="checkbox" />
                            Opcional</label
                        >
                    </div>
                </div>
                <button
                    type="button"
                    class="chip"
                    :disabled="!catalog.length || s.rows.length >= 40"
                    @click="add(s)"
                >
                    + Añadir ejercicio
                </button>
            </section>
            <button
                type="button"
                class="chip"
                :disabled="form.sessions.length >= 20"
                @click="
                    form.sessions.push(
                        session('Sesión ' + (form.sessions.length + 1)),
                    )
                "
            >
                + Añadir sesión
            </button>
            <p v-if="current" class="text-sm">
                Al guardar se creará otra versión. Las anteriores se
                conservarán.
            </p>
            <p
                v-for="msg in form.errors"
                :key="msg"
                role="alert"
                class="text-destructive"
            >
                {{ msg }}
            </p>
            <div class="flex flex-wrap gap-4">
                <button class="jf-action" :disabled="form.processing">
                    Guardar rutina</button
                ><button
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
    opacity: 0.4;
    cursor: default;
}
label {
    display: block;
    font-size: 0.875rem;
    min-width: 0;
}
input:not([type='checkbox']),
select {
    display: block;
    width: 100%;
    min-width: 0;
    background: var(--background);
    padding: 0.6rem;
    border: 1px solid var(--border);
    border-radius: 0.6rem;
    margin-top: 0.3rem;
}
.chip {
    border: 1px solid var(--border);
    border-radius: 0.75rem;
    padding: 0.55rem 0.9rem;
    font-size: 0.875rem;
}
.chip:hover,
.chip[aria-pressed='true'] {
    border-color: var(--signal);
}
.chip[aria-pressed='true'] {
    background: var(--lime);
    color: #141613;
}
</style>
