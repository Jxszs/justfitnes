<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-3 md:p-10"
    >
        <div class="w-full max-w-md rounded-2xl border bg-card p-5 sm:p-9">
            <div class="flex flex-col gap-8">
                <div class="flex flex-col items-center gap-4">
                    <Link
                        :href="home()"
                        class="flex items-center gap-2 rounded-lg bg-zinc-950 px-4 py-2 text-white"
                    >
                        <AppLogo />
                    </Link>
                    <div class="space-y-2 text-center">
                        <h1 class="text-2xl font-black italic">{{ title }}</h1>
                        <p class="text-center text-sm text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
