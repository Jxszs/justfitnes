<script setup lang="ts">
import MuscleMap from '@/components/MuscleMap.vue';
import AnatomyDictionary from '@/components/AnatomyDictionary.vue';
import type { AnatomyGroup, AnatomyNode, Muscle } from '@/types/muscle';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Plus,
    X,
    ChevronDown,
    SlidersHorizontal,
    Dumbbell,
    ChartNoAxesCombined,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { exercisePerformance } from '@/routes';
import { store, update, archive } from '@/routes/catalog';

type Option = { id: number; name: string; slug: string };
const modes = {
    weight_reps: 'Peso y repeticiones',
    reps: 'Repeticiones',
    duration: 'Tiempo',
    distance_duration: 'Distancia y tiempo',
    weight_duration: 'Peso y tiempo',
};
const types = { strength: 'Fuerza', cardio: 'Cardio', mobility: 'Movilidad' };
type Fields = {
    name: string;
    type: keyof typeof types;
    tracking_mode: keyof typeof modes;
    default_weight_unit: string | null;
    primary: number | null;
    secondary: number[];
    additional_primary: number[];
    stabilizers: number[];
    equipment: number[];
    is_bodyweight: boolean;
    is_unilateral: boolean;
    notes: string | null;
    anatomy: number[];
    variants: string[];
};
type Exercise = Fields & { id: number; is_archived: boolean };
const props = defineProps<{
    items: Exercise[];
    muscles: AnatomyGroup[];
    nodes: AnatomyNode[];
    equipment: Option[];
    unit: string;
}>();
const dictionary = ref<HTMLDialogElement>();
const lookup = computed(
    () => new Map(props.nodes.map((node) => [node.id, node])),
);
function nodeLabel(id: number) {
    const node = lookup.value.get(id);
    if (!node) return '';
    return node.parent_id
        ? lookup.value.get(node.parent_id)?.name + ' · ' + node.name
        : node.name;
}
const selected = ref<number | null>(null);
const filters = ref(false);
const advanced = ref(false);
const query = ref(''),
    muscle = ref(0),
    gear = ref(0),
    archived = ref(false),
    notice = ref('');
const dialog = ref<HTMLDialogElement>(),
    editing = ref<number | null>(null);
