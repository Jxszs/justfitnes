<script setup lang="ts">
import type { Component } from 'vue';
defineProps<{ title: string; message: string; icon: Component }>();
</script>
<template>
    <section class="jf-card">
        <h2 class="jf-title flex items-center gap-3 text-xl">
            <component :is="icon" class="size-6 text-[var(--signal)]" />{{
                title
            }}
        </h2>
        <p class="mt-4 text-sm leading-relaxed text-muted-foreground">
            {{ message }}
        </p>
        <slot />
    </section>
</template>
