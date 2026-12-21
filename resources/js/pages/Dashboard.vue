<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    ChartNoAxesCombined,
    History,
    Dumbbell,
} from '@lucide/vue';
import DashboardCard from '@/components/DashboardCard.vue';
import { useTrainingWeek } from '@/composables/useTrainingWeek';
import WeeklyOverview from '@/components/WeeklyOverview.vue';
import { history, routines } from '@/routes';
const page = usePage();
const week = useTrainingWeek();
</script>
<template>
    <Head title="Inicio" />
    <div class="mx-auto w-full max-w-7xl space-y-5 p-4 sm:p-6 xl:p-10">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="jf-title text-3xl wrap-anywhere sm:text-4xl">
                Hola,
                {{
                    page.props.calendarSettings?.displayName ??
                    page.props.auth.user.name
                }}
            </h1>
            <span class="text-sm text-muted-foreground">{{ week.date }}</span>
        </header>
        <WeeklyOverview :days="week.days" />
        <div class="grid gap-5 lg:grid-cols-[1.3fr_1fr]">
            <section
                class="jf-card relative isolate flex flex-col justify-between gap-7 overflow-hidden lg:row-span-2"
            >
                <div class="jf-stripes absolute inset-0 -z-10"></div>
                <h2
                    class="jf-title flex items-center gap-3 text-lg text-[var(--signal)]"
                >
                    <Dumbbell />Entrenamiento de hoy
                </h2>
                <div>
                    <p
                        class="max-w-md text-2xl font-extrabold tracking-tight sm:text-3xl"
                    >
                        Todavía no tienes un entrenamiento programado.
                    </p>
                    <p class="mt-3 max-w-xs text-muted-foreground">
                        Crea tu primera rutina para comenzar a organizar tus
                        entrenamientos.
                    </p>
                </div>
                <Link :href="routines()" class="jf-action sm:self-start"
                    >Ver mis rutinas <ArrowUpRight class="size-5"
                /></Link>
            </section>
            <DashboardCard
                title="Tu progreso"
                message="Registra tus entrenamientos para visualizar tu evolución."
                :icon="ChartNoAxesCombined"
            />
            <DashboardCard
                title="Últimas sesiones"
                message="Aún no has registrado entrenamientos."
                :icon="History"
                ><Link
                    :href="history()"
                    class="mt-3 inline-flex min-h-11 items-center gap-1 text-sm font-bold text-[var(--signal)]"
                    >Ver historial <ArrowUpRight class="size-4" /></Link
            ></DashboardCard>
        </div>
    </div>
</template>
