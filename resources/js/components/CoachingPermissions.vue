<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { consent } from '@/routes/coaching';
const page = usePage();
const props = defineProps<{
    id: number;
    current?: {
        view_calendar: boolean | number;
        view_history: boolean | number;
        propose_plans: boolean | number;
    };
}>();
const form = useForm({
    action: props.current ? 'permissions' : 'accept',
    view_calendar: Boolean(props.current?.view_calendar),
    view_history: Boolean(props.current?.view_history),
    propose_plans: Boolean(props.current?.propose_plans),
});
function send(action: string) {
    form.action = action;
    form.patch(consent.url(props.id), { preserveScroll: true });
}
</script>

<template>
    <fieldset class="space-y-2">
        <legend class="font-semibold">Permisos del entrenador</legend>
        <label class="flex items-center gap-2"
            ><input v-model="form.view_calendar" type="checkbox" /> Consultar mi
            calendario</label
        >
        <label class="flex items-center gap-2"
            ><input v-model="form.view_history" type="checkbox" /> Consultar mi
            historial de entrenamiento</label
        >
        <label class="flex items-center gap-2"
            ><input v-model="form.propose_plans" type="checkbox" /> Enviarme
            propuestas</label
        >
        <p class="text-sm text-muted-foreground">
            Para proponer un cambio de fecha también necesita acceso al
            calendario.
        </p>
        <p
            v-if="page.props.errors.permissions"
            class="text-sm text-destructive"
            role="alert"
        >
            {{ page.props.errors.permissions }}
        </p>
        <div class="flex flex-wrap items-center gap-3">
            <button
                type="button"
                class="jf-action"
                :disabled="form.processing"
                @click="send(current ? 'permissions' : 'accept')"
            >
                {{ current ? 'Guardar permisos' : 'Aceptar invitación' }}
            </button>
            <button
                v-if="!current"
                type="button"
                class="jf-link"
                :disabled="form.processing"
                @click="send('decline')"
            >
                Rechazar invitación
            </button>
            <span v-if="form.recentlySuccessful" role="status"
                >Permisos guardados</span
            >
        </div>
    </fieldset>
</template>
