<script setup lang="ts">
import { computed } from 'vue';
import { useStorage } from '@vueuse/core';
import { femaleAnatomy } from '@/lib/femaleAnatomy';
import { anatomy } from '@/lib/anatomy';
import type { Muscle } from '@/types/muscle';

const props = defineProps<{ groups: Muscle[]; title: string }>();

const details = computed(() => [
    ...new Set(props.groups.flatMap((g) => g.details ?? [])),
]);
const model = useStorage('justfit:anatomy-model', 'male');
const female = computed(() => model.value === 'female');
const boxes = computed(() =>
    female.value
        ? ['-50 -40 734 1538', '776 -32 734 1538']
        : ['0 0 724 1448', '724 0 724 1448'],
);
const roles = ['primary', 'secondary', 'stabilizer'] as const;
const grouped = computed(() => {
    const result = {
        primary: new Map<string, string>(),
        secondary: new Map<string, string>(),
        stabilizer: new Map<string, string>(),
    };
    const seen = new Set<string>();
    for (const key of roles) {
        for (const m of props.groups) {
            if (
                m.role === key &&
                !seen.has(m.slug) &&
                !seen.has('cuerpo-completo')
            )
                result[key].set(m.slug, m.name);
        }
        for (const slug of result[key].keys()) seen.add(slug);
    }
    return result;
});
function role(slug: string) {
    if (!slug) return 'neutral';
    return (
        roles.find(
            (key) =>
                grouped.value[key].has(slug) ||
                (slug === 'hombros' &&
                    grouped.value[key].has('manguito-rotador')) ||
                grouped.value[key].has('cuerpo-completo'),
        ) ?? 'neutral'
    );
}
</script>
<template>
    <figure v-if="groups.length" class="muscle-map" :aria-label="title">
        <div class="figures" aria-hidden="true">
            <div v-for="(view, i) in female ? femaleAnatomy : anatomy" :key="i">
                <svg :viewBox="boxes[i]">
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
            <template v-if="grouped.primary.size"
                ><b data-role="primary">{{
                    grouped.primary.size === 1 ? 'Principal' : 'Principales'
                }}</b>
                <p>{{ [...grouped.primary.values()].join(' · ') }}</p></template
            >
            <template v-if="grouped.secondary.size"
                ><b data-role="secondary">{{
                    grouped.secondary.size === 1 ? 'Secundario' : 'Secundarios'
                }}</b>
                <p>
                    {{ [...grouped.secondary.values()].join(' · ') }}
                </p></template
            >
            <template v-if="grouped.stabilizer.size"
                ><b data-role="stabilizer">{{
                    grouped.stabilizer.size === 1
                        ? 'Estabilizador'
                        : 'Estabilizadores'
                }}</b>
                <p>
                    {{ [...grouped.stabilizer.values()].join(' · ') }}
                </p></template
            >
            <select v-model="model" aria-label="Modelo anatómico">
                <option value="male">Masculino</option>
                <option value="female">Femenino</option>
            </select>
        </figcaption>
    </figure>
    <div
        v-if="groups.length && details.length"
        class="mt-2 flex flex-wrap gap-1"
        aria-label="Detalle anatómico"
    >
        <span
            v-for="detail in details"
            :key="detail"
            class="rounded-lg bg-muted px-2 py-1 text-xs"
            >{{ detail }}</span
        >
    </div>
    <p v-if="!groups.length" class="text-xs text-muted-foreground">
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
    --shade: #ff9d51;
}
[data-role='stabilizer'] {
    --shade: #ffe476;
}
.muscle-map select {
    display: block;
    max-width: 100%;
    margin-top: 10px;
    min-height: 36px;
    padding: 4px;
    border: 1px solid #515865;
    border-radius: 8px;
    background: #232832;
    color: #fff;
    font: inherit;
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
