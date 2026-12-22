<script setup lang="ts">
import { computed, ref } from 'vue';
import { useStorage } from '@vueuse/core';
import BodyView from '@/components/BodyView.vue';
import AnatomyExplorer from '@/components/AnatomyExplorer.vue';
import { selectedMarks } from '@/lib/muscleAtlas';
import type { Muscle } from '@/types/muscle';

const props = defineProps<{ groups: Muscle[]; title: string }>();

const details = computed(() => [
    ...new Set(props.groups.flatMap((g) => g.details ?? [])),
]);
const model = useStorage('justfit:anatomy-model', 'male');
const female = computed(() => model.value === 'female');
const explorer = ref<InstanceType<typeof AnatomyExplorer>>();
const detailed = ref(true);
const display = computed(() =>
    detailed.value
        ? props.groups
        : props.groups.map((g) => ({ ...g, details: [] })),
);
const marks = computed(() => selectedMarks(display.value));
function explore(group: string, label?: string) {
    explorer.value?.open(group, label);
}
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
</script>
<template>
    <figure v-if="groups.length" class="muscle-map" :aria-label="title">
        <div class="figures" aria-hidden="true">
            <div v-for="i in [0, 1]" :key="i">
                <BodyView
                    :side="i"
                    :female="female"
                    :groups="display"
                    :marks="marks"
                    @explore="explore"
                />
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
            <button
                v-if="details.length"
                type="button"
                class="atlas-link"
                :aria-pressed="detailed"
                @click="detailed = !detailed"
            >
                {{ detailed ? 'Ver grupos' : 'Ver subdivisiones' }}
            </button>
            <button type="button" class="atlas-link" @click="explorer?.open()">
                Explorar mapa ↗
            </button>
        </figcaption>
    </figure>
    <AnatomyExplorer ref="explorer" :groups="groups" />
    <div
        v-if="groups.length && details.length"
        class="mt-2 flex flex-wrap gap-1"
        aria-label="Detalle anatómico"
    >
        <button
            type="button"
            @click="explorer?.open(undefined, detail)"
            v-for="detail in details"
            :key="detail"
            class="min-h-11 cursor-pointer rounded-lg bg-muted px-2 py-1 text-xs"
        >
            {{ detail }}
        </button>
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
.atlas-link {
    display: block;
    cursor: pointer;
    color: var(--lime);
    font-weight: 650;
    min-height: 44px;
    text-align: left;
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
