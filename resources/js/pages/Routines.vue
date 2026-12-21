<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Dumbbell } from '@lucide/vue';
import DashboardCard from '@/components/DashboardCard.vue';
</script>
<template>
    <Head title="Mis rutinas" />
    <div class="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-8">
        <h1 class="jf-title text-3xl sm:text-5xl">Mis rutinas</h1>

        <DashboardCard
            :icon="Dumbbell"
            title="Planificación"
            message="Organiza tus entrenamientos y administra tus planificaciones."
            ><p class="mt-6 border-t pt-5 font-medium">
                Todavía no tienes rutinas.
            </p></DashboardCard
        >
    </div>
</template>
