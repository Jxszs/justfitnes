<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    ArrowUpRight,
    ChevronLeft,
    ChevronRight,
    Trophy,
    ChartNoAxesCombined,
} from '@lucide/vue';
import { history, dashboard, exercisePerformance } from '@/routes';
import { useTrainingWeek } from '@/composables/useTrainingWeek';
const props = defineProps<{
    stats: {
        count: number;
        volume: number;
        streak: number;
        records: {
            name: string;
            date: string;
            weight: number;
            workout: number;
            unit: string;
            scope: string;
            load: string;
            side: string;
        }[];
        monthly: Record<
            string,
            { days?: number; sets?: number; volume?: number }
        >;
    };
}>();
const week = useTrainingWeek();
const current = computed(() =>
    week.value.days.find((d) => d.active)!.iso.slice(0, 7),
);
const offset = ref(0);
const metrics = {
    days: 'Días activos',
    sets: 'Series',
    volume: 'Volumen (kg)',
};
const metric = ref<keyof typeof metrics>('days');
const months = computed(() =>
    Array.from({ length: 6 }, (_, i) => {
        const date = new Date(current.value + '-01T12:00:00Z');
        date.setUTCMonth(date.getUTCMonth() + offset.value - 5 + i);
        const id = date.toISOString().slice(0, 7);
        const value = props.stats.monthly[id]?.[metric.value] ?? 0;
        return {
            id,
            value,
            label: date.toLocaleDateString('es-CL', {
                month: 'short',
                timeZone: 'UTC',
            }),
        };
    }),
);
const peak = computed(() => Math.max(1, ...months.value.map((m) => m.value)));
const first = computed(
    () => Object.keys(props.stats.monthly).sort()[0] ?? current.value,
);
const records = computed(() =>
    [...props.stats.records].sort((a, b) => b.date.localeCompare(a.date)),
);
</script>
<template>
    <Head title="Progreso" />
    <div class="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-8">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="jf-title text-3xl sm:text-5xl">Progreso</h1>
            <div class="flex flex-wrap gap-4">
                <Link :href="exercisePerformance()" class="jf-link"
                    >Rendimiento por ejercicio <ArrowUpRight class="size-4"
                /></Link>
                <Link :href="history()" class="jf-link"
                    >Ver historial <ArrowUpRight class="size-4"
                /></Link>
            </div>
        </header>
        <div class="jf-stats">
            <div><strong>{{ stats.streak }}</strong>Mejor racha en días</div>
            <div><strong>{{ stats.count }}</strong>Series de trabajo</div>
            <div>
                <strong>{{ stats.volume.toLocaleString('es-CL') }} kg</strong
                >Volumen total
            </div>
        </div>
        <section class="jf-card space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="flex items-center gap-2 text-xl font-bold">
                    <ChartNoAxesCombined
                        class="size-5 text-[var(--signal)]"
                    />Actividad mensual
                </h2>
                <div class="flex items-center gap-1 text-sm">
                    <button
                        class="grid size-11 place-items-center rounded-xl hover:bg-muted disabled:opacity-30"
                        aria-label="Seis meses anteriores"
                        :disabled="months[0].id <= first"
                        @click="offset -= 6"
                    >
                        <ChevronLeft class="size-5" />
                    </button>
                    <span
                        >{{ months[0].id.slice(0, 4)
                        }}{{
                            months[0].id.slice(0, 4) !==
                            months[5].id.slice(0, 4)
                                ? ' – ' + months[5].id.slice(0, 4)
                                : ''
                        }}</span
                    >
                    <button
                        class="grid size-11 place-items-center rounded-xl hover:bg-muted disabled:opacity-30"
                        aria-label="Seis meses siguientes"
                        :disabled="offset === 0"
                        @click="offset += 6"
                    >
                        <ChevronRight class="size-5" />
                    </button>
                </div>
            </div>
            <div
                class="flex flex-wrap gap-1 text-xs font-semibold min-[400px]:text-sm"
            >
                <button
                    v-for="(name, key) in metrics"
                    :key="key"
                    :aria-pressed="metric === key"
                    class="rounded-xl px-2 py-2 text-muted-foreground hover:bg-muted aria-pressed:bg-[var(--lime)] aria-pressed:text-black"
                    @click="metric = key"
                >
                    {{ name }}
                </button>
            </div>
            <div
                v-if="Object.keys(stats.monthly).length"
                class="grid grid-cols-6 gap-1 text-center text-xs sm:text-sm"
                aria-live="polite"
            >
                <div
                    v-for="m in months"
                    :key="m.id"
                    class="flex min-w-0 flex-col items-center gap-2"
                >
                    <strong
                        class="max-w-full wrap-anywhere"
                        :aria-label="
                            m.id +
                            ' · ' +
                            metrics[metric] +
                            ' · ' +
                            m.value.toLocaleString('es-CL')
                        "
                        :title="m.value.toLocaleString('es-CL')"
                        >{{
                            m.value.toLocaleString('es-CL', {
                                notation:
                                    m.value >= 1000 ? 'compact' : 'standard',
                                maximumFractionDigits:
                                    metric === 'volume' ? 1 : 0,
                            })
                        }}</strong
                    >
                    <div
                        class="mt-auto flex h-36 w-2/3 max-w-14 items-end overflow-hidden rounded-lg bg-muted"
                    >
                        <div
                            class="w-full rounded-lg transition-[height] duration-300"
                            :class="
                                m.id === current
                                    ? 'bg-[var(--signal)]'
                                    : 'bg-violet-500 dark:bg-violet-400'
                            "
                            :style="{
                                height: m.value
                                    ? Math.max(2, (100 * m.value) / peak) + '%'
                                    : '0',
                            }"
                        ></div>
                    </div>
                    <span class="font-semibold text-muted-foreground">{{
                        m.label
                    }}</span>
                </div>
            </div>
            <div v-else class="space-y-4 rounded-xl bg-muted p-5">
                <p>
                    Registra tu primera asistencia para ver tu evolución por
                    mes.
                </p>
                <Link :href="dashboard()" class="jf-action"
                    >Ir a Inicio <ArrowUpRight class="size-4"
                /></Link>
            </div>
            <p class="text-sm text-muted-foreground">
                {{
                    metric === 'days'
                        ? 'Cada día con asistencia cuenta una vez, incluso si entrenas dos veces.'
                        : metric === 'sets'
                          ? 'Se cuentan series de trabajo confirmadas, sin calentamientos.'
                          : 'Peso por repeticiones con carga externa o lastre, convertido a kg.'
                }}
            </p>
        </section>
        <section class="jf-card">
            <h2 class="mb-4 flex items-center gap-2 text-xl font-bold">
                <Trophy class="size-5 text-[var(--signal)]" />Mejores cargas
            </h2>
            <p v-if="!records.length" class="text-sm text-muted-foreground">
                Aquí verás tus marcas cuando confirmes series con carga externa
                o lastre.
            </p>
            <div
                v-for="(r, i) in records"
                :key="i"
                class="flex flex-wrap items-center justify-between gap-3 border-t py-3"
            >
                <div class="min-w-0 wrap-anywhere">
                    <Link
                        :href="history({ query: { workout: r.workout } })"
                        class="jf-link font-bold"
                        >{{ r.name }}</Link
                    >
                    <p class="text-xs text-muted-foreground">
                        {{ r.date }} ·
                        {{
                            r.scope === 'per_dumbbell'
                                ? 'Por mancuerna'
                                : 'Total'
                        }}{{ r.load === 'added' ? ' · Lastre' : ''
                        }}{{
                            r.side === 'left'
                                ? ' · Izquierda'
                                : r.side === 'right'
                                  ? ' · Derecha'
                                  : ''
                        }}
                    </p>
                </div>
                <b class="text-xl text-[var(--signal)]"
                    >{{ r.weight.toLocaleString('es-CL') }} {{ r.unit }}</b
                >
            </div>
        </section>
    </div>
</template>
