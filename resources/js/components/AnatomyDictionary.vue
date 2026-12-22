<script setup lang="ts">
import AnatomyExplorer from '@/components/AnatomyExplorer.vue';
import { computed, ref } from 'vue';
import type { AnatomyGroup, AnatomyNode } from '@/types/muscle';
const props = defineProps<{
    groups: AnatomyGroup[];
    nodes: AnatomyNode[];
    editable?: boolean;
}>();
const selection = defineModel<number[]>({ default: () => [] });
const explorer = ref<InstanceType<typeof AnatomyExplorer>>();
const query = ref('');
const normal = (s: string) =>
    s
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
const synonyms: Record<string, string> = {
    'pectoral-mayor': 'pecho medio superior inferior',
    deltoides: 'hombro medio anterior posterior',
    trapecio: 'trapecio medio bajo alto',
    'gluteo-medio': 'abductores cadera',
    'gluteo-menor': 'abductores cadera',
    gastrocnemio: 'gemelo interno externo',
};
const words = computed(() => normal(query.value).split(/\s+/).filter(Boolean));
const sections = computed(() =>
    props.groups
        .map((group) => {
            const entries = props.nodes.filter(
                (n) => n.muscle_group_id === group.id,
            );
            const muscles = entries
                .filter((n) => !n.parent_id)
                .map((m) => {
                    const parts = entries.filter((n) => n.parent_id === m.id);
                    const haystack = normal(
                        [
                            group.name,
                            group.keywords,
                            m.name,
                            synonyms[normal(m.name).replaceAll(' ', '-')],
                            ...parts.map((p) => p.name),
                        ].join(' '),
                    );
                    return { ...m, parts, haystack };
                })
                .filter((m) =>
                    words.value.every((w) => m.haystack.includes(w)),
                );
            return { ...group, muscles };
        })
        .filter((group) => group.muscles.length),
);
function toggle(node: AnatomyNode) {
    if (selection.value.includes(node.id)) {
        selection.value = selection.value.filter((id) => id !== node.id);
        return;
    }
    const incompatible = props.nodes
        .filter((n) => n.parent_id === node.id || n.id === node.parent_id)
        .map((n) => n.id);
    selection.value = [
        ...selection.value.filter((id) => !incompatible.includes(id)),
        node.id,
    ];
}
</script>
<template>
    <div class="space-y-3">
        <label class="block text-sm font-semibold"
            >Buscar músculo o subdivisión
            <input
                v-model="query"
                type="search"
                class="mt-1 w-full rounded-xl border bg-background px-3 py-2 font-normal"
                placeholder="Ej. pecho superior, sóleo, tríceps"
                @keydown.enter.prevent
            />
        </label>
        <p v-if="!sections.length" role="status" class="text-sm">
            Sin coincidencias{{ editable ? ' en los grupos asignados' : '' }}.
        </p>
        <details
            v-for="group in sections"
            :key="group.id"
            :open="words.length > 0 || editable"
            class="rounded-xl border bg-background/60 px-3"
        >
            <summary class="cursor-pointer py-3 font-bold">
                {{ group.name }}
                <span class="text-xs font-normal text-muted-foreground"
                    >· {{ group.muscles.length }}</span
                >
            </summary>
            <div class="divide-y text-sm">
                <div v-for="m in group.muscles" :key="m.id" class="py-2">
                    <label
                        v-if="editable"
                        class="flex min-h-10 items-center gap-2 font-semibold"
                        ><input
                            type="checkbox"
                            :checked="selection.includes(m.id)"
                            @change="toggle(m)"
                        />{{ m.name
                        }}{{ m.parts.length ? ' (completo)' : '' }}</label
                    >
                    <button
                        type="button"
                        v-else
                        class="flex min-h-11 w-full cursor-pointer items-center justify-between gap-3 text-left"
                        @click="explorer?.open(group.name, m.name)"
                    >
                        <strong>{{ m.name }}</strong
                        ><span class="jf-link shrink-0 text-xs"
                            >Ver mapa ↗</span
                        >
                    </button>
                    <div
                        v-if="m.parts.length"
                        class="mt-1 flex flex-wrap gap-1"
                    >
                        <template v-for="part in m.parts" :key="part.id">
                            <button
                                v-if="editable"
                                class="min-h-11 cursor-pointer rounded-lg border px-2 py-1 text-left text-xs aria-pressed:border-[var(--signal)] aria-pressed:bg-muted"
                                type="button"
                                :aria-label="m.name + ' · ' + part.name"
                                :aria-pressed="selection.includes(part.id)"
                                @click="toggle(part)"
                            >
                                {{ selection.includes(part.id) ? '✓ ' : ''
                                }}{{ part.name }}
                            </button>
                            <button
                                type="button"
                                v-else
                                class="min-h-11 cursor-pointer rounded-md bg-muted px-2 py-1 text-xs"
                                @click="
                                    explorer?.open(
                                        group.name,
                                        m.name + ' · ' + part.name,
                                    )
                                "
                            >
                                {{ part.name }}
                            </button>
                        </template>
                    </div>
                </div>
            </div>
            <a
                v-if="group.source && !editable"
                :href="group.source"
                target="_blank"
                rel="noopener noreferrer"
                class="jf-link mb-3 text-xs"
                >Referencia anatómica ↗</a
            >
        </details>
        <AnatomyExplorer v-if="!editable" ref="explorer" />
    </div>
</template>
