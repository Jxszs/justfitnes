<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarDays } from '@lucide/vue';
import DashboardCard from '@/components/DashboardCard.vue';
import { useTrainingWeek } from '@/composables/useTrainingWeek';
import WeeklyOverview from '@/components/WeeklyOverview.vue';
const week = useTrainingWeek();
</script>
<template>
    <Head title="Calendario" />
    <div class="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-8">
        <h1 class="jf-title text-3xl sm:text-5xl">Calendario</h1>
        <WeeklyOverview :days="week.days" />
        <DashboardCard
            :icon="CalendarDays"
            title="Planificación"
            message="Organiza tu semana y consulta tus entrenamientos."
            ><p class="mt-6 border-t pt-5 font-medium">
                Sin entrenamientos programados.
            </p></DashboardCard
        >
    </div>
</template>