const empty = (): Fields => ({
    name: '',
    type: 'strength',
    tracking_mode: 'weight_reps',
    default_weight_unit: props.unit,
    primary: null,
    secondary: [],
    additional_primary: [],
    stabilizers: [],
    equipment: [],
    is_bodyweight: false,
    is_unilateral: false,
    notes: '',
    anatomy: [],
    variants: [],
});
const form = useForm(empty());
const examples = [
    ['Press de banca', 'pecho', 'barra', 'banco'],
    ['Sentadilla', 'cuadriceps', 'barra'],
    ['Peso muerto rumano', 'isquiotibiales', 'barra'],
    ['Remo con mancuerna', 'espalda', 'mancuernas'],
    ['Press militar', 'hombros', 'barra'],
    ['Curl de bíceps', 'biceps', 'mancuernas'],
    ['Extensión de tríceps', 'triceps', 'polea'],
    ['Plancha', 'abdomen', 'peso-corporal'],
];
function example([name, group, ...tools]: string[]) {
    openEditor();
    form.name = name;
    form.primary = props.muscles.find((m) => m.slug === group)?.id ?? null;
    form.equipment = props.equipment
        .filter((e) => tools.includes(e.slug))
        .map((e) => e.id);
    if (name === 'Plancha') {
        form.is_bodyweight = true;
        form.tracking_mode = 'duration';
    }
    if (name === 'Remo con mancuerna') {
        form.is_unilateral = true;
    }
}
function openEditor(item?: Exercise) {
    editing.value = item?.id ?? null;
    advanced.value = false;
    form.clearErrors();
    const values = empty();
    if (item) {
        const { id, is_archived, ...fields } = item;
        editing.value = id;
        archived.value = is_archived;
        Object.assign(values, fields, {
            anatomy: [...item.anatomy],
            variants: [...item.variants],
            secondary: [...item.secondary],
            additional_primary: [...item.additional_primary],
            stabilizers: [...item.stabilizers],
            equipment: [...item.equipment],
            default_weight_unit: item.default_weight_unit ?? props.unit,
        });
    }
    Object.assign(form, values);
    dialog.value?.showModal();
}
function reset() {
    query.value = '';
    gear.value = 0;
    muscle.value = 0;
}
function save() {
    const options = {
        preserveScroll: true,
        onError: () => {
            advanced.value = true;
        },
        onSuccess: () => {
            dialog.value?.close();
            reset();
            archived.value = false;
            notice.value = 'Ejercicio guardado.';
        },
    };
    if (editing.value) {
        form.put(update.url(editing.value), options);
    } else {
        form.post(store.url(), options);
    }
}
function toggle(item: Exercise) {
    router.patch(
        archive.url(item.id),
        { is_archived: !item.is_archived },
        {
            preserveScroll: true,
            onSuccess: () => {
                notice.value = item.is_archived
                    ? 'Ejercicio recuperado.'
                    : 'Ejercicio archivado.';
            },
        },
    );
}
const normalize = (s: string) =>
    s
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
const filtered = computed(() =>
    props.items.filter(
        (x) =>
            x.is_archived === archived.value &&
            (!muscle.value ||
                x.primary === muscle.value ||
                x.additional_primary.includes(muscle.value) ||
                x.stabilizers.includes(muscle.value) ||
                x.secondary.includes(muscle.value)) &&
            (!gear.value || x.equipment.includes(gear.value)) &&
            normalize(
                [x.name, ...x.variants, ...x.anatomy.map(nodeLabel)].join(' '),
            ).includes(normalize(query.value)),
    ),
);
const roleOptions = {
    additional_primary: 'Otros principales',
    secondary: 'Secundarios (opcional)',
    stabilizers: 'Estabilizadores',
} as const;
type RoleKey = keyof typeof roleOptions;
function clearRole(id: number | null) {
    for (const key of Object.keys(roleOptions) as RoleKey[])
        form[key] = form[key].filter((value) => value !== id);
}
function assign(key: RoleKey, id: number) {
    const add = !form[key].includes(id);
    clearRole(id);
    if (add) form[key].push(id);
}
function assigned(item: Fields) {
    return props.muscles.filter(
        (m) =>
            m.id === item.primary ||
            item.additional_primary.includes(m.id) ||
            item.stabilizers.includes(m.id) ||
            item.secondary.includes(m.id),
    );
}
const targets = computed(() => assigned(form).filter((g) => g.source));
watch(targets, (groups) => {
    const valid = form.anatomy.filter((id) =>
        groups.some((g) => g.id === lookup.value.get(id)?.muscle_group_id),
    );
    if (valid.length !== form.anatomy.length) form.anatomy = valid;
});
function groupsFor(item: Fields): Muscle[] {
    return assigned(item).map((m) => ({
        details: item.anatomy
            .filter((id) => lookup.value.get(id)?.muscle_group_id === m.id)
            .map(nodeLabel),
        slug: m.slug,
        name: m.name,
        role:
            m.id === item.primary || item.additional_primary.includes(m.id)
                ? 'primary'
                : item.stabilizers.includes(m.id)
                  ? 'stabilizer'
                  : 'secondary',
    }));
}
function labels(options: Option[], ids: (number | null)[]) {
    return options
        .filter((o) => ids.includes(o.id))
        .map((o) => o.name)
        .join(' · ');
}
</script>
<template>
    <Head title="Ejercicios" />
    <div class="catalog mx-auto w-full max-w-6xl space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <h1 class="jf-title text-3xl sm:text-5xl">Ejercicios</h1>
            <button class="jf-action" @click="openEditor()">
                <Plus class="size-4" />Nuevo ejercicio
            </button>
        </header>
        <div class="flex flex-wrap items-center gap-3">
            <button
                v-for="state in [false, true]"
                :key="String(state)"
                :aria-pressed="state === archived"
                class="pill"
                @click="
                    selected = null;
                    archived = state;
                    notice = '';
                    reset();
                "
            >
                {{ state ? 'Archivados' : 'Mi catálogo' }} ·
                {{ items.filter((i) => i.is_archived === state).length }}
            </button>
            <button
                class="jf-link min-h-10 text-sm"
                @click="dictionary?.showModal()"
            >
                Diccionario anatómico
            </button>
            <dialog
                ref="dictionary"
                aria-labelledby="anatomy-title"
                class="m-auto max-h-[90dvh] w-[94%] max-w-xl rounded-2xl border bg-card text-foreground backdrop:bg-black/65"
            >
                <div
                    class="sticky top-0 z-10 flex items-center justify-between bg-card px-4 py-3"
                >
                    <h2 id="anatomy-title" class="text-xl font-bold">
                        Diccionario anatómico
                    </h2>
                    <button
                        aria-label="Cerrar diccionario"
                        class="p-2"
                        @click="dictionary?.close()"
                    >
                        <X />
                    </button>
                </div>
                <div class="space-y-3 px-4 pb-4">
                    <p class="text-sm text-muted-foreground">
                        Los nombres de gimnasio orientan la búsqueda. Las
                        porciones de un músculo pueden trabajar juntas.
                    </p>
                    <AnatomyDictionary :groups="muscles" :nodes="nodes" />
                </div>
            </dialog>
            <span role="status" class="text-sm">{{ notice }}</span>
        </div>
        <div
            v-if="items.length"
            class="grid grid-cols-[1fr_auto] items-end gap-2"
        >
            <input
                v-model="query"
                type="search"
                aria-label="Buscar"
                placeholder="Ejercicio, variante o región"
            />
            <button
                class="pill flex min-h-11 items-center gap-2"
                :aria-expanded="filters"
                @click="filters = !filters"
            >
                <SlidersHorizontal class="size-4" />Filtros{{
                    muscle || gear
                        ? ' · ' + (Number(!!muscle) + Number(!!gear))
                        : ''
                }}
            </button>
            <div v-if="filters" class="col-span-2 grid gap-2 sm:grid-cols-2">
                <select v-model="muscle" aria-label="Músculo">
                    <option :value="0">Todos los músculos</option>
                    <option v-for="m in muscles" :key="m.id" :value="m.id">
                        {{ m.name }}
                    </option>
                </select>
                <select v-model="gear" aria-label="Equipo">
                    <option :value="0">Todos los equipos</option>
                    <option v-for="e in equipment" :key="e.id" :value="e.id">
                        {{ e.name }}
                    </option>
                </select>
            </div>
            <button
                v-if="muscle || gear"
                class="jf-link"
                @click="
                    gear = 0;
                    muscle = 0;
                "
            >
                Quitar filtros
            </button>
        </div>
        <div
            v-if="filtered.length"
            class="divide-y overflow-hidden rounded-2xl border bg-card"
        >
            <article
                v-for="item in filtered"
                :key="item.id"
                class="min-w-0 text-sm wrap-anywhere"
                :class="{ 'bg-muted/50': selected === item.id }"
            >
                <h2>
                    <button
                        class="flex w-full items-center gap-3 px-4 py-3 text-left"
                        :aria-expanded="selected === item.id"
                        @click="
                            selected = selected === item.id ? null : item.id
                        "
                    >
                        <Dumbbell
                            aria-hidden="true"
                            class="size-5 shrink-0 text-[var(--signal)]"
                        />
                        <span class="flex-1"
                            ><strong class="block text-base">{{
                                item.name
                            }}</strong
                            ><span class="text-xs text-muted-foreground">{{
                                [
                                    labels(muscles, [
                                        item.primary,
                                        ...item.additional_primary,
                                    ]),
                                    labels(equipment, item.equipment),
                                ]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}</span></span
                        >
                        <ChevronDown
                            class="size-4 shrink-0"
                            :class="{ 'rotate-180': selected === item.id }"
                        />
                    </button>
                </h2>
                <div
                    v-if="selected === item.id"
                    class="space-y-2 px-4 pb-3 sm:pl-12"
                >
                    <MuscleMap
                        title="Músculos del ejercicio"
                        :groups="groupsFor(item)"
                    />
                    <p class="text-muted-foreground">
                        {{ types[item.type] }} · {{ modes[item.tracking_mode] }}
                        {{ item.default_weight_unit }}
                        {{ item.is_unilateral ? ' · Unilateral' : '' }}
                        {{ item.is_bodyweight ? ' · Corporal' : '' }}
                    </p>
                    <details
                        v-if="item.variants.length || item.notes"
                        class="space-y-2"
                    >
                        <summary class="cursor-pointer py-2 font-semibold">
                            Variantes y notas
                        </summary>

                        <p v-if="item.variants.length">
                            Variantes · {{ item.variants.join(' · ') }}
                        </p>
                        <p v-if="item.notes" class="whitespace-pre-line">
                            {{ item.notes }}
                        </p>
                    </details>
                    <div
                        class="mt-auto flex flex-wrap items-center gap-4 border-t pt-3 font-semibold"
                    >
                        <Link
                            :href="
                                exercisePerformance({
                                    query: { series: item.id + ':0' },
                                })
                            "
                            class="jf-link"
                            ><ChartNoAxesCombined
                                aria-hidden="true"
                                class="size-4"
                            />
                            Ver progreso</Link
                        >
                        <button v-if="!archived" @click="openEditor(item)">
                            Editar</button
                        ><button @click="toggle(item)">
                            {{ archived ? 'Recuperar' : 'Archivar' }}
                        </button>
                    </div>
                </div>
            </article>
        </div>
        <div v-else-if="items.length || archived" class="jf-card">
            No hay ejercicios en esta vista.
            <button
                v-if="query || muscle || gear"
                class="underline"
                @click="reset"
            >
                Limpiar filtros
            </button>
        </div>
        <details v-if="!archived" :open="!items.length" class="jf-card">
            <summary class="cursor-pointer font-bold">
                <Dumbbell class="mr-2 inline size-5" />Añadir desde un ejemplo
            </summary>
            <p class="my-3 text-sm text-muted-foreground">
                Elige un ejercicio y ajusta sus datos antes de guardarlo en tu
                catálogo.
            </p>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4">
                <button
                    v-for="ex in examples"
                    :key="ex[0]"
                    class="pill rounded-xl! bg-muted px-2! py-3! text-left"
                    @click="example(ex)"
                >
                    + {{ ex[0] }}
                </button>
            </div>
        </details>
        <dialog
            ref="dialog"
            aria-labelledby="editor"
            class="m-auto max-h-[90dvh] w-[94%] max-w-xl rounded-2xl border bg-card text-foreground backdrop:bg-black/65"
        >
            <form class="space-y-4 p-5 text-sm" @submit.prevent="save">
                <header class="flex items-center justify-between">
                    <h2 id="editor" class="text-xl font-bold">
                        {{ editing ? 'Editar ejercicio' : 'Nuevo ejercicio' }}
                    </h2>
                    <button
                        type="button"
                        aria-label="Cerrar"
                        @click="dialog?.close()"
                    >
                        <X />
                    </button>
                </header>
                <label
                    >Nombre<input
                        v-model="form.name"
                        required
                        maxlength="100"
                        autofocus
                /></label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label
                        >Tipo<select v-model="form.type">
                            <option
                                v-for="(label, k) in types"
                                :key="k"
                                :value="k"
                            >
                                {{ label }}
                            </option>
                        </select></label
                    >
                    <label
                        >Registro<select v-model="form.tracking_mode">
                            <option
                                v-for="(label, k) in modes"
                                :key="k"
                                :value="k"
                            >
                                {{ label }}
                            </option>
                        </select></label
                    >
                    <label v-if="form.tracking_mode.includes('weight')"
                        >Unidad<select v-model="form.default_weight_unit">
                            <option>kg</option>
                            <option>lb</option>
                        </select></label
                    >
                    <label
                        >Músculo principal<select
                            v-model="form.primary"
                            required
                            @change="
                                clearRole(
                                    Number(
                                        ($event.target as HTMLSelectElement)
                                            .value,
                                    ),
                                )
                            "
                        >
                            <option :value="null" disabled>Selecciona</option>
                            <option
                                v-for="m in muscles"
                                :key="m.id"
                                :value="m.id"
                            >
                                {{ m.name }}
                            </option>
                        </select></label
                    >
                </div>
                <fieldset>
                    <legend>Equipamiento</legend>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="e in equipment"
                            :key="e.id"
                            type="button"
                            class="pill"
                            :aria-pressed="form.equipment.includes(e.id)"
                            @click="
                                form.equipment = form.equipment.includes(e.id)
                                    ? form.equipment.filter((id) => id !== e.id)
                                    : [...form.equipment, e.id]
                            "
                        >
                            {{ e.name }}
                        </button>
                    </div>
                </fieldset>
                <button
                    type="button"
                    class="flex min-h-11 w-full items-center justify-between border-t font-semibold"
                    :aria-expanded="advanced"
                    @click="advanced = !advanced"
                >
                    Opciones avanzadas
                    <ChevronDown
                        class="size-4"
                        :class="{ 'rotate-180': advanced }"
                    />
                </button>
                <div
                    v-show="advanced"
                    class="space-y-4"
                    @invalid.capture="advanced = true"
                >
                    <details
                        v-if="targets.length"
                        name="muscle-role"
                        :key="editing ?? 'new'"
                        class="rounded-xl border px-3"
                    >
                        <summary class="cursor-pointer py-3 font-semibold">
                            Músculos y subdivisiones · {{ form.anatomy.length }}
                        </summary>
                        <p class="mb-3 text-sm text-muted-foreground">
                            Elige un músculo completo o una o varias partes. Si
                            lo dejas vacío, se conserva el grupo general.
                        </p>
                        <AnatomyDictionary
                            v-model="form.anatomy"
                            class="pb-3"
                            :groups="targets"
                            :nodes="nodes"
                            editable
                        />
                    </details>
                    <MuscleMap
                        v-if="form.primary"
                        title="Vista previa"
                        :groups="groupsFor(form)"
                    />
                    <details
                        name="muscle-role"
                        v-for="(label, key) in roleOptions"
                        :key="key"
                    >
                        <summary class="cursor-pointer py-2 font-semibold">
                            {{ label }} · {{ form[key].length }}
                        </summary>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="m in muscles.filter(
                                    (x) => x.id !== form.primary,
                                )"
                                :key="m.id"
                                type="button"
                                class="pill"
                                :aria-pressed="form[key].includes(m.id)"
                                @click="assign(key, m.id)"
                            >
                                {{ m.name }}
                            </button>
                        </div>
                    </details>
                    <div class="flex gap-4">
                        <label
                            ><input
                                v-model="form.is_unilateral"
                                type="checkbox"
                            />
                            Unilateral</label
                        ><label
                            ><input
                                v-model="form.is_bodyweight"
                                type="checkbox"
                            />
                            Peso corporal</label
                        >
                    </div>
                    <div
                        v-for="(_, i) in form.variants"
                        :key="i"
                        class="flex gap-2"
                    >
                        <input
                            v-model="form.variants[i]"
                            @invalid="advanced = true"
                            :aria-label="'Variante ' + (i + 1)"
                            required
                            maxlength="100"
                            placeholder="Ej. Agarre cerrado"
                        /><button
                            type="button"
                            aria-label="Quitar variante"
                            @click="form.variants.splice(i, 1)"
                        >
                            <X />
                        </button>
                    </div>
                    <button
                        v-if="form.variants.length < 20"
                        type="button"
                        class="font-semibold"
                        @click="form.variants.push('')"
                    >
                        + Añadir variante
                    </button>
                    <label
                        >Notas<textarea v-model="form.notes" maxlength="2000" />
                    </label>
                </div>
                <p
                    v-for="error in form.errors"
                    :key="error"
                    role="alert"
                    class="text-destructive"
                >
                    {{ error }}
                </p>
                <button class="jf-action w-full" :disabled="form.processing">
                    Guardar ejercicio
                </button>
            </form>
        </dialog>
    </div>
</template>
<style scoped>
button {
    cursor: pointer;
}
input:not([type='checkbox']),
textarea,
select {
    display: block;
    width: 100%;
    min-width: 0;
    padding: 0.65rem;
    border: 1px solid var(--border);
    border-radius: 0.6rem;
    background: var(--background);
    margin-top: 0.25rem;
}
.pill {
    border: 1px solid var(--border);
    border-radius: 2rem;
    padding: 0.45rem 0.8rem;
    font-size: 0.875rem;
}
.pill:hover,
.pill[aria-pressed='true'] {
    border-color: var(--signal);
}
.pill[aria-pressed='true'] {
    background: var(--lime);
    color: #141613;
}
legend {
    margin-bottom: 0.5rem;
    font-weight: 600;
}
</style>
