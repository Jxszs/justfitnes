<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import NutritionCatalog from '@/components/NutritionCatalog.vue';
import {
    addEntry,
    addWater,
    editEntry,
    editWater,
    goals,
    index,
    removeEntry,
    removeWater,
} from '@/routes/nutrition';
import {
    formatAmount,
    mealNames,
    nutrientNames,
    nutrients,
    quantityUnits,
    units,
} from '@/types/nutrition';
import type {
    Drink,
    Entry,
    Food,
    Meal,
    Targets,
    Values,
} from '@/types/nutrition';

const props = defineProps<{
    day: string;
    today: string;
    zone: string;
    hasAccountZone: boolean;
    foods: Food[];
    entries: Entry[];
    water: Drink[];
    days: string[];
    totals: Values & { water: number };
    targets: Targets;
    currentTargets: Targets | null;
}>();
const dateInput = ref(props.day);
const entryId = ref<number | null>(null);
const drinkId = ref<number | null>(null);
const entry = useForm({
    food: '' as number | '' | null,
    quantity: '',
    meal: 'breakfast' as Meal,
    day: props.day,
    zone: props.zone,
});
const drink = useForm({
    milliliters: '' as number | '',
    day: props.day,
    zone: props.zone,
});
const goalsForm = useForm({
    calories: '',
    protein: '',
    carbs: '',
    fat: '',
    water: '',
    zone: props.zone,
});
const metrics = [...nutrients, 'water'] as const;
const goalLabel = (key: (typeof metrics)[number]) =>
    key === 'water' ? 'Agua' : nutrientNames[key];
const activeFoods = computed(() =>
    props.foods.filter((food) => !food.archived),
);
const original = computed(() =>
    props.entries.find((item) => item.id === entryId.value),
);
const food = computed(() => props.foods.find((item) => item.id === entry.food));
const basis = computed(() =>
    original.value?.foodId === entry.food
        ? original.value?.basis
        : food.value?.basis,
);
const byMeal = computed(() =>
    Object.entries(mealNames).map(([meal, label]) => ({
        meal,
        label,
        items: props.entries.filter((item) => item.meal === meal),
    })),
);
const prettyDate = (date: string) =>
    new Date(date + 'T12:00:00Z').toLocaleDateString('es-CL', {
        dateStyle: 'medium',
        timeZone: 'UTC',
    });
const linkToDay = (date: string) =>
    index({ query: { date, zone: props.zone } });

