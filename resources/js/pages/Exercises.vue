<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus, X, Dumbbell, ChartNoAxesCombined } from '@lucide/vue';
import { computed, ref } from 'vue';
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
    equipment: number[];
    is_bodyweight: boolean;
    is_unilateral: boolean;
    notes: string | null;
    variants: string[];
};
type Exercise = Fields & { id: number; is_archived: boolean };
const props = defineProps<{
    items: Exercise[];
    muscles: Option[];
    equipment: Option[];
    unit: string;
}>();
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
    equipment: [],
    is_bodyweight: false,
    is_unilateral: false,
    notes: '',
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
    form.clearErrors();
    const values = empty();
    if (item) {
        const { id, is_archived, ...fields } = item;
        editing.value = id;
        archived.value = is_archived;
        Object.assign(values, fields, {
            variants: [...item.variants],
            secondary: [...item.secondary],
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
                x.secondary.includes(muscle.value)) &&
            (!gear.value || x.equipment.includes(gear.value)) &&
            normalize([x.name, ...x.variants].join(' ')).includes(
                normalize(query.value),
            ),
    ),
);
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
                    archived = state;
                    notice = '';
                    reset();
                "
            >
                {{ state ? 'Archivados' : 'Mi catálogo' }} ·
                {{ items.filter((i) => i.is_archived === state).length }}
            </button>
            <span role="status" class="text-sm">{{ notice }}</span>
        </div>
        <div v-if="items.length" class="grid gap-2 md:grid-cols-3">
            <input
                v-model="query"
                type="search"
                aria-label="Buscar"
                placeholder="Buscar ejercicio o variante"
            />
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
        <div v-if="filtered.length" class="grid gap-4 lg:grid-cols-2">
            <article
                v-for="item in filtered"
                :key="item.id"
                class="jf-card flex min-w-0 flex-col gap-2 text-sm wrap-anywhere"
            >
                <p class="font-semibold text-[var(--signal)]">
                    {{ labels(muscles, [item.primary]) }} ·
                    {{ types[item.type] }}
                </p>
                <h2 class="text-2xl font-bold">{{ item.name }}</h2>
                <p>{{ labels(equipment, item.equipment) }}</p>
                <p class="text-muted-foreground">
                    {{ modes[item.tracking_mode] }}
                    {{ item.default_weight_unit }}
                    {{ item.is_unilateral ? ' · Unilateral' : '' }}
                    {{ item.is_bodyweight ? ' · Corporal' : '' }}
                </p>
                <p v-if="item.secondary.length">
                    Secundarios · {{ labels(muscles, item.secondary) }}
                </p>
                <p v-if="item.variants.length">
                    Variantes · {{ item.variants.join(' · ') }}
                </p>
                <p v-if="item.notes" class="whitespace-pre-line">
                    {{ item.notes }}
                </p>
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
                                form.secondary = form.secondary.filter(
                                    (id) => id !== form.primary,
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
                    <legend>Secundarios (opcional)</legend>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="m in muscles.filter(
                                (x) => x.id !== form.primary,
                            )"
                            :key="m.id"
                            type="button"
                            class="pill"
                            :aria-pressed="form.secondary.includes(m.id)"
                            @click="
                                form.secondary = form.secondary.includes(m.id)
                                    ? form.secondary.filter((id) => id !== m.id)
                                    : [...form.secondary, m.id]
                            "
                        >
                            {{ m.name }}
                        </button>
                    </div>
                </fieldset>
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
                <div class="flex gap-4">
                    <label
                        ><input v-model="form.is_unilateral" type="checkbox" />
                        Unilateral</label
                    ><label
                        ><input v-model="form.is_bodyweight" type="checkbox" />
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
