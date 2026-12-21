<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Ellipsis } from '@lucide/vue';
import { useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { menu } from '@/lib/navigation';

const { setOpenMobile } = useSidebar();
const { isCurrentUrl } = useCurrentUrl();
</script>
<template>
    <nav
        aria-label="Navegación móvil"
        class="fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 border-t bg-sidebar pb-[env(safe-area-inset-bottom)] text-[11px] font-semibold md:hidden"
    >
        <Link
            v-for="item in menu.filter((i) => i.quick)"
            :key="item.title"
            :href="item.href"
            class="flex h-16 flex-col items-center justify-center gap-1"
            :aria-current="isCurrentUrl(item.href) ? 'page' : undefined"
            :class="
                isCurrentUrl(item.href)
                    ? 'text-[var(--signal)]'
                    : 'text-muted-foreground'
            "
            ><component :is="item.icon" class="size-5" />{{ item.title }}</Link
        >
        <button
            aria-label="Más opciones"
            :class="
                !menu.some((item) => item.quick && isCurrentUrl(item.href))
                    ? 'text-[var(--signal)]'
                    : ''
            "
            class="flex flex-col items-center justify-center gap-1"
            @click="setOpenMobile(true)"
        >
            <Ellipsis />Más
        </button>
    </nav>
</template>
