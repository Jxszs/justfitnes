<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { Check, Dumbbell, UserRound } from '@lucide/vue';
import { computed } from 'vue';
import { edit, update } from '@/routes/sports';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Perfil deportivo', href: edit() }] },
});
type Profile = {
    display_name: string | null;
    birth_year: number | null;
    sex: string | null;
    height_cm: number | null;
    bio: string | null;
};
type Preferences = {
    timezone: string;
    week_starts_on: number;
    preferred_weight_unit: string;
    preferred_body_weight_unit: string;
    preferred_distance_unit: string;
    show_seconds: boolean;
};
const props = defineProps<{
    profile: Profile | null;
    preferences: Preferences | null;
    zones: string[];
    year: number;
}>();
const page = usePage();
const localZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
const form = useForm({
    display_name: props.profile?.display_name ?? '',
    birth_year: props.profile?.birth_year ?? '',
    sex: props.profile?.sex ?? '',
    height_cm: props.profile?.height_cm ?? '',
    bio: props.profile?.bio ?? '',
    timezone:
        props.preferences?.timezone ??
        (props.zones.includes(localZone) ? localZone : 'UTC'),
    week_starts_on: props.preferences?.week_starts_on ?? 1,
    preferred_weight_unit: props.preferences?.preferred_weight_unit ?? 'kg',
    preferred_body_weight_unit:
        props.preferences?.preferred_body_weight_unit ?? 'kg',
    preferred_distance_unit: props.preferences?.preferred_distance_unit ?? 'km',
    show_seconds: props.preferences?.show_seconds ?? true,
});
const units = [
    {
        key: 'preferred_weight_unit',
        label: 'Carga de ejercicios',
        choices: ['kg', 'lb'],
    },
    {
        key: 'preferred_body_weight_unit',
        label: 'Peso corporal',
        choices: ['kg', 'lb'],
    },
    {
        key: 'preferred_distance_unit',
        label: 'Distancia',
        choices: ['km', 'mi'],
    },
] as const;
const days = [
    'Lunes',
    'Martes',
    'Miércoles',
    'Jueves',
    'Viernes',
    'Sábado',
    'Domingo',
];
const visibleName = computed(
    () => form.display_name.trim() || page.props.auth.user.name,
);
function save() {
    form.put(update.url(), {
        preserveScroll: true,
        onError: () =>
            document.getElementById(Object.keys(form.errors)[0])?.focus(),
    });
}
</script>
<template>
    <Head title="Perfil deportivo" />
    <form class="space-y-6" @submit.prevent="save">
        <div class="flex items-center gap-3">
            <span
                class="grid size-12 shrink-0 place-items-center rounded-full bg-[var(--lime)] text-xl font-black text-black"
                >{{ visibleName[0]?.toUpperCase() }}</span
            >
            <div class="min-w-0">
                <p
                    class="text-xs font-bold tracking-widest text-muted-foreground uppercase"
                >
                    Perfil deportivo
                </p>
                <h1 class="truncate text-xl font-bold">{{ visibleName }}</h1>
            </div>
        </div>
        <section class="space-y-4 rounded-xl border bg-card p-4 sm:p-6">
            <h2 class="flex items-center gap-2 font-bold">
                <UserRound class="size-5 text-[var(--signal)]" />Datos
                personales
            </h2>
            <p class="text-sm text-muted-foreground">
                Todos estos datos son opcionales. El nombre visible se usará en
                tu saludo.
            </p>
            <div>
                <Label for="display_name">Nombre visible</Label
                ><Input
                    id="display_name"
                    v-model="form.display_name"
                    maxlength="100"
                    :placeholder="page.props.auth.user.name"
                /><InputError :message="form.errors.display_name" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <Label for="birth_year">Año de nacimiento</Label
                    ><Input
                        id="birth_year"
                        v-model.number="form.birth_year"
                        type="number"
                        min="1900"
                        :max="year"
                        placeholder="AAAA"
                    /><InputError :message="form.errors.birth_year" />
                </div>
                <div>
                    <Label for="height_cm">Estatura (cm)</Label
                    ><Input
                        id="height_cm"
                        v-model.number="form.height_cm"
                        type="number"
                        inputmode="decimal"
                        min="0.01"
                        step="0.01"
                        max="999.99"
                        placeholder="175"
                    /><InputError :message="form.errors.height_cm" />
                </div>
            </div>
            <div>
                <Label for="sex">Sexo</Label
                ><select id="sex" v-model="form.sex">
                    <option value="">Prefiero no indicar</option>
                    <option value="female">Femenino</option>
                    <option value="male">Masculino</option>
                    <option value="other">Otro</option></select
                ><InputError :message="form.errors.sex" />
            </div>
            <div>
                <Label for="bio">Sobre mí</Label
                ><textarea
                    id="bio"
                    v-model="form.bio"
                    rows="3"
                    maxlength="500"
                    placeholder="¿Qué te gusta entrenar?"
                />
                <div class="text-right text-xs text-muted-foreground">
                    {{ form.bio.length }} / 500
                </div>
                <InputError :message="form.errors.bio" />
            </div>
        </section>
        <section class="space-y-5 rounded-xl border bg-card p-4 sm:p-6">
            <h2 class="flex items-center gap-2 font-bold">
                <Dumbbell class="size-5 text-[var(--signal)]" />Preferencias de
                entrenamiento
            </h2>
            <div>
                <Label for="timezone">Zona horaria</Label
                ><select id="timezone" v-model="form.timezone">
                    <option v-for="zone in zones" :key="zone" :value="zone">
                        {{ zone.replaceAll('_', ' ') }}
                    </option></select
                ><InputError :message="form.errors.timezone" />
            </div>
            <div>
                <Label for="week_starts_on">Primer día de la semana</Label
                ><select id="week_starts_on" v-model="form.week_starts_on">
                    <option v-for="(day, i) in days" :key="day" :value="i + 1">
                        {{ day }}
                    </option></select
                ><InputError :message="form.errors.week_starts_on" />
            </div>
            <p class="border-t pt-4 text-sm text-muted-foreground">
                Estas unidades se usarán al registrar entrenamientos y medidas.
                Cambiarlas no altera los valores originales.
            </p>
            <fieldset v-for="unit in units" :key="unit.key">
                <legend class="mb-2 text-sm font-semibold">
                    {{ unit.label }}
                </legend>
                <div class="grid grid-cols-2 gap-2">
                    <label
                        v-for="choice in unit.choices"
                        :key="choice"
                        class="flex min-h-11 cursor-pointer items-center justify-center rounded-lg border text-sm font-bold has-focus-visible:ring-2 has-focus-visible:ring-ring"
                        :class="
                            form[unit.key] === choice
                                ? 'bg-[var(--lime)] text-black'
                                : 'bg-background'
                        "
                        ><input
                            v-model="form[unit.key]"
                            class="sr-only"
                            type="radio"
                            :name="unit.key"
                            :value="choice"
                        />{{ choice }}</label
                    >
                </div>
                <InputError :message="form.errors[unit.key]" />
            </fieldset>
            <label
                class="flex min-h-11 items-center justify-between gap-2 text-sm font-semibold"
                >Mostrar segundos en las duraciones<input
                    v-model="form.show_seconds"
                    type="checkbox"
                    class="size-5 accent-[var(--lime)]"
            /></label>
            <InputError :message="form.errors.show_seconds" />
        </section>
        <div class="flex flex-wrap items-center gap-4">
            <Button
                type="submit"
                class="min-h-11 w-full sm:w-auto"
                :disabled="form.processing"
                >{{
                    form.processing ? 'Guardando…' : 'Guardar cambios'
                }}</Button
            ><span
                v-if="form.recentlySuccessful && !form.isDirty"
                role="status"
                class="flex items-center gap-1 text-sm"
                ><Check class="size-4" />Guardado</span
            >
        </div>
    </form>
</template>
<style scoped>
select,
textarea {
    width: 100%;
    background: var(--background);
    border: 1px solid var(--input);
    border-radius: 8px;
    padding: 10px;
    font-size: 1rem;
    color: var(--foreground);
}
select,
textarea,
:deep(input:not([type='radio'], [type='checkbox'])) {
    margin-top: 8px;
    min-height: 44px;
}
</style>
