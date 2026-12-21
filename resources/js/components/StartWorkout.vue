<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { start } from '@/routes/workouts';
import { operationId } from '@/composables/useWorkoutSync';
const props = defineProps<{ slot?: number; status?: string }>();
const settings = usePage().props.calendarSettings;
const form = useForm({
    slot: props.slot ?? null,
    zone:
        settings?.timezone || Intl.DateTimeFormat().resolvedOptions().timeZone,
    operation: operationId(),
});
function launch() {
    form.slot = props.slot ?? null;
    form.post(start.url(), {
        onSuccess: () => {
            form.operation = operationId();
        },
    });
}
</script>
<template>
    <button
        class="cursor-pointer rounded-lg border px-3 py-2 text-sm font-semibold"
        :disabled="form.processing"
        @click="launch"
    >
        {{
            !slot
                ? 'Entrenamiento libre'
                : status === 'in_progress'
                  ? 'Retomar'
                  : status === 'completed' || status === 'partial'
                    ? 'Ver registro'
                    : 'Iniciar entrenamiento'
        }}
    </button>
    <span
        v-for="message in form.errors"
        :key="message"
        role="alert"
        class="text-sm text-destructive"
        >{{ message }}</span
    >
</template>
