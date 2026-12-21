import { computed, onMounted, onUnmounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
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
import {
    combine,
    target,
    type Choice,
    type Payload,
    type Snapshot,
} from '@/lib/workoutMerge';
type Entry = Payload & { operation: string; sent: boolean };
type Draft = { version: number; base?: Snapshot; queue: Entry[] };
export function useWorkoutSync<T>(
    log: {
        id: number;
        user_id: number;
        version: number;
        last_synced_at: string | null;
    },
    initial: Snapshot,
    snapshot: (data: T) => Snapshot,
    restore: (item: Payload) => void,
) {
    const assetVersion = usePage().version ?? '';
    const key = 'justfit:workout:' + log.user_id + ':' + log.id;
    const draft = ref<Draft>({
        version: log.version,
        queue: [],
        base: initial,
    });
    const busy = ref(false),
        error = ref(''),
        conflict = ref(false),
        localFailed = ref(false);
    const pending = computed(() => draft.value.queue.length);
    const structural = (action: string) => !['set', 'notes'].includes(action);
    const online = ref(true);
    const lastSync = ref(
        log.last_synced_at
            ? new Date(
                  log.last_synced_at.replace(' ', 'T') + 'Z',
              ).toLocaleString()
            : '',
    );
    const choices = ref<Choice[]>([]);
    let remote: Snapshot | undefined;
    let remoteVersion = 0;
    let refresh = false;
    let device = operationId();
    const reviewing = ref(false);
    function connectivity() {
        online.value = navigator.onLine;
        if (online.value) void flush();
    }
    function otherTab(event: StorageEvent) {
        if (event.key !== key || localStorage.getItem(key) === last) return;
        conflict.value = true;
        choices.value = [];
        remote = undefined;
        error.value =
            'Otra pestaña cambió esta sesión. Abre la versión actual antes de continuar.';
    }
    function rebase() {
        if (!remote || !draft.value.base) return false;
        const latest = new Map<string, Entry>();
        for (const item of draft.value.queue)
            if (!structural(item.action)) latest.set(target(item), item);
        const next: Entry[] = [];
        for (const [id, item] of latest) {
            const base = draft.value.base[id];
            if (!base || !remote[id]) return false;
            const merged = combine(base, item, remote[id], choices.value);
            next.push({ ...merged, operation: operationId(), sent: false });
        }
        if (choices.value.some((c) => c.useLocal === undefined)) {
            conflict.value = true;
            error.value = 'Hay valores distintos en ambos dispositivos.';
            return false;
        }
        const final = choices.value.some(
            (c) => c.id === 'structure' && !c.useLocal,
        )
            ? []
            : draft.value.queue.filter((e) => structural(e.action));
        draft.value = {
            version: remoteVersion,
            base: remote,
            queue: [...next, ...final],
        };
        for (const item of Object.values(remote)) restore(item);
        for (const item of next) restore(item);
        remote = undefined;
        choices.value = [];
        conflict.value = false;
        error.value = '';
        refresh = true;
        persist();
        return !conflict.value;
    }
    function resolve() {
        if (rebase()) {
            if (pending.value) void flush();
            else
                router.get(
                    show.url(log.id),
                    {},
                    {
                        replace: true,
                        preserveScroll: true,
                        preserveState: false,
                    },
                );
        }
    }
    async function reconcile() {
        reviewing.value = true;
        try {
            const response = await fetch(show.url(log.id), {
                headers: {
                    'X-Inertia': 'true',
                    'X-Inertia-Version': assetVersion,
                    Accept: 'text/html, application/xhtml+xml',
                },
                cache: 'no-store',
                signal: AbortSignal.timeout(15000),
            });
            if (!alive || conflict.value) return false;
            if (response.status === 409) {
                error.value =
                    'Hay una nueva versión de JustFit. Actualiza la página para continuar con tus cambios guardados.';
                return false;
            }
            if (!response.ok || !response.headers.has('X-Inertia'))
                throw new Error();
            const page = await response.json();
            if (!alive || conflict.value) return false;
            const current = page.props?.log;
            if (
                !current ||
                current.user_id !== log.user_id ||
                current.id !== log.id ||
                current.status !== 'in_progress' ||
                !draft.value.base
            ) {
                conflict.value = true;
                error.value =
                    'La sesión cambió de estado o falta la versión inicial. Descarga tus cambios para revisarlos en Historial.';
                return false;
            }
            remote = snapshot(page.props);
            remoteVersion = current.version;
            if (draft.value.queue.some((e) => structural(e.action))) {
                choices.value.push({
                    id: 'structure',
                    label: 'La sesión cambió antes de aplicar la última acción',
                    local: 'Mantener la acción pendiente',
                    remote: 'Omitir la acción pendiente',
                });
            }
            if (rebase()) return true;
            if (!conflict.value) {
                conflict.value = true;
                error.value =
                    'La serie ya no está disponible. Descarga tus cambios para revisarlos.';
                choices.value = [];
                remote = undefined;
            }
            return false;
        } finally {
            reviewing.value = false;
        }
    }
    const locked = computed(
        () =>
            reviewing.value ||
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
                    signal: AbortSignal.timeout(15000),
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
                    },
                    body: JSON.stringify({
                        ...entry,
                        device,
                        version: draft.value.version,
                    }),
                });
                if (!alive || conflict.value) return;
                if (response.status === 409) {
                    if (await reconcile()) continue;
                    return;
                }
                if (response.status === 404) {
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
                lastSync.value = new Date().toLocaleString();
                if (draft.value.base && !structural(entry.action))
                    draft.value.base[target(entry)] = { ...entry };
                draft.value.version = ack.version;
                draft.value.queue.shift();
                persist();
                error.value = '';
                if (structural(entry.action)) {
                    router.get(
                        show.url(log.id),
                        {},
                        {
                            preserveScroll: [
                                'add',
                                'more',
                                'replace',
                                'remove_set',
                            ].includes(entry.action),
                            replace: true,
                            preserveState: false,
                        },
                    );
                    return;
                }
            }
            if (refresh && alive && !pending.value)
                router.get(
                    show.url(log.id),
                    {},
                    {
                        replace: true,
                        preserveScroll: true,
                        preserveState: false,
                    },
                );
        } catch {
            error.value =
                'Sin confirmación del servidor. Se reintentará automáticamente.';
        } finally {
            busy.value = false;
        }
    }
    function download() {
        exportDraft(log.id, JSON.stringify(draft.value, null, 2));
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
            const deviceKey = 'justfit:device:' + log.user_id;
            device = localStorage.getItem(deviceKey) ?? device;
            if (!localStorage.getItem(deviceKey))
                localStorage.setItem(deviceKey, device);
            last = localStorage.getItem(key);
            if (last) {
                const saved: Draft = JSON.parse(last);
                if (
                    !Array.isArray(saved.queue) ||
                    !Number.isInteger(saved.version)
                )
                    throw new Error();
                draft.value = saved;
                for (const item of saved.queue) restore(item);
            }
        } catch {
            localFailed.value = true;
            if (last) {
                conflict.value = true;
                error.value =
                    'Borrador ilegible. Descárgalo en Inicio antes de descartarlo.';
            }
        }
        online.value = navigator.onLine;
        window.addEventListener('storage', otherTab);
        window.addEventListener('offline', connectivity);
        window.addEventListener('online', connectivity);
        retry = setInterval(flush, 12000);
        void flush();
    });
    onUnmounted(() => {
        alive = false;
        clearTimeout(timer);
        clearInterval(retry);
        window.removeEventListener('storage', otherTab);
        window.removeEventListener('offline', connectivity);
        window.removeEventListener('online', connectivity);
    });
    return {
        choices,
        resolve,
        online,
        lastSync,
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

export function exportDraft(id: number, raw: string) {
    const url = URL.createObjectURL(
        new Blob([raw], {
            type: 'application/json',
        }),
    );
    const link = document.createElement('a');
    link.href = url;
    link.download = 'justfit-pendiente-' + id + '.json';
    link.click();
    URL.revokeObjectURL(url);
}
