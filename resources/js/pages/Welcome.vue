<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowUpRight } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import { login, dashboard, register } from '@/routes';
defineProps<{ canRegister: boolean }>();
const page = usePage();
</script>
<template>
    <Head title="Bienvenida" />
    <main
        class="relative isolate flex min-h-svh flex-col overflow-hidden bg-zinc-950 px-[7vw] py-8 text-white"
    >
        <div class="jf-stripes absolute inset-0 -z-10"></div>
        <header class="flex items-center gap-2"><AppLogo /></header>
        <section class="my-auto py-12">
            <h1 class="jf-title text-[clamp(1.65rem,5.9vw,6.5rem)]">
                Planifica con estructura.<br />Entrena con libertad.<br /><span
                    class="text-[var(--lime)]"
                    >Progresa con datos.</span
                >
            </h1>
            <p class="mt-7 max-w-lg text-lg text-zinc-300">
                Organiza tus rutinas, registra tus entrenamientos y sigue tu
                evolución desde cualquier dispositivo.
            </p>
            <div class="mt-9 flex flex-wrap gap-4">
                <Link
                    v-if="page.props.auth.user"
                    class="jf-action"
                    :href="dashboard()"
                    >Ir a mi panel <ArrowUpRight
                /></Link>
                <template v-else
                    ><Link class="jf-action" :href="login()"
                        >Iniciar sesión <ArrowUpRight
                    /></Link>
                    <Link
                        v-if="canRegister"
                        class="rounded-lg border border-zinc-600 px-6 py-4 font-bold hover:bg-white/10"
                        :href="register()"
                        >Crear cuenta</Link
                    ></template
                >
            </div>
        </section>
    </main>
</template>
