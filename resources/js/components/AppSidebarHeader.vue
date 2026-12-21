<script setup lang="ts">
import { usePage, Link } from '@inertiajs/vue3';
import { edit } from '@/routes/profile';
import { menu } from '@/lib/navigation';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

const { isCurrentUrl } = useCurrentUrl();
const page = usePage();
withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/70 px-4 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4"
    >
        <div class="flex items-center gap-2">
            <img src="/favicon.svg" alt="JustFit" class="w-8 md:hidden" />
            <SidebarTrigger
                class="-ml-1 hidden md:flex"
                aria-label="Alternar menú"
            />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
            <span v-else class="font-semibold">{{
                menu.find((item) => isCurrentUrl(item.href))?.title ??
                (page.component === 'Workout' ? 'Entrenamiento' : 'JustFit')
            }}</span>
        </div>
        <Link
            :href="edit()"
            aria-label="Mi perfil"
            class="ml-auto grid size-11 place-items-center rounded-full bg-[var(--lime)] font-bold text-black"
            >{{ page.props.auth.user.name.slice(0, 1).toUpperCase() }}</Link
        >
    </header>
</template>
