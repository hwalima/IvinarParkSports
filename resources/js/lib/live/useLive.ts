import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { Ref } from 'vue';
import { listen, onConnectionChange } from './echo';

export type LiveStatus = 'live' | 'polling' | 'offline';

type Options = {
    /** Fetch fresh data. Throw (or reject) when the network fails. */
    refresh: () => Promise<void>;
    /** Public channels to listen on, and the broadcast names to react to. */
    channels: () => string[];
    events: string[];
    /** Whether the server has a socket at all. */
    socket: boolean;
    /** Poll every … ms when there is no socket. */
    pollMs: () => number;
    /** With a socket, a slow safety poll in case a ping was missed. */
    safetyMs?: number;
};

/**
 * Keeps a page current: a live ping makes it refresh at once; without a
 * socket (shared hosting, or a dropped connection) it polls. It also
 * refreshes when the tab comes back into view or the network returns.
 */
export function useLive(options: Options): {
    status: Ref<LiveStatus>;
    refreshNow: () => void;
} {
    const status = ref<LiveStatus>('polling');
    const connected = ref(false);
    let timer: ReturnType<typeof setTimeout> | null = null;
    let debounce: ReturnType<typeof setTimeout> | null = null;
    let running = false;
    let again = false;
    let stopped = false;
    // Channel listeners are swapped when the channels change; the
    // connection watcher lives as long as the page.
    const listeners: (() => void)[] = [];
    let unwatch: (() => void) | null = null;

    const schedule = () => {
        if (stopped) {
            return;
        }
        if (timer) {
            clearTimeout(timer);
        }
        const wait = connected.value
            ? (options.safetyMs ?? 30_000)
            : options.pollMs();
        timer = setTimeout(() => void tick(), wait);
    };

    const tick = async () => {
        if (running) {
            again = true;

            return;
        }
        running = true;
        try {
            await options.refresh();
            status.value = connected.value ? 'live' : 'polling';
        } catch {
            status.value = 'offline';
        } finally {
            running = false;
            if (again) {
                again = false;
                void tick();
            } else {
                schedule();
            }
        }
    };

    const refreshNow = () => {
        if (debounce) {
            clearTimeout(debounce);
        }
        // Pings come in bursts (every watch, every attempt): batch them.
        debounce = setTimeout(() => void tick(), 200);
    };

    const subscribe = async () => {
        while (listeners.length) {
            listeners.pop()?.();
        }
        if (!options.socket) {
            return;
        }
        for (const event of options.events) {
            const leave = await listen(options.channels(), event, refreshNow);
            if (stopped) {
                leave();

                return;
            }
            listeners.push(leave);
        }
    };

    const onVisible = () => {
        if (document.visibilityState === 'visible') {
            refreshNow();
        }
    };

    onMounted(async () => {
        document.addEventListener('visibilitychange', onVisible);
        window.addEventListener('online', refreshNow);
        schedule();
        if (options.socket) {
            unwatch = await onConnectionChange((value) => {
                const was = connected.value;
                connected.value = value;
                if (status.value !== 'offline') {
                    status.value = value ? 'live' : 'polling';
                }
                if (value && !was) {
                    // Anything missed while disconnected.
                    refreshNow();
                }
                schedule();
            });
            if (stopped) {
                unwatch();

                return;
            }
            await subscribe();
        }
    });

    watch(
        () => options.channels().join(','),
        () => void subscribe(),
    );

    onBeforeUnmount(() => {
        stopped = true;
        if (timer) {
            clearTimeout(timer);
        }
        if (debounce) {
            clearTimeout(debounce);
        }
        document.removeEventListener('visibilitychange', onVisible);
        window.removeEventListener('online', refreshNow);
        unwatch?.();
        while (listeners.length) {
            listeners.pop()?.();
        }
    });

    return { status, refreshNow };
}

/** GET JSON from a public endpoint, no caching. */
export async function getJson<T>(url: string): Promise<T> {
    const response = await fetch(url, {
        cache: 'no-store',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
    });
    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    return (await response.json()) as T;
}
