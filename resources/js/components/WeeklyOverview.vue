<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted } from 'vue';
const today = ref(new Date());
let timer: ReturnType<typeof setInterval>;
onMounted(() => {
    timer = setInterval(() => {
        today.value = new Date();
    }, 60000);
});
onUnmounted(() => clearInterval(timer));
const week = computed(() =>
    ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'].map((label, i) => {
        const date = new Date(today.value);
        date.setDate(date.getDate() - ((date.getDay() + 6) % 7) + i);
        return {
            label,
            num: date.getDate(),
            active: date.toDateString() === today.value.toDateString(),
            full: date.toLocaleDateString('es-CL', { dateStyle: 'full' }),
        };
    }),
);
</script>
<template>
    <section
        aria-label="Esta semana"
        class="grid grid-cols-7 rounded-2xl border bg-card p-1 sm:p-3"
    >
        <div
            v-for="d in week"
            :key="d.label"
            :aria-current="d.active ? 'date' : undefined"
            :title="d.full"
            class="flex flex-col items-center gap-1 rounded-lg py-3"
            :class="d.active ? 'bg-[var(--lime)] text-black' : ''"
        >
            <span
                class="text-[10px] font-bold tracking-wider uppercase sm:text-xs"
                >{{ d.label }}</span
            ><b class="text-xl sm:text-2xl">{{ d.num }}</b>
        </div>
    </section>
</template>
