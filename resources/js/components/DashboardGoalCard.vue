<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowUpRight } from '@lucide/vue';
import { computed } from 'vue';

type CardTone = 'meal' | 'water' | 'training' | 'sleep';
const props = defineProps<{
    label: string;
    description: string;
    value: number;
    goal: number | null;
    unit: string;
    image: string;
    tone: CardTone;
    href: string;
}>();

const percent = computed(() =>
    props.goal && props.goal > 0
        ? Math.round((props.value / props.goal) * 100)
        : null,
);
const fill = computed(
    () => Math.min(100, Math.max(0, percent.value ?? 0)) + '%',
);
const format = (value: number) =>
    value.toLocaleString('es-CL', {
        maximumFractionDigits:
            props.tone === 'sleep' ? 2 : props.tone === 'meal' ? 1 : 0,
    });
const percentLabel = computed(() =>
    percent.value === null
        ? ''
        : percent.value > 999
          ? '999%+'
          : percent.value + '%',
);
</script>

<template>
    <Link :href="href" class="goal-card group" :data-tone="tone">
        <div class="goal-art">
            <img
                :src="image"
                alt=""
                width="224"
                height="224"
                decoding="async"
            />
            <div
                class="goal-ring"
                :class="{ 'has-progress': percent !== null }"
                :style="{ '--jf-goal-fill': fill }"
            >
                <span v-if="percent !== null">{{ percentLabel }}</span>
                <span v-else aria-hidden="true">–</span>
            </div>
        </div>
        <div class="goal-copy">
            <div class="flex min-w-0 items-center justify-between gap-1">
                <h3 class="text-sm font-semibold">{{ label }}</h3>
                <ArrowUpRight
                    aria-hidden="true"
                    class="goal-arrow size-3.5 shrink-0"
                />
            </div>
            <p class="goal-number">
                <strong>{{ format(value) }}</strong>
                <span v-if="goal !== null"> / {{ format(goal) }}</span>
                <span class="goal-unit">{{ unit }}</span>
            </p>
            <p class="goal-description">{{ description }}</p>
        </div>
    </Link>
</template>

<style scoped>
@property --jf-goal-fill {
    syntax: '<percentage>';
    inherits: false;
    initial-value: 0%;
}

.goal-card {
    --goal-color: #c05123;
    --goal-tint: #fff0df;
    --goal-dark: #49291b;
    position: relative;
    display: grid;
    grid-template-rows: auto 1fr;
    gap: 0.25rem;
    min-width: 0;
    min-height: 9rem;
    padding: clamp(0.65rem, 2.7vw, 1.15rem);
    overflow: hidden;
    isolation: isolate;
    color: var(--foreground);
    background:
        radial-gradient(
            ellipse at 8% 3%,
            color-mix(in oklab, var(--goal-tint), var(--card) 24%),
            transparent 72%
        ),
        var(--card);
    border: 1px solid color-mix(in oklab, var(--goal-color) 17%, var(--border));
    border-radius: 1.2rem;
    transition:
        transform 180ms ease,
        border-color 180ms ease;
}
.goal-card[data-tone='water'] {
    --goal-color: #087eaa;
    --goal-tint: #dcf8ff;
    --goal-dark: #143546;
}
.goal-card[data-tone='training'] {
    --goal-color: #7845d5;
    --goal-tint: #eee3ff;
    --goal-dark: #322349;
}
.goal-card[data-tone='sleep'] {
    --goal-color: #435bb3;
    --goal-tint: #e7eeff;
    --goal-dark: #252d4d;
}
.dark .goal-card {
    background:
        radial-gradient(ellipse at 8% 3%, var(--goal-dark), transparent 75%),
        var(--card);
    --goal-color: #ffad7a;
}
.dark .goal-card[data-tone='water'] {
    --goal-color: #57d7ff;
}
.dark .goal-card[data-tone='training'] {
    --goal-color: #c5a1ff;
}

.dark .goal-card[data-tone='sleep'] {
    --goal-color: #adbeff;
}
.goal-card:hover {
    transform: translateY(-2px);
    border-color: color-mix(in oklab, var(--goal-color) 55%, var(--border));
}
.goal-card:focus-visible {
    outline: 2px solid var(--goal-color);
    outline-offset: 2px;
}
.goal-art {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.2rem;
}
.goal-art img {
    width: clamp(2.9rem, 13vw, 4.7rem);
    height: clamp(2.9rem, 13vw, 4.7rem);
    object-fit: contain;
    transition: transform 250ms ease;
}
.goal-card:hover img {
    transform: rotate(-6deg) translateY(-2px);
}
.goal-ring {
    --goal-track: color-mix(in oklab, var(--goal-color) 21%, var(--card));
    display: grid;
    place-items: center;
    flex: none;
    width: clamp(2.4rem, 9vw, 3.55rem);
    aspect-ratio: 1;
    border-radius: 50%;
    padding: 0.22rem;
    background: var(--goal-track);
}
.goal-ring.has-progress {
    background: conic-gradient(
        var(--goal-color) var(--jf-goal-fill),
        var(--goal-track) 0
    );
    animation: goal-fill 750ms cubic-bezier(0.18, 0.6, 0.22, 1) both;
    transition: --jf-goal-fill 550ms ease;
}
.goal-ring span {
    display: grid;
    place-items: center;
    width: 100%;
    aspect-ratio: 1;
    border-radius: 50%;
    background: var(--card);
    font-size: clamp(0.61rem, 2.6vw, 0.82rem);
    font-weight: 750;
    font-variant-numeric: tabular-nums;
}
.goal-copy {
    min-width: 0;
}
.goal-arrow {
    color: var(--goal-color);
    transition: transform 180ms ease;
}
.goal-card:hover .goal-arrow {
    transform: translate(1px, -1px);
}
.goal-number {
    margin-top: 0.24rem;
    font-variant-numeric: tabular-nums;
    font-size: clamp(0.85rem, 3.7vw, 1.35rem);
    line-height: 1.2;
    overflow-wrap: anywhere;
}
.goal-number strong {
    font-size: 1.2em;
}
.goal-unit {
    margin-inline-start: 0.27em;
    font-size: 0.72em;
    color: var(--muted-foreground);
}
.goal-description {
    margin-top: 0.32rem;
    color: var(--muted-foreground);
    font-size: 0.72rem;
    line-height: 1.3;
    overflow-wrap: anywhere;
}
@keyframes goal-fill {
    from {
        --jf-goal-fill: 0%;
    }
}
@media (prefers-reduced-motion: reduce) {
    .goal-card,
    .goal-card img,
    .goal-card .goal-arrow,
    .goal-ring.has-progress {
        animation: none;
        transition: none;
        transform: none;
    }
}
</style>
