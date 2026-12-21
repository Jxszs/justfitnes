<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ChartNoAxesCombined } from '@lucide/vue';
import DashboardCard from '@/components/DashboardCard.vue';
</script>
<template>
    <Head title="Progreso" />
    <div class="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-8">
        <h1 class="jf-title text-3xl sm:text-5xl">Progreso</h1>

        <DashboardCard
            :icon="ChartNoAxesCombined"
            title="Rendimiento"
            message="Analiza tu rendimiento y evolución."
            ><p class="mt-6 border-t pt-5 font-medium">
                Tus estadísticas aparecerán cuando registres tus primeros
                entrenamientos.
            </p></DashboardCard
        >
    </div>
</template>
