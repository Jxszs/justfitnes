<script setup lang="ts">
import { computed, ref, watch, nextTick } from 'vue';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
const props = defineProps<{
    focus: string;

    activity: Record<string, { sessions: number; sets: number }>;
}>();
const emit = defineEmits<{ pick: [date: string] }>();
const months = [
    'ene',
    'feb',
    'mar',
    'abr',
    'may',
    'jun',
    'jul',
    'ago',
    'sept',
    'oct',
    'nov',
    'dic',
];
const year = computed(() => Number(props.focus.slice(0, 4)));
const grid = ref<HTMLElement>();
const hover = ref('');
const selected = ref(props.focus);
const dateLabel = new Intl.DateTimeFormat('es-CL', {
    dateStyle: 'full',
    timeZone: 'UTC',
});
const colors = ['#303030', '#482575', '#7040ba', '#9656f3', '#c49bff'];
const days = computed(() => {
    const start = new Date(year.value + '-01-01T00:00:00Z');
    const offset = (start.getUTCDay() + 6) % 7;
    const count = (Date.UTC(year.value + 1, 0, 1) - start.getTime()) / 86400000;
    return Array.from({ length: count }, (_, i) => {
        const date = new Date(start.getTime() + i * 86400000);
        const iso = date.toISOString().slice(0, 10);
        const log = props.activity[iso];
        const level = !log
            ? 0
            : log.sets < 5
              ? 1
              : log.sets < 10
                ? 2
                : log.sets < 15
                  ? 3
                  : 4;
        const label =
            dateLabel.format(date) +
            ' · ' +
            (log
                ? log.sessions +
                  (log.sessions === 1 ? ' sesión' : ' sesiones') +
                  ' · ' +
                  log.sets +
                  (log.sets === 1 ? ' serie de trabajo' : ' series de trabajo')
                : 'Sin asistencia registrada');
        return {
            iso,
            label,
            level,
            column: Math.floor((i + offset) / 7) + 1,
            row: ((i + offset) % 7) + 1,
        };
    });
});
const columns = computed(
    () =>
        '32px repeat(' +
        days.value[days.value.length - 1].column +
        ',minmax(0,1fr))',
);
const monthStarts = computed(() =>
    days.value.filter((d) => d.iso.endsWith('-01')),
);
const description = computed(
    () => days.value.find((d) => d.iso === (hover.value || props.focus))?.label,
);
watch(
    () => props.focus,
    async (date) => {
        selected.value = date;
        hover.value = '';
        await nextTick();
        const el = grid.value;
        const day = el?.querySelector<HTMLElement>('button[tabindex="0"]');
        if (el && day) el.scrollLeft = day.offsetLeft - el.clientWidth / 2;
    },
    { immediate: true },
);
function navigate(event: KeyboardEvent, i: number) {
    const delta: Record<string, number> = {
        ArrowLeft: -7,
        ArrowRight: 7,
        ArrowUp: -1,
        ArrowDown: 1,
    };
    const step = delta[event.key];
    if (!step) return;
    event.preventDefault();
    const next = days.value[i + step];
    if (!next) return;
    selected.value = next.iso;
    grid.value?.querySelectorAll('button')[i + step]?.focus();
}
</script>
<template>
    <section
        class="min-w-0 rounded-2xl bg-[#181818] p-4 text-white sm:p-6"
        aria-label="Actividad anual"
    >
        <header class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold">
                Actividad · {{ Object.keys(activity).length }}
                {{ Object.keys(activity).length === 1 ? 'día' : 'días' }}
            </h2>
            <div class="flex items-center gap-2">
                <button
                    aria-label="Año anterior"
                    class="p-2"
                    @click="emit('pick', year - 1 + '-01-01')"
                >
                    <ChevronLeft class="size-4" />
                </button>
                <strong class="tabular-nums">{{ year }}</strong>
                <button
                    aria-label="Año siguiente"
                    class="p-2"
                    @click="emit('pick', year + 1 + '-01-01')"
                >
                    <ChevronRight class="size-4" />
                </button>
            </div>
        </header>
        <div
            ref="grid"
            class="relative [scroll-padding-left:32px] [scrollbar-width:none] overflow-x-auto pb-2"
        >
            <div class="min-w-[810px]">
                <div
                    class="grid grid-flow-col grid-rows-7"
                    :style="{ gridTemplateColumns: columns }"
                    @mouseleave="hover = ''"
                >
                    <span
                        v-for="(day, index) in [
                            'Lun',
                            'Mar',
                            'Mié',
                            'Jue',
                            'Vie',
                            'Sáb',
                            'Dom',
                        ]"
                        :key="day"
                        :style="{ gridColumn: 1, gridRow: index + 1 }"
                        class="sticky left-0 z-10 flex items-center bg-[#181818] text-[11px] leading-none text-zinc-400"
                        >{{ day }}</span
                    >
                    <button
                        v-for="(d, i) in days"
                        :key="d.iso"
                        :style="{ gridRow: d.row, gridColumn: d.column + 1 }"
                        class="grid aspect-square min-h-0! w-full min-w-0 cursor-pointer place-items-center rounded-full hover:bg-white/30"
                        :aria-label="d.label"
                        :aria-pressed="focus === d.iso"
                        :tabindex="selected === d.iso ? 0 : -1"
                        @focus="hover = d.iso"
                        @blur="hover = ''"
                        @mouseenter="hover = d.iso"
                        @keydown="navigate($event, i)"
                        @click="emit('pick', d.iso)"
                    >
                        <span
                            class="aspect-square w-[67%] rounded-full"
                            :class="{ 'ring-1 ring-white': focus === d.iso }"
                            :style="{ backgroundColor: colors[d.level] }"
                        ></span>
                    </button>
                </div>
                <div
                    :style="{ gridTemplateColumns: columns }"
                    class="mt-3 grid text-sm font-medium text-[#a0a0a0]"
                >
                    <span
                        class="sticky left-0 z-10 bg-[#181818]"
                        aria-hidden="true"
                    ></span>
                    <span
                        v-for="(m, i) in months"
                        :key="m"
                        :style="{
                            gridColumn: monthStarts[i].column + 1 + ' / span 3',
                        }"
                        >{{ m }}</span
                    >
                </div>
            </div>
        </div>
        <footer
            class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-300"
        >
            <span>{{ description }}</span>
            <div class="flex items-center gap-1.5">
                Menos
                <span
                    v-for="color in colors"
                    :key="color"
                    class="size-2 rounded-full"
                    :style="{ backgroundColor: color }"
                ></span>
                Más series
            </div>
        </footer>
    </section>
</template>
