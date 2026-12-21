<script setup lang="ts">
import { computed } from 'vue';
const props = defineProps<{
    focus: string;
    today: string;
    first: number;
    start: string;
    end: string;
    markers: {
        scheduled_date: string;
        session_kind: string;
        week_kind: string;
    }[];
}>();
defineEmits<{ pick: [date: string] }>();
const month = computed(
    () => new Date(props.focus.slice(0, 7) + '-01T12:00:00Z'),
);
function day(n: number, offset = 0) {
    const d = new Date(month.value);
    d.setUTCMonth(d.getUTCMonth() + offset, n);
    return d.toISOString().slice(0, 10);
}
const names = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
const cells = computed(() =>
    Array.from({ length: Number(day(0, 1).slice(-2)) }, (_, i) => {
        const date = day(i + 1);
        const sessions = props.markers.filter((m) => m.scheduled_date === date);
        return {
            date,
            count: sessions.length,
            adapted: sessions[0]?.week_kind === 'adapted',
            extra: sessions.some((s) => s.session_kind === 'extra'),
        };
    }),
);
</script>
<template>
    <details class="jf-card">
        <summary class="cursor-pointer font-semibold">
            Vista mensual ·
            {{
                month.toLocaleDateString('es-CL', {
                    month: 'long',
                    year: 'numeric',
                    timeZone: 'UTC',
                })
            }}
        </summary>
        <div class="mx-auto mt-4 max-w-xl space-y-3 text-sm">
            <div class="flex justify-between">
                <button @click="$emit('pick', day(1, -1))">
                    ← Mes anterior</button
                ><button @click="$emit('pick', day(1, 1))">
                    Mes siguiente →
                </button>
            </div>
            <div class="grid grid-cols-7 gap-1 text-center">
                <span
                    v-for="n in 7"
                    :key="n"
                    class="text-xs text-muted-foreground"
                    >{{ names[(n + first - 2) % 7] }}</span
                >
                <span
                    v-for="n in (month.getUTCDay() - first + 7) % 7"
                    :key="'pad' + n"
                ></span>
                <button
                    v-for="(cell, i) in cells"
                    :key="cell.date"
                    class="flex min-h-11 flex-col items-center justify-center rounded-lg hover:bg-muted"
                    :class="[
                        cell.date >= start && cell.date <= end
                            ? 'bg-muted'
                            : '',
                        cell.date === today
                            ? 'ring-2 ring-[var(--signal)]'
                            : '',
                    ]"
                    :aria-label="
                        cell.date +
                        ' · ' +
                        cell.count +
                        (cell.count === 1 ? ' sesión' : ' sesiones')
                    "
                    @click="$emit('pick', cell.date)"
                >
                    {{ i + 1 }}{{ cell.extra ? '+' : '' }}
                    <span
                        class="h-1.5 rounded-full"
                        :style="{ width: cell.count * 5 + 'px' }"
                        :class="cell.adapted ? 'bg-blue-500' : 'bg-emerald-500'"
                    ></span>
                </button>
            </div>
            <p class="text-xs text-muted-foreground">
                <span class="text-emerald-600">●</span> Habitual ·
                <span class="text-blue-500">●</span> Adaptada · + Extra. Las
                marcas indican sesiones programadas.
            </p>
        </div>
    </details>
</template>
<style scoped>
button {
    cursor: pointer;
}
</style>
