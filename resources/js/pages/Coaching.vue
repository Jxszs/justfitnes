<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import CoachingPermissions from '@/components/CoachingPermissions.vue';
import { athlete, decide, invite, revoke } from '@/routes/coaching';
import { register, routines } from '@/routes';

type Permission = boolean | number;
type Proposal = {
    id: number;
    link: number;
    kind: 'routine' | 'move';
    title: string;
    note: string | null;
    status: string;
    coach: string;
    date?: string;
    from?: string;
    goal?: string | null;
    sessions?: {
        name: string;
        notes: string | null;
        rows: {
            name: string;
            variant: string | null;
            sets: number;
            min: number | null;
            max: number | null;
            weight: number | null;
            unit: string;
            seconds: number | null;
            rest: number | null;
            distance: number | null;
            distanceUnit: string;
            notes: string | null;
        }[];
    }[];
};
defineProps<{
    code: string;
    invitations: { id: number; name: string }[];
    sent: {
        id: number;
        status: string;
        invite_email: string | null;
        name: string | null;
        code: string | null;
    }[];
    coaches: {
        id: number;
        name: string;
        view_calendar: Permission;
        view_history: Permission;
        propose_plans: Permission;
    }[];
    proposals: Proposal[];
}>();
const channel = ref<'code' | 'email'>('code');
const inviteForm = useForm({ code: '', email: '' });
const registrationUrl = ref('');
onMounted(() => {
    registrationUrl.value = new URL(
        register.url(),
        window.location.origin,
    ).href;
});
const page = usePage();
const error = computed(
    () =>
        page.props.errors.proposal ||
        page.props.errors.date ||
        page.props.errors.action,
);
const busy = ref(false);
const names: Record<string, string> = {
    pending: 'Pendiente',
    accepted: 'Aprobada',
    declined: 'Rechazada',
    cancelled: 'Cancelada',
};
function submitInvite() {
    inviteForm
        .transform((data) =>
            channel.value === 'code'
                ? { code: data.code.trim().toUpperCase() }
                : { email: data.email.trim() },
        )
        .post(invite.url(), {
            preserveScroll: true,
            onSuccess: () => inviteForm.reset(),
        });
}
function remove(id: number, label: string) {
    if (window.confirm(label))
        router.delete(revoke.url(id), { preserveScroll: true });
}
function respond(p: Proposal, action: 'accept' | 'decline') {
    if (
        action === 'accept' &&
        !window.confirm(
            p.kind === 'routine'
                ? '¿Guardar una copia de esta rutina en tus borradores?'
                : '¿Aplicar el cambio de fecha a tu calendario?',
        )
    )
        return;
    router.patch(
        decide.url({ link: p.link, proposal: p.id }),
        { action },
        {
            preserveScroll: true,
            onStart: () => {
                busy.value = true;
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
}
function proposalTarget(
    row: NonNullable<Proposal['sessions']>[number]['rows'][number],
) {
    return [
        row.sets + (row.sets === 1 ? ' serie' : ' series'),
        row.min
            ? (row.max && row.max !== row.min
                  ? row.min + '–' + row.max
                  : row.min) + ' reps'
            : null,
        row.weight !== null ? row.weight + ' ' + row.unit : null,
        row.seconds ? row.seconds + ' s' : null,
        row.distance ? row.distance + ' ' + row.distanceUnit : null,
        row.rest ? row.rest + ' s de descanso' : null,
    ]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <Head title="Entrenamiento asesorado" />
    <div class="mx-auto w-full max-w-5xl space-y-5 p-4 md:p-8">
        <h1 class="jf-title text-3xl sm:text-5xl">Entrenamiento asesorado</h1>
        <section class="jf-card space-y-3">
            <h2 class="text-xl font-bold">Mi ID de JustFit</h2>
            <input
                aria-label="Mi ID de JustFit"
                class="w-full rounded-lg border bg-background p-2 font-mono sm:max-w-sm"
                readonly
                :value="code"
                @focus="($event.target as HTMLInputElement).select()"
            />
            <p class="text-sm text-muted-foreground">
                Comparte este ID con tu entrenador para que te envíe una
                invitación.
            </p>
        </section>
        <section v-if="invitations.length" class="jf-card space-y-4">
            <h2 class="text-xl font-bold">Invitaciones recibidas</h2>
            <article
                v-for="item in invitations"
                :key="item.id"
                class="space-y-3 border-t pt-3"
            >
                <h3 class="font-semibold">{{ item.name }}</h3>
                <CoachingPermissions :id="item.id" />
            </article>
        </section>
        <section v-if="coaches.length" class="jf-card space-y-4">
            <h2 class="text-xl font-bold">Mis entrenadores</h2>
            <article
                v-for="item in coaches"
                :key="item.id"
                class="space-y-3 border-t pt-3"
            >
                <div class="flex flex-wrap justify-between gap-3">
                    <h3 class="font-semibold">{{ item.name }}</h3>
                    <button
                        type="button"
                        class="jf-link"
                        @click="
                            remove(
                                item.id,
                                '¿Revocar el acceso de este entrenador?',
                            )
                        "
                    >
                        Revocar acceso
                    </button>
                </div>
                <CoachingPermissions :id="item.id" :current="item" />
            </article>
        </section>
        <section v-if="proposals.length" class="jf-card space-y-4">
            <h2 class="text-xl font-bold">Propuestas de mis entrenadores</h2>
            <p v-if="error" class="text-sm text-destructive" role="alert">
                {{ error }}
            </p>
            <article
                v-for="p in proposals"
                :key="p.id"
                class="space-y-3 border-t pt-3"
            >
                <h3 class="font-semibold">
                    {{ p.title }} · {{ names[p.status] }}
                </h3>
                <p class="text-sm text-muted-foreground">{{ p.coach }}</p>
                <p v-if="p.note" class="wrap-anywhere whitespace-pre-wrap">
                    {{ p.note }}
                </p>
                <p v-if="p.kind === 'move'">
                    Mover del {{ p.from }} al {{ p.date }}.
                </p>
                <details v-else class="space-y-2">
                    <summary class="cursor-pointer font-medium">
                        Revisar ejercicios y objetivos
                    </summary>
                    <p v-if="p.goal">{{ p.goal }}</p>
                    <div
                        v-for="(session, si) in p.sessions"
                        :key="si"
                        class="rounded-lg border p-3"
                    >
                        <strong>{{ session.name }}</strong>
                        <p v-if="session.notes" class="text-sm wrap-anywhere">
                            {{ session.notes }}
                        </p>
                        <ul class="space-y-1 text-sm">
                            <li v-for="(row, ri) in session.rows" :key="ri">
                                {{ row.name
                                }}{{ row.variant ? ' · ' + row.variant : '' }} ·
                                {{ proposalTarget(row) }}
                                <span
                                    v-if="row.notes"
                                    class="block wrap-anywhere text-muted-foreground"
                                    >{{ row.notes }}</span
                                >
                            </li>
                        </ul>
                    </div>
                </details>
                <div v-if="p.status === 'pending'" class="flex flex-wrap gap-3">
                    <button
                        type="button"
                        class="jf-action"
                        :disabled="busy"
                        @click="respond(p, 'accept')"
                    >
                        {{
                            p.kind === 'routine'
                                ? 'Aprobar como borrador'
                                : 'Aprobar cambio de fecha'
                        }}
                    </button>
                    <button
                        type="button"
                        class="jf-link"
                        :disabled="busy"
                        @click="respond(p, 'decline')"
                    >
                        Rechazar propuesta
                    </button>
                </div>
                <Link
                    v-if="p.kind === 'routine' && p.status === 'accepted'"
                    :href="routines()"
                    class="jf-link"
                    >Ver mis rutinas</Link
                >
            </article>
        </section>
        <section class="jf-card space-y-4">
            <h2 class="text-xl font-bold">Invitar a un deportista</h2>
            <form class="space-y-3" @submit.prevent="submitInvite">
                <label class="block max-w-md space-y-1">
                    <span class="block font-semibold">Tipo de invitación</span>
                    <select
                        v-model="channel"
                        class="w-full rounded-lg border bg-background p-2"
                        @change="inviteForm.clearErrors()"
                    >
                        <option value="code">
                            Tiene cuenta · usar ID de JustFit
                        </option>
                        <option value="email">
                            Aún no tiene cuenta · reservar por correo
                        </option>
                    </select>
                </label>
                <label
                    v-if="channel === 'code'"
                    class="block max-w-md space-y-1"
                >
                    <span class="block font-semibold"
                        >ID de JustFit del deportista</span
                    >
                    <input
                        v-model="inviteForm.code"
                        class="w-full rounded-lg border bg-background p-2"
                        required
                        maxlength="26"
                    />
                </label>
                <template v-else>
                    <label class="block max-w-md space-y-1">
                        <span class="block font-semibold"
                            >Correo del futuro deportista</span
                        >
                        <input
                            v-model="inviteForm.email"
                            type="email"
                            class="w-full rounded-lg border bg-background p-2"
                            required
                            maxlength="254"
                        />
                    </label>
                    <p class="text-sm text-muted-foreground">
                        Comparte el enlace de registro. La persona verá la
                        invitación en JustFit al verificar ese mismo correo. La
                        invitación vence en siete días.
                    </p>
                    <input
                        v-if="registrationUrl"
                        aria-label="Enlace de registro"
                        readonly
                        :value="registrationUrl"
                        class="w-full max-w-md rounded-lg border bg-background p-2"
                        @focus="($event.target as HTMLInputElement).select()"
                    />
                </template>
                <p
                    v-if="inviteForm.errors.code || inviteForm.errors.email"
                    class="text-sm text-destructive"
                    role="alert"
                >
                    {{ inviteForm.errors.code || inviteForm.errors.email }}
                </p>
                <button class="jf-action" :disabled="inviteForm.processing">
                    Crear invitación
                </button>
                <p v-if="inviteForm.recentlySuccessful" role="status">
                    Revisa el estado en tus deportistas e invitaciones.
                </p>
            </form>
        </section>
        <section v-if="sent.length" class="jf-card space-y-3">
            <h2 class="text-xl font-bold">Mis deportistas e invitaciones</h2>
            <div
                v-for="item in sent"
                :key="item.id"
                class="flex flex-wrap items-center justify-between gap-3 border-t py-3"
            >
                <Link
                    v-if="item.status === 'active'"
                    class="jf-link font-semibold"
                    :href="athlete(item.id)"
                    >{{ item.name }}</Link
                >
                <span v-else class="wrap-anywhere"
                    >{{ item.invite_email || item.code || 'Deportista' }} ·
                    Pendiente</span
                >
                <button
                    type="button"
                    class="jf-link"
                    @click="
                        remove(
                            item.id,
                            item.status === 'active'
                                ? '¿Finalizar este vínculo?'
                                : '¿Cancelar esta invitación?',
                        )
                    "
                >
                    {{
                        item.status === 'active'
                            ? 'Finalizar vínculo'
                            : 'Cancelar invitación'
                    }}
                </button>
            </div>
        </section>
    </div>
</template>
