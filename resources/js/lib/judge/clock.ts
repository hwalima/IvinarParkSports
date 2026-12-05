import { ref } from 'vue';
import { time as timeRoute } from '@/routes';

/**
 * One clock for every pad (blueprint §12.1). The device asks the server for
 * its time about ten times, keeps the answers with the shortest round trip
 * and takes the median offset. It syncs again every minute, and the last
 * offset is kept on the device so a pad that loses the network still stops
 * watches on the server's time.
 */

export type Sample = { offset: number; rtt: number };

export function sample(t0: number, server: number, t1: number): Sample {
    return { offset: server - (t0 + t1) / 2, rtt: t1 - t0 };
}

export function estimate(samples: Sample[]): Sample | null {
    if (samples.length === 0) {
        return null;
    }
    const best = [...samples]
        .sort((a, b) => a.rtt - b.rtt)
        .slice(0, Math.max(1, Math.ceil(samples.length / 2)));
    const offsets = best.map((s) => s.offset).sort((a, b) => a - b);
    const mid = offsets.length >> 1;
    const offset =
        offsets.length % 2
            ? offsets[mid]
            : (offsets[mid - 1] + offsets[mid]) / 2;

    return {
        offset: Math.round(offset),
        rtt: Math.round(Math.max(...best.map((s) => s.rtt))),
    };
}

/** Local wall time that does not jump when the phone adjusts its clock. */
const local = (): number => performance.timeOrigin + performance.now();

const KEY = 'arena.clock';
const stored = (() => {
    try {
        return JSON.parse(localStorage.getItem(KEY) ?? 'null') as {
            offset: number;
            rtt: number;
            at: number;
        } | null;
    } catch {
        return null;
    }
})();

export const clock = {
    offset: ref<number>(stored?.offset ?? 0),
    rtt: ref<number | null>(stored?.rtt ?? null),
    syncedAt: ref<number | null>(stored?.at ?? null),
    syncing: ref(false),

    /** Milliseconds since the epoch on the server's clock. */
    now(): number {
        return Math.round(local() + this.offset.value);
    },

    async sync(rounds = 10): Promise<boolean> {
        if (this.syncing.value || !navigator.onLine) {
            return false;
        }
        this.syncing.value = true;
        const samples: Sample[] = [];
        try {
            for (let i = 0; i < rounds; i++) {
                const t0 = local();
                const response = await fetch(timeRoute.url(), {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                });
                const t1 = local();
                if (!response.ok) {
                    break;
                }
                const body = (await response.json()) as { now: number };
                samples.push(sample(t0, body.now, t1));
            }
        } catch {
            // Offline: keep the last offset.
        } finally {
            this.syncing.value = false;
        }

        const result = estimate(samples);
        if (result === null) {
            return false;
        }
        this.offset.value = result.offset;
        this.rtt.value = result.rtt;
        this.syncedAt.value = Date.now();
        localStorage.setItem(
            KEY,
            JSON.stringify({ ...result, at: this.syncedAt.value }),
        );

        return true;
    },

    timer: null as ReturnType<typeof setInterval> | null,

    start(): void {
        if (this.timer) {
            return;
        }
        void this.sync();
        this.timer = setInterval(() => void this.sync(), 60_000);
        window.addEventListener('online', () => void this.sync());
    },
};
