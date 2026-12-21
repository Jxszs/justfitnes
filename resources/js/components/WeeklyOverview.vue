<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { calendar } from '@/routes';
defineProps<{
    zone: string;
    days: {
        iso: string;
        label: string;
        num: number;
        active: boolean;
        full: string;
        sessions?: number;
        adapted?: boolean;
        attended?: boolean;
        missed?: boolean;
    }[];
}>();
</script>
<template>
    <section
        aria-label="Esta semana"
        class="grid grid-cols-7 gap-1 rounded-2xl border bg-card p-1.5 sm:p-2"
    >
        <Link
            :href="calendar({ query: { date: d.iso, zone } })"
            v-for="d in days"
            :key="d.label"
            :aria-current="d.active ? 'date' : undefined"
            :title="
                d.full +
                (d.attended ? ' · Asistí' : d.missed ? ' · Inasistencia' : '') +
                (d.sessions
                    ? ' · ' +
                      d.sessions +
                      (d.sessions === 1 ? ' sesión' : ' sesiones')
                    : '')
            "
            class="flex flex-col items-center gap-1 rounded-xl py-2"
            :class="d.active ? 'bg-[var(--lime)] text-black' : 'hover:bg-muted'"
        >
            <span
                class="text-[10px] font-bold tracking-wider uppercase sm:text-xs"
                >{{ d.label }}</span
            ><b class="text-xl sm:text-2xl">{{ d.num }}</b
            ><span
                v-if="d.attended || d.sessions || d.missed"
                class="h-1.5 w-4 rounded-full"
                :class="
                    d.attended
                        ? d.adapted
                            ? 'bg-blue-500'
                            : 'bg-emerald-600'
                        : d.missed
                          ? 'bg-red-500'
                          : 'bg-zinc-400'
                "
                ><span class="sr-only"
                    >{{
                        d.attended
                            ? 'Asistencia'
                            : d.missed
                              ? 'Inasistencia'
                              : 'Programado'
                    }}
                    {{ d.sessions || '' }}
                    {{
                        !d.sessions
                            ? ''
                            : d.sessions === 1
                              ? 'sesión'
                              : 'sesiones'
                    }}</span
                ></span
            >
        </Link>
    </section>
</template>
