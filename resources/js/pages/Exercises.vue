<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Library } from '@lucide/vue';
import DashboardCard from '@/components/DashboardCard.vue';
</script>
<template>
    <Head title="Ejercicios" />
    <div class="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-8">
        <h1 class="jf-title text-3xl sm:text-5xl">Ejercicios</h1>

        <DashboardCard
            :icon="Library"
            title="Catálogo"
            message="Consulta y organiza tu catálogo de ejercicios."
            ><p class="mt-6 border-t pt-5 font-medium">
                El catálogo de ejercicios estará disponible próximamente.
            </p></DashboardCard
        >
    </div>
</template>
