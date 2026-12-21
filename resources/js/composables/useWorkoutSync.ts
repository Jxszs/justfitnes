import { computed, onMounted, onUnmounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { change, show } from '@/routes/workouts';

export function operationId() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join(
        '',
    );
    return [
        hex.slice(0, 8),
        hex.slice(8, 12),
        hex.slice(12, 16),
        hex.slice(16, 20),
        hex.slice(20),
    ].join('-');
}
type Payload = { action: string; set?: number; [key: string]: unknown };
type Entry = Payload & { operation: string; sent: boolean };
type Draft = { version: number; queue: Entry[] };
export function useWorkoutSync(
    log: { id: number; user_id: number; version: number },
    restore: (item: Payload) => void,
) {
    const key = 'justfit:workout:' + log.user_id + ':' + log.id;
    const draft = ref<Draft>({ version: log.version, queue: [] });
    const busy = ref(false),
        error = ref(''),
        conflict = ref(false),
        localFailed = ref(false);
    const pending = computed(() => draft.value.queue.length);
    const structural = (action: string) => !['set', 'notes'].includes(action);
    const locked = computed(
        () =>
            conflict.value ||
            draft.value.queue.some((e) => structural(e.action)),
    );
    const status = computed(() =>
        conflict.value
            ? 'Conflicto de versiones'
            : localFailed.value
              ? 'No se pudo guardar en el dispositivo'
              : busy.value
                ? 'Sincronizando…'
                : pending.value
                  ? 'Guardado local · pendiente de envío'
                  : 'Guardado en el servidor',
    );
    let timer: ReturnType<typeof setTimeout>,
        retry: ReturnType<typeof setInterval>;
    let alive = true;
    let last: string | null = null;
    function persist() {
        try {
            if (localStorage.getItem(key) !== last) {
                conflict.value = true;
                error.value =
                    'Otra pestaña modificó este borrador. Revisa los cambios antes de recargar.';
                return;
            }
            const next = pending.value ? JSON.stringify(draft.value) : null;
            if (next) localStorage.setItem(key, next);
            else localStorage.removeItem(key);
            last = next;
            localFailed.value = false;
        } catch {
            localFailed.value = true;
        }
    }
    function enqueue(payload: Payload) {
        if (locked.value) return;
        const items = draft.value.queue;
        const tail = items[items.length - 1];
        const entry = { ...payload, operation: operationId(), sent: false };
        if (
            tail &&
            !tail.sent &&
            !structural(payload.action) &&
            tail.action === payload.action &&
            tail.set === payload.set
        )
            items.splice(-1, 1, entry);
        else items.push(entry);
        error.value = '';
        persist();
        clearTimeout(timer);
        timer = setTimeout(
            flush,
            structural(payload.action) || payload.done ? 0 : 450,
        );
    }
    async function flush() {
        if (!alive || busy.value || conflict.value || !pending.value) return;
        if (!navigator.onLine) {
            error.value = 'Sin conexión. Reintentaremos al volver la señal.';
            return;
        }
        busy.value = true;
        try {
            while (alive && pending.value && !conflict.value) {
                const entry = draft.value.queue[0];
                entry.sent = true;
                persist();
                if (conflict.value) return;
                const token = document.cookie
                    .split('; ')
                    .find((c) => c.startsWith('XSRF-TOKEN='))
                    ?.slice(11);
                const response = await fetch(change.url(log.id), {
                    method: 'PATCH',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
                    },
                    body: JSON.stringify({
                        ...entry,
                        version: draft.value.version,
                    }),
                });
                if (!alive) return;
                if (response.status === 409 || response.status === 404) {
                    conflict.value = true;
                    error.value =
                        'Los datos del servidor cambiaron. Tus cambios locales no se han aplicado.';
                    return;
                }
                if (response.status === 422) {
                    const result = await response.json();
                    error.value = result.message;
                    draft.value.queue.shift();
                    if (structural(entry.action)) {
                        persist();
                        return;
                    }
                    // Keep the invalid draft until the affected field is corrected.
                    draft.value.queue = draft.value.queue.filter(
                        (e) => !structural(e.action),
                    );
                    if (
                        !draft.value.queue.some(
                            (e) =>
                                e.action === entry.action &&
                                e.set === entry.set,
                        )
                    ) {
                        const corrected = {
                            ...entry,
                            done: false,
                            sent: false,
                            operation: operationId(),
                        };
                        restore(corrected);
                        draft.value.queue.push(corrected);
                        persist();
                        return;
                    }
                    persist();
                    continue;
                }
                if (response.status === 401 || response.status === 419) {
                    error.value =
                        'La sesión de acceso caducó. Vuelve a iniciar sesión y abre el entrenamiento para enviar los cambios pendientes.';
                    return;
                }
                if (!response.ok) throw new Error();
                const ack = await response.json();
                if (ack.version !== draft.value.version + 1) {
                    conflict.value = true;
                    return;
                }
                draft.value.version = ack.version;
                draft.value.queue.shift();
                persist();
                error.value = '';
                if (structural(entry.action)) {
                    router.get(
                        show.url(log.id),
                        {},
                        {
                            preserveScroll: ['add', 'more', 'replace'].includes(
                                entry.action,
                            ),
                            replace: true,
                            preserveState: false,
                        },
                    );
                    return;
                }
            }
        } catch {
            error.value =
                'Sin confirmación del servidor. Se reintentará automáticamente.';
        } finally {
            busy.value = false;
        }
    }
    function download() {
        const url = URL.createObjectURL(
            new Blob([JSON.stringify(draft.value, null, 2)], {
                type: 'application/json',
            }),
        );
        const link = document.createElement('a');
        link.href = url;
        link.download = 'justfit-pendiente-' + log.id + '.json';
        link.click();
        URL.revokeObjectURL(url);
    }
    function reload() {
        if (
            !window.confirm(
                '¿Recargar desde el servidor? Los cambios locales pendientes de esta pestaña se descartarán.',
            )
        )
            return;
        if (localStorage.getItem(key) === last) localStorage.removeItem(key);
        window.location.reload();
    }
    onMounted(() => {
        try {
            last = localStorage.getItem(key);
            if (last) {
                const saved: Draft = JSON.parse(last);
                draft.value = saved;
                for (const item of saved.queue) restore(item);
            }
        } catch {
            localFailed.value = true;
        }
        window.addEventListener('online', flush);
        retry = setInterval(flush, 12000);
        void flush();
    });
    onUnmounted(() => {
        alive = false;
        clearTimeout(timer);
        clearInterval(retry);
        window.removeEventListener('online', flush);
    });
    return {
        enqueue,
        flush,
        status,
        busy,
        pending,
        error,
        locked,
        conflict,
        download,
        reload,
    };
}
