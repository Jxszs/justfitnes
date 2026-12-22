<script setup lang="ts">
import { computed, ref, watchPostEffect } from 'vue';
import { anatomy } from '@/lib/anatomy';
import { femaleAnatomy } from '@/lib/femaleAnatomy';
import { frames, placement, sectionAt } from '@/lib/muscleAtlas';
import type { Mark } from '@/lib/muscleAtlas';
import type { Muscle } from '@/types/muscle';

const props = defineProps<{
    female: boolean;
    side: number;
    marks: Mark[];
    groups?: Muscle[];
    zoom?: boolean;
}>();
const emit = defineEmits<{ explore: [group: string, label?: string] }>();
const frame = computed(() => frames[Number(props.female)][props.side]);
const cropped = ref('');
const overlay = ref<SVGGElement>();
const drawing = computed(
    () => (props.female ? femaleAnatomy : anatomy)[props.side],
);
const visible = computed(() =>
    props.marks.filter((m) => m.side === props.side),
);
const section = (i: number) => sectionAt(props.female, props.side, i);
function color(group: string) {
    if (!group) return 'neutral';
    return (
        (['primary', 'secondary', 'stabilizer'] as const).find((role) =>
            props.groups?.some(
                (g) =>
                    g.role === role &&
                    !g.details?.length &&
                    (g.name === group || g.slug === 'cuerpo-completo'),
            ),
        ) ?? 'neutral'
    );
}
watchPostEffect(() => {
    const marks = visible.value;
    if (!props.zoom || !overlay.value || !marks.length) {
        cropped.value = '';
        return;
    }
    const { x, y, width, height } = overlay.value.getBBox();
    const margin = Math.max(width, height) * 0.18 + 6;
    cropped.value = [
        x - margin,
        y - margin,
        width + 2 * margin,
        height + 2 * margin,
    ].join(' ');
});
</script>
<template>
    <svg
        :viewBox="cropped || frame"
        aria-hidden="true"
        class="body-view"
        :class="{ zoom }"
    >
        <g
            v-for="(part, j) in drawing"
            :key="j"
            :data-group="part.slug"
            :data-section="section(j)"
            :data-role="color(section(j))"
            @click="section(j) && emit('explore', section(j))"
        >
            <path v-for="(d, n) in part.paths" :key="n" :d="d" />
        </g>
        <g ref="overlay">
            <g
                v-for="mark in visible"
                :key="mark.label"
                :data-muscle="mark.label"
                :data-role="mark.role"
                @click="emit('explore', mark.group, mark.label)"
            >
                <path
                    v-for="sign in zoom ? [1] : [1, -1]"
                    :key="sign"
                    :transform="placement(mark, female, sign)"
                    :d="mark.d"
                    :class="{ deep: mark.deep }"
                />
            </g>
        </g>
    </svg>
</template>
<style scoped>
.body-view {
    width: 100%;
    height: auto;
    display: block;
    overflow: hidden;
}
[data-role] {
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
[data-role='focus'] {
    --shade: #c8ff00;
}
[data-role='related'] {
    --shade: #626d82;
}
[data-muscle] path {
    stroke-width: 1;
    vector-effect: non-scaling-stroke;
}
[data-muscle] .deep {
    stroke-dasharray: 3 2;
    stroke: #eff4fa;
    stroke-width: 0.8;
}
[data-section]:not([data-section='']),
[data-muscle] {
    cursor: pointer;
}
[data-section]:not([data-section='']):hover,
[data-muscle]:hover {
    filter: brightness(1.2);
}
.zoom {
    height: 100%;
    pointer-events: none;
}
.zoom [data-section] {
    fill: #303846;
}
.zoom [data-muscle] path {
    stroke-width: 1.5;
}
.zoom [data-muscle] {
    pointer-events: auto;
}
</style>
