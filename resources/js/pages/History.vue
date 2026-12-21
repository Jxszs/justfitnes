<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { History } from '@lucide/vue';
import DashboardCard from '@/components/DashboardCard.vue';
</script>
<template>
    <Head title="Historial" />
    <div class="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-8">
        <h1 class="jf-title text-3xl sm:text-5xl">Historial</h1>

        <DashboardCard
            :icon="History"
            title="Últimas sesiones"
            message="Consulta y revisa tus entrenamientos anteriores."
            ><p class="mt-6 border-t pt-5 font-medium">
                Aún no has registrado entrenamientos.
            </p></DashboardCard
        >
    </div>
</template>
