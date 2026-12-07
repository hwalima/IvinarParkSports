import { onBeforeUnmount, onMounted, ref } from 'vue';
import { estimate, sample } from '@/lib/judge/clock';
import type { Sample } from '@/lib/judge/clock';
import { time } from '@/routes/live';

/**
 * The server's clock for public pages (no sign-in), so a race clock on the
 * LED screen runs in step with the starter's pad.
 */
const local = (): number => performance.timeOrigin + performance.now();
const offset = ref(0);
let synced = false;

export async function syncServerClock(rounds = 5): Promise<void> {
    const samples: Sample[] = [];
    for (let i = 0; i < rounds; i++) {
        try {
            const t0 = local();
            const response = await fetch(time.url(), {
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });
            const t1 = local();
            if (!response.ok) {
                break;
            }
            samples.push(
                sample(
                    t0,
                    ((await response.json()) as { now: number }).now,
                    t1,
                ),
            );
        } catch {
            break;
        }
    }
    const result = estimate(samples);
    if (result) {
        offset.value = result.offset;
        synced = true;
    }
}

export function serverNow(): number {
    return Math.round(local() + offset.value);
}

/** A ref that ticks with the server's time, every `ms`. */
export function useServerNow(ms = 100) {
    const now = ref(serverNow());
    let timer: ReturnType<typeof setInterval> | null = null;
    let resync: ReturnType<typeof setInterval> | null = null;

    onMounted(() => {
        if (!synced) {
            void syncServerClock();
        }
        timer = setInterval(() => (now.value = serverNow()), ms);
        resync = setInterval(() => void syncServerClock(3), 5 * 60_000);
    });
    onBeforeUnmount(() => {
        if (timer) {
            clearInterval(timer);
        }
        if (resync) {
            clearInterval(resync);
        }
    });

    return now;
}

/** A race clock in tenths: 9.8, 1:02.4. */
export function raceClock(ms: number): string {
    const tenths = Math.max(0, Math.floor(ms / 100));
    const seconds = Math.floor(tenths / 10);
    const tail = `.${tenths % 10}`;
    if (seconds < 60) {
        return `${seconds}${tail}`;
    }

    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}${tail}`;
}
