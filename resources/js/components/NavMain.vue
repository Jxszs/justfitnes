<script setup lang="ts">
import { useSidebar } from '@/components/ui/sidebar';
import { Link } from '@inertiajs/vue3';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem } from '@/types';

defineProps<{
    items: NavItem[];
}>();

const { setOpenMobile } = useSidebar();
const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <SidebarGroup class="px-3 py-2 group-data-[collapsible=icon]:px-2">
        <SidebarGroupLabel
            class="mb-1 text-[11px] font-semibold tracking-widest uppercase"
            >Menú</SidebarGroupLabel
        >
        <SidebarMenu class="gap-1.5">
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    class="gap-3 px-3"
                    as-child
                    :is-active="isCurrentUrl(item.href)"
                    :tooltip="item.title"
                >
                    <Link
                        @click="setOpenMobile(false)"
                        :aria-label="item.title"
                        :aria-current="
                            isCurrentUrl(item.href) ? 'page' : undefined
                        "
                        :href="item.href"
                    >
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
