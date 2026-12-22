<script setup lang="ts">
import { computed, ref } from 'vue';
import { useStorage } from '@vueuse/core';
import BodyView from '@/components/BodyView.vue';
import { marksFor, sections, byName } from '@/lib/muscleAtlas';
import type { Muscle } from '@/types/muscle';
const props = defineProps<{ groups?: Muscle[] }>();
const active = ref(false);
const modal = ref<HTMLDialogElement>();
const model = useStorage('justfit:anatomy-model', 'male');
const female = computed(() => model.value === 'female');
const group = ref('Pecho');
const name = ref('Pectoral mayor');
const part = ref('');
const section = computed(
    () => sections.find((s) => s.name === group.value) ?? sections[0],
);
const muscle = computed(() => byName.get(name.value)!);
const focus = computed(() => marksFor(name.value, 'focus', part.value));
const marks = computed(() => [
    ...marksFor(name.value, 'related').filter(
        (m) => part.value && m.part !== part.value,
    ),
    ...focus.value,
]);
const side = computed(() => focus.value[0]?.side ?? 0);
const deep = computed(() => focus.value.some((m) => m.deep));
const assigned = computed(() => [
    ...new Set(props.groups?.flatMap((g) => g.details ?? []) ?? []),
]);
function select(label: string) {
    const [base, region = ''] = label.split(' · ');
    const m = byName.get(base);
    if (!m) return;
    group.value = m.group;
    name.value = base;
    part.value = m.parts.includes(region) ? region : '';
}
function explore(target: string, label?: string) {
    const next = sections.find((s) => s.name === target) ?? sections[0];
    select(
        label && byName.has(label.split(' · ')[0])
            ? label
            : (assigned.value.find(
                  (d) => byName.get(d.split(' · ')[0])?.group === next.name,
              ) ?? next.muscles[0].name),
    );
}
function open(target?: string, label?: string) {
    explore(
        target ?? props.groups?.[0]?.name ?? 'Pecho',
        label ?? (!target ? assigned.value[0] : undefined),
    );
    active.value = true;
    modal.value?.showModal();
    if (modal.value) modal.value.scrollTop = 0;
}
defineExpose({ open });
</script>
<template>
    <dialog
        @close="active = false"
        ref="modal"
        aria-label="Atlas muscular"
        class="atlas"
    >
        <header>
            <strong>Atlas muscular</strong
            ><button
                type="button"
                aria-label="Cerrar atlas"
                @click="modal?.close()"
            >
                Cerrar ×
            </button>
        </header>
        <div v-if="active" class="content">
            <div class="controls">
                <label
                    >Grupo<select
                        :value="group"
                        @change="
                            explore(($event.target as HTMLSelectElement).value)
                        "
                    >
                        <option v-for="s in sections" :key="s.name">
                            {{ s.name }}
                        </option>
                    </select></label
                >
                <label
                    >Modelo<select v-model="model">
                        <option value="male">Masculino</option>
                        <option value="female">Femenino</option>
                    </select></label
                >
            </div>
            <label
                >Músculo<select
                    :value="name"
                    @change="select(($event.target as HTMLSelectElement).value)"
                >
                    <option v-for="m in section.muscles" :key="m.name">
                        {{ m.name }}
                    </option>
                </select></label
            >
            <div class="stage">
                <div class="full">
                    <div v-for="i in [0, 1]" :key="i">
                        <BodyView
                            :side="i"
                            :female="female"
                            :marks="marks"
                            @explore="explore"
                        /><span>{{ i ? 'Espalda' : 'Frente' }}</span>
                    </div>
                </div>
                <div class="closeup">
                    <BodyView
                        :key="model + name + part"
                        :side="side"
                        :female="female"
                        :marks="marks"
                        zoom
                        @explore="explore"
                    />
                    <span
                        >{{ side ? 'Posterior' : 'Anterior' }} ·
                        Ampliación</span
                    >
                </div>
            </div>
            <div aria-live="polite">
                <h3>{{ name }}</h3>
                <p class="accent">{{ part || 'Músculo completo' }}</p>
                <p class="description">
                    {{
                        deep
                            ? 'El contorno discontinuo indica una proyección profunda.'
                            : 'Ubicación esquemática sobre la superficie.'
                    }}
                    El verde indica la selección.
                </p>
            </div>
            <div
                v-if="muscle.parts.length"
                class="parts"
                role="group"
                aria-label="Subdivisiones"
            >
                <button
                    v-for="item in ['', ...muscle.parts]"
                    :key="item"
                    type="button"
                    :aria-pressed="part === item"
                    @click="part = item"
                >
                    {{ item || 'Completo' }}
                </button>
            </div>
            <div
                v-if="assigned.length"
                class="parts"
                role="group"
                aria-label="Regiones asignadas"
            >
                <strong>Regiones asignadas</strong
                ><button
                    v-for="item in assigned"
                    :key="item"
                    type="button"
                    @click="select(item)"
                >
                    {{ item }}
                </button>
            </div>
            <a :href="section.source" target="_blank" rel="noopener noreferrer"
                >Referencia anatómica ↗</a
            >
        </div>
    </dialog>
</template>
<style scoped>
.atlas {
    margin: auto;
    color: #f5f6fa;
    background: #12151c;
    border: 1px solid #393f4b;
    border-radius: 21px;
    width: min(94vw, 620px);
    max-height: 92dvh;
    overflow: auto;
    overscroll-behavior: contain;
    text-align: left;
    font: 500 14px/1.4 system-ui;
}
.atlas::backdrop {
    background: #04070bd9;
}
.atlas header {
    position: sticky;
    top: 0;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 5px 16px;
    background: #181b22;
    border-bottom: 1px solid #303544;
    font-size: 16px;
}
.content {
    padding: 14px;
    display: grid;
    gap: 12px;
    grid-template-columns: minmax(0, 1fr);
}
.controls {
    display: grid;
    grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
    gap: 8px;
}
label {
    font-size: 12px;
    color: #c8cdd7;
    display: block;
    min-width: 0;
}
.atlas select {
    display: block;
    width: 100%;
    min-width: 0;
    border: 1px solid #3f4754;
    background: #202530;
    color: #fff;
    font-size: 16px;
    padding: 6px;
    border-radius: 10px;
    min-height: 44px;
    margin-top: 3px;
}
.stage {
    display: grid;
    grid-template-columns: 56% 44%;
    align-items: center;
    background: #181b22;
    border-radius: 16px;
    padding: 12px 4px;
}
.full {
    display: flex;
    align-items: end;
}
.full > div {
    width: 50%;
}
.closeup {
    contain: size;
    display: grid;
    grid-template-rows: minmax(0, 1fr) auto;
    border-left: 1px solid #333945;
    height: 100%;
    min-width: 0;
}
.closeup :deep(svg) {
    min-height: 0;
}
.stage span {
    display: block;
    font-size: 11px;
    text-align: center;
    color: #c8cdd7;
}
.atlas button {
    cursor: pointer;
    min-height: 44px;
    font-size: 13px;
}
.parts {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}
.parts strong {
    width: 100%;
    font-size: 12px;
}
.parts button {
    border: 1px solid #454a59;
    border-radius: 12px;
    padding: 6px 10px;
}
.parts button[aria-pressed='true'] {
    background: #c8ff00;
    color: #171c05;
    font-weight: 700;
}
.atlas h3 {
    font-size: 21px;
    font-weight: 750;
}
.accent,
.atlas a {
    color: #c8ff00;
}
.description,
.atlas a {
    margin-top: 4px;
    font-size: 12px;
}
.description {
    color: #b8c0d1;
}
</style>
