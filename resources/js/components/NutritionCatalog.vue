<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { addFood, archiveFood, editFood } from '@/routes/nutrition';
import {
    bases,
    formatAmount,
    nutrientNames,
    nutrients,
    units,
} from '@/types/nutrition';
import type { Basis, Food } from '@/types/nutrition';

defineProps<{ foods: Food[] }>();
const editing = ref<number | null>(null);
const form = useForm({
    name: '',
    basis: '100g' as Basis,
    calories: '',
    protein: '',
    carbs: '',
    fat: '',
});
const feedback = ref('');
function change(food?: Food) {
    editing.value = food?.id ?? null;
    form.reset();
    form.clearErrors();
    if (food) {
        form.name = food.name;
        form.basis = food.basis;
        for (const key of nutrients) form[key] = String(food.nutrients[key]);
    }
}
function save() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            change();
            feedback.value = 'Alimento guardado.';
        },
    };
    feedback.value = '';
    if (editing.value) form.put(editFood.url(editing.value), options);
    else form.post(addFood.url(), options);
}
function toggle(food: Food) {
    router.patch(
        archiveFood.url(food.id),
        { archived: !food.archived },
        {
            preserveScroll: true,
            onSuccess: () => {
                if (editing.value === food.id) change();
                feedback.value = food.archived
                    ? 'Alimento disponible.'
                    : 'Alimento archivado.';
            },
        },
    );
}
</script>

<template>
    <details class="jf-card space-y-4" :open="!foods.length || undefined">
        <summary class="cursor-pointer text-xl font-bold">
            Mi catálogo de alimentos
        </summary>
        <form class="space-y-3 pt-2" @submit.prevent="save">
            <h3 class="font-semibold">
                {{ editing ? 'Editar alimento' : 'Nuevo alimento' }}
            </h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="space-y-1"
                    ><span class="block">Nombre del alimento</span>
                    <input
                        v-model.trim="form.name"
                        required
                        maxlength="120"
                        class="w-full rounded-lg border bg-background p-2"
                    />
                </label>
                <label class="space-y-1"
                    ><span class="block">Base de la etiqueta</span>
                    <select
                        v-model="form.basis"
                        class="w-full rounded-lg border bg-background p-2"
                    >
                        <option
                            v-for="(label, key) in bases"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select>
                </label>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <label
                    v-for="key in nutrients"
                    :key="key"
                    class="min-w-0 space-y-1"
                >
                    <span class="block"
                        >{{ nutrientNames[key] }} ({{ units[key] }})</span
                    >
                    <input
                        v-model="form[key]"
                        required
                        inputmode="decimal"
                        class="w-full rounded-lg border bg-background p-2"
                    />
                </label>
            </div>
            <ul
                v-if="form.hasErrors"
                role="alert"
                class="text-sm text-destructive"
            >
                <li v-for="(message, key) in form.errors" :key="key">
                    {{ message }}
                </li>
            </ul>
            <div class="flex flex-wrap gap-3">
                <button class="jf-action" :disabled="form.processing">
                    Guardar alimento
                </button>
                <button
                    v-if="editing"
                    type="button"
                    class="jf-link"
                    @click="change()"
                >
                    Cancelar edición de alimento
                </button>
            </div>
        </form>
        <p v-if="feedback" role="status" class="text-sm">{{ feedback }}</p>
        <ul v-if="foods.length" class="divide-y">
            <li
                v-for="food in foods"
                :key="food.id"
                class="flex flex-wrap items-center justify-between gap-3 py-3"
            >
                <div class="min-w-0 wrap-anywhere">
                    <strong>{{ food.name }}</strong>
                    <p class="text-sm text-muted-foreground">
                        {{ formatAmount(food.nutrients.calories) }} kcal ·
                        {{ bases[food.basis]
                        }}{{ food.archived ? ' · Archivado' : '' }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button type="button" class="jf-link" @click="change(food)">
                        Editar alimento
                    </button>
                    <button type="button" class="jf-link" @click="toggle(food)">
                        {{
                            food.archived
                                ? 'Restaurar alimento'
                                : 'Archivar alimento'
                        }}
                    </button>
                </div>
            </li>
        </ul>
    </details>
</template>