function shift(day: string, count: number) {
    const date = new Date(day + 'T12:00:00Z');
    date.setUTCDate(date.getUTCDate() + count);
    return date.toISOString().slice(0, 10);
}
function pickDay() {
    router.get(
        index.url(),
        { date: dateInput.value, zone: props.zone },
        { preserveScroll: true },
    );
}
function changeEntry(item?: Entry) {
    entryId.value = item?.id ?? null;
    entry.clearErrors();
    Object.assign(entry, {
        food: item ? item.foodId : '',
        quantity: item ? String(item.quantity) : '',
        meal: item?.meal ?? entry.meal,
        day: props.day,
        zone: props.zone,
    });
}
function saveEntry() {
    const options = { preserveScroll: true, onSuccess: () => changeEntry() };
    if (entryId.value) entry.put(editEntry.url(entryId.value), options);
    else entry.post(addEntry.url(), options);
}
function changeWater(item?: Drink) {
    drinkId.value = item?.id ?? null;
    drink.clearErrors();
    Object.assign(drink, {
        milliliters: item?.milliliters ?? '',
        day: props.day,
        zone: props.zone,
    });
}
function saveWater() {
    const options = { preserveScroll: true, onSuccess: () => changeWater() };
    if (drinkId.value) drink.put(editWater.url(drinkId.value), options);
    else drink.post(addWater.url(), options);
}
function remove(kind: 'entry' | 'water', id: number) {
    if (
        !window.confirm(
            kind === 'entry'
                ? '¿Eliminar este consumo del diario?'
                : '¿Eliminar este registro de agua?',
        )
    )
        return;
    router.delete(
        kind === 'entry' ? removeEntry.url(id) : removeWater.url(id),
        {
            preserveScroll: true,
            onSuccess: () => {
                if (kind === 'entry' && entryId.value === id) changeEntry();
                if (kind === 'water' && drinkId.value === id) changeWater();
            },
        },
    );
}
watch(
    () => [props.day, props.zone],
    () => {
        dateInput.value = props.day;
        changeEntry();
        changeWater();
    },
);
watch(
    () => props.currentTargets ?? props.targets,
    (targets) => {
        for (const key of metrics)
            goalsForm[key] = targets[key] === null ? '' : String(targets[key]);
        goalsForm.zone = props.zone;
    },
    { immediate: true },
);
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
    <Head title="Nutrición personal" />
    <div class="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-8">
        <header class="space-y-3">
            <h1 class="jf-title text-3xl sm:text-5xl">Nutrición personal</h1>
            <div class="flex flex-wrap gap-3">
                <Link :href="linkToDay(shift(day, -1))" class="chip"
                    >Día anterior</Link
                >
                <Link
                    v-if="day < today"
                    :href="linkToDay(shift(day, 1))"
                    class="chip"
                    >Día siguiente</Link
                >
                <Link
                    v-if="day !== today"
                    :href="linkToDay(today)"
                    class="jf-link"
                    >Hoy</Link
                >
            </div>
            <form
                class="flex flex-wrap items-end gap-2"
                @submit.prevent="pickDay"
            >
                <label class="space-y-1"
                    ><span class="block">Fecha del diario</span>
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
            <p
                v-if="days.length"
                class="flex flex-wrap items-center gap-2 text-sm"
            >
                <span class="font-semibold">Días con registro</span>
                <Link
                    v-for="date in days"
                    :key="date"
                    :href="linkToDay(date)"
                    :aria-current="date === day ? 'date' : undefined"
                    class="chip"
                    >{{ prettyDate(date) }}</Link
                >
            </p>
        </header>
        <section class="jf-card space-y-3">
            <h2 class="text-xl font-bold">Resumen del {{ prettyDate(day) }}</h2>
            <dl
                class="grid grid-cols-2 gap-3 sm:grid-cols-5"
                aria-live="polite"
            >
                <div
                    v-for="key in metrics"
                    :key="key"
                    class="min-w-0 rounded-lg bg-muted p-3"
                >
                    <dt class="text-sm font-medium">{{ goalLabel(key) }}</dt>
                    <dd class="font-bold wrap-anywhere">
                        {{ formatAmount(totals[key]) }} {{ units[key] }}
                    </dd>
                    <dd
                        v-if="targets[key] !== null"
                        class="text-xs wrap-anywhere text-muted-foreground"
                    >
                        Meta {{ formatAmount(targets[key]) }} {{ units[key] }}
                    </dd>
                </div>
            </dl>
        </section>
        <section class="jf-card space-y-4">
            <h2 class="text-xl font-bold">Consumos</h2>
            <p
                v-if="!activeFoods.length && !entryId"
                class="text-sm text-muted-foreground"
            >
                Guarda un alimento en tu catálogo para registrar un consumo.
            </p>
            <form v-else class="space-y-3" @submit.prevent="saveEntry">
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="min-w-0 space-y-1"
                        ><span class="block">Alimento consumido</span>
                        <select
                            v-model="entry.food"
                            required
                            class="w-full rounded-lg border bg-background p-2"
                        >
                            <option value="" disabled>Elige un alimento</option>
                            <option
                                v-if="
                                    original &&
                                    !activeFoods.some(
                                        (item) => item.id === original?.foodId,
                                    )
                                "
                                :value="original.foodId"
                            >
                                {{ original.name }} · Registro guardado
                            </option>
                            <option
                                v-for="item in activeFoods"
                                :key="item.id"
                                :value="item.id"
                            >
                                {{ item.name }}
                            </option>
                        </select>
                    </label>
                    <label class="min-w-0 space-y-1"
                        ><span class="block"
                            >Cantidad consumida{{
                                basis ? ' (' + quantityUnits[basis] + ')' : ''
                            }}</span
                        >
                        <input
                            v-model="entry.quantity"
                            required
                            inputmode="decimal"
                            class="w-full rounded-lg border bg-background p-2"
                        />
                    </label>
                    <label class="space-y-1"
                        ><span class="block">Comida</span>
                        <select
                            v-model="entry.meal"
                            class="w-full rounded-lg border bg-background p-2"
                        >
                            <option
                                v-for="(label, key) in mealNames"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </label>
                </div>
                <label v-if="entryId" class="block space-y-1">
                    <span class="block">Fecha del consumo</span>
                    <input
                        v-model="entry.day"
                        type="date"
                        :max="today"
                        required
                        class="rounded-lg border bg-background p-2"
                    />
                </label>
                <ul
                    v-if="entry.hasErrors"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    <li v-for="(message, key) in entry.errors" :key="key">
                        {{ message }}
                    </li>
                </ul>
                <div class="flex flex-wrap gap-3">
                    <button class="jf-action" :disabled="entry.processing">
                        {{ entryId ? 'Guardar consumo' : 'Registrar consumo' }}
                    </button>
                    <button
                        v-if="entryId"
                        type="button"
                        class="jf-link"
                        @click="changeEntry()"
                    >
                        Cancelar edición de consumo
                    </button>
                </div>
            </form>
            <div
                v-for="group in byMeal.filter((item) => item.items.length)"
                :key="group.meal"
                class="space-y-2 border-t pt-3"
            >
                <h3 class="font-semibold">{{ group.label }}</h3>
                <ul class="space-y-3">
                    <li
                        v-for="item in group.items"
                        :key="item.id"
                        class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted p-3"
                    >
                        <div class="min-w-0 wrap-anywhere">
                            <strong
                                >{{ item.name }} ·
                                {{ formatAmount(item.quantity) }}
                                {{ quantityUnits[item.basis] }}</strong
                            >
                            <p class="text-sm text-muted-foreground">
                                {{ formatAmount(item.nutrients.calories) }} kcal
                                · {{ formatAmount(item.nutrients.protein) }} g
                                proteína ·
                                {{ formatAmount(item.nutrients.carbs) }} g
                                carbohidratos ·
                                {{ formatAmount(item.nutrients.fat) }} g grasas
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-3 text-sm">
                            <button
                                type="button"
                                class="jf-link"
                                @click="changeEntry(item)"
                            >
                                Editar consumo
                            </button>
                            <button
                                type="button"
                                class="jf-link"
                                @click="remove('entry', item.id)"
                            >
                                Eliminar consumo
                            </button>
                        </div>
                    </li>
                </ul>
            </div>
        </section>
        <section class="jf-card space-y-3">
            <h2 class="text-xl font-bold">Agua</h2>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="saveWater"
            >
                <label class="min-w-0 space-y-1"
                    ><span class="block">Agua consumida (ml)</span>
                    <input
                        v-model="drink.milliliters"
                        type="number"
                        min="1"
                        max="10000"
                        step="1"
                        required
                        class="w-full rounded-lg border bg-background p-2"
                    />
                </label>
                <label v-if="drinkId" class="min-w-0 space-y-1">
                    <span class="block">Fecha del registro de agua</span>
                    <input
                        v-model="drink.day"
                        type="date"
                        :max="today"
                        required
                        class="rounded-lg border bg-background p-2"
                    />
                </label>
                <button class="jf-action" :disabled="drink.processing">
                    {{ drinkId ? 'Guardar agua' : 'Registrar agua' }}
                </button>
                <button
                    v-if="drinkId"
                    type="button"
                    class="jf-link"
                    @click="changeWater()"
                >
                    Cancelar edición de agua
                </button>
            </form>
            <p
                v-if="drink.errors.milliliters || drink.errors.day"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ drink.errors.milliliters || drink.errors.day }}
            </p>
            <ul v-if="water.length" class="divide-y">
                <li
                    v-for="item in water"
                    :key="item.id"
                    class="flex flex-wrap items-center justify-between gap-3 py-2"
                >
                    <strong>{{ formatAmount(item.milliliters) }} ml</strong>
                    <div class="flex flex-wrap gap-3 text-sm">
                        <button
                            type="button"
                            class="jf-link"
                            @click="changeWater(item)"
                        >
                            Editar agua
                        </button>
                        <button
                            type="button"
                            class="jf-link"
                            @click="remove('water', item.id)"
                        >
                            Eliminar agua
                        </button>
                    </div>
                </li>
            </ul>
        </section>
        <NutritionCatalog :foods="foods" />
        <details class="jf-card space-y-3">
            <summary class="cursor-pointer text-xl font-bold">
                Mis metas diarias
            </summary>
            <p class="text-sm text-muted-foreground">
                Se aplican desde hoy. Deja un campo vacío si prefieres llevar el
                registro sin esa meta.
            </p>
            <form
                class="space-y-3"
                @submit.prevent="
                    goalsForm.put(goals.url(), { preserveScroll: true })
                "
            >
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <label
                        v-for="key in metrics"
                        :key="key"
                        class="min-w-0 space-y-1"
                    >
                        <span class="block"
                            >Meta de
                            {{ goalLabel(key).toLocaleLowerCase('es-CL') }} ({{
                                units[key]
                            }})</span
                        >
                        <input
                            v-model="goalsForm[key]"
                            :inputmode="key === 'water' ? 'numeric' : 'decimal'"
                            class="w-full rounded-lg border bg-background p-2"
                        />
                    </label>
                </div>
                <ul
                    v-if="goalsForm.hasErrors"
                    role="alert"
                    class="text-sm text-destructive"
                >
                    <li v-for="(message, key) in goalsForm.errors" :key="key">
                        {{ message }}
                    </li>
                </ul>
                <button class="jf-action" :disabled="goalsForm.processing">
                    Guardar metas
                </button>
                <p v-if="goalsForm.recentlySuccessful" role="status">
                    Metas guardadas.
                </p>
            </form>
        </details>
    </div>
</template>
