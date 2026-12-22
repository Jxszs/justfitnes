<script setup lang="ts">
import { computed } from 'vue';
import { anatomy } from '@/lib/anatomy';
import type { Muscle } from '@/types/muscle';

const props = defineProps<{ groups: Muscle[]; title: string }>();
const primary = computed(
    () =>
        new Map(
            props.groups
                .filter((m) => m.role === 'primary')
                .map((m) => [m.slug, m.name]),
        ),
);
const secondary = computed(
    () =>
        new Map(
            props.groups
                .filter(
                    (m) =>
                        m.role === 'secondary' &&
                        !primary.value.has(m.slug) &&
                        !primary.value.has('cuerpo-completo'),
                )
                .map((m) => [m.slug, m.name]),
        ),
);
function role(slug: string) {
    if (!slug) return 'neutral';
    if (primary.value.has(slug) || primary.value.has('cuerpo-completo'))
        return 'primary';
    if (secondary.value.has(slug) || secondary.value.has('cuerpo-completo'))
        return 'secondary';
    return 'neutral';
}
</script>
<template>
    <figure
        v-if="primary.size || secondary.size"
        class="muscle-map"
        :aria-label="title"
    >
        <div class="figures" aria-hidden="true">
            <div v-for="(view, i) in anatomy" :key="i">
                <svg :viewBox="i === 0 ? '0 0 724 1448' : '724 0 724 1448'">
                    <g
                        v-for="(part, j) in view"
                        :key="j"
                        :data-group="part.slug"
                        :data-role="role(part.slug)"
                    >
                        <path v-for="(d, n) in part.paths" :key="n" :d="d" />
                    </g>
                </svg>
                <span>{{ i === 0 ? 'Frente' : 'Espalda' }}</span>
            </div>
        </div>
        <figcaption>
            <strong>{{ title }}</strong>
            <template v-if="primary.size"
                ><b data-role="primary">{{
                    primary.size === 1 ? 'Principal' : 'Principales'
                }}</b>
                <p>{{ [...primary.values()].join(' · ') }}</p></template
            >
            <template v-if="secondary.size"
                ><b data-role="secondary">{{
                    secondary.size === 1 ? 'Secundario' : 'Secundarios'
                }}</b>
                <p>{{ [...secondary.values()].join(' · ') }}</p></template
            >
        </figcaption>
    </figure>
    <p v-else class="text-xs text-muted-foreground">
        Sin grupos musculares asignados.
    </p>
</template>
<style scoped>
.muscle-map {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: clamp(8px, 3vw, 28px);
    border-radius: 16px;
    background: #181b22;
    color: #f5f6fa;
    padding: 12px 10px;
    container-type: inline-size;
}
.figures {
    flex: 0 0 55%;
    max-width: 218px;
    display: flex;
    text-align: center;
    font-size: 11px;
    color: #c5cbd7;
}
.figures div {
    width: 50%;
}
svg {
    width: 100%;
    height: auto;
    display: block;
}
g {
    fill: var(--shade, #555e70);
    stroke: #181b22;
    stroke-width: 3;
    stroke-linejoin: round;
}
[data-role='primary'] {
    --shade: #ff625c;
}
[data-role='secondary'] {
    --shade: #ffb8a4;
}
figcaption {
    font-size: 12px;
    line-height: 1.45;
    min-width: 0;
    max-width: 235px;
    overflow-wrap: anywhere;
}
strong {
    font-size: 14px;
    line-height: 1.2;
    display: block;
}
b {
    display: block;
    color: var(--shade);
    margin: 10px 0 2px;
}
b:before {
    content: '';
    display: inline-block;
    width: 8px;
    height: 8px;
    background: currentColor;
    border-radius: 50%;
    margin-right: 5px;
}
@media (prefers-reduced-motion: no-preference) {
    g {
        transition: fill 0.2s;
    }
}
@container (max-width:255px) {
    .figures {
        flex-basis: 51%;
    }
    figcaption {
        font-size: 11px;
    }
    strong {
        font-size: 12px;
    }
}
</style>
