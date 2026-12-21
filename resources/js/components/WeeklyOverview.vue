<script setup lang="ts">
defineProps<{
    days: { label: string; num: number; active: boolean; full: string }[];
}>();
</script>
<template>
    <section
        aria-label="Esta semana"
        class="grid grid-cols-7 rounded-2xl border bg-card p-1 sm:p-3"
    >
        <div
            v-for="d in days"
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
