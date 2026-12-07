import { liveQuery } from 'dexie';
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import type { Ref } from 'vue';
import { snapshot as snapshotRoute } from '@/routes/judge';
import type { AttemptChange, OutboxItem, WorkerStatus } from './outbox';
import { db, dismiss, enqueue, worker } from './outbox';
import type { HAttempt, HPlan, HRow, VPlan, VRecord, VRow } from './ranking';
import {
    planHorizontal,
    planVertical,
    rankHorizontal,
    rankVertical,
    suggestNext,
} from './ranking';

export type Athlete = {
    id: number;
    position: number;
    bib: number | null;
    name: string;
    school: string;
    withdrawn: boolean;
    /** Withdrawn or DNS from the call room: ranked, never called up (blueprint 05 §9). */
    absent?: boolean;
};

export type Attempt = {
    uuid: string;
    athlete: number;
    round: number;
    height: number;
    attempt_no: number;
    result: string;
    mark_raw: string | null;
    mark: number | null;
    wind: string | number | null;
    version?: number;
    entered_at?: string | null;
    pending?: boolean;
};

export type FieldSettings = {
    kind: 'horizontal' | 'vertical';
    code: string;
    wind: boolean;
    rounds: number;
    cut: number;
    finalists: number;
    start_height: number;
    increment: number;
    jump_off: boolean;
    heights: number[];
    range: [number, number];
};

export type Snapshot = {
    unit: {
        id: number;
        number: number;
        flights: number;
        status: string;
        status_label: string;
        accepts_results: boolean;
        seq: number;
        title: string;
        item_id: number;
        event: { id: number; name: string };
        scheduled_at: string | null;
    };
    settings: FieldSettings;
    athletes: Athlete[];
    attempts: Attempt[];
};

/** "7.45" or "745cm" to mm, as App\Support\Marks::parse does. */
export function parseLength(raw: string): number | null {
    const value = raw
        .trim()
        .toLowerCase()
        .replace(/,/g, '.')
        .replace(/\s/g, '');
    let match = value.match(/^(\d{1,3}(?:\.\d{1,3})?)m?$/);
    if (match) {
        const mm = Math.round(parseFloat(match[1]) * 1000);

        return mm > 0 ? mm : null;
    }

    match = value.match(/^(\d{1,5})cm$/);

    return match ? Number(match[1]) * 10 || null : null;
}

/** 7450 → "7.45". */
export function metres(mm: number | null | undefined): string {
    return mm === null || mm === undefined ? '' : (mm / 1000).toFixed(2);
}

const slotKey = (a: {
    athlete: number;
    round?: number;
    height?: number;
    attempt_no?: number;
}) => `${a.athlete}:${a.round ?? 0}:${a.height ?? 0}:${a.attempt_no ?? 1}`;

/**
 * The live state of one flight on this pad: the server's last snapshot with
 * this device's unsent changes laid over it.
 */
export function usePad(initial: Snapshot) {
    const snap = shallowRef<Snapshot>(initial);
    const queue = ref<OutboxItem[]>([]);
    const status = ref<WorkerStatus>(worker.current());
    const online = ref(navigator.onLine);
    const lastSync = ref<number | null>(Date.now());
    const unitId = initial.unit.id;

    let subscription: { unsubscribe: () => void } | null = null;
    let stop: (() => void) | null = null;
    let poll: ReturnType<typeof setInterval> | null = null;

    async function refresh(force = false): Promise<void> {
        if (!navigator.onLine) {
            return;
        }

        try {
            const response = await fetch(
                snapshotRoute.url(unitId, {
                    query: force ? {} : { seq: snap.value.unit.seq },
                }),
                {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                },
            );
            if (!response.ok) {
                return;
            }
            const body = (await response.json()) as {
                changed: boolean;
                snapshot?: Snapshot;
            };
            if (body.changed && body.snapshot) {
                snap.value = body.snapshot;
            }
            lastSync.value = Date.now();
        } catch {
            // Offline or the server is busy: the next poll tries again.
        }
    }

    const setOnline = () => {
        online.value = navigator.onLine;
    };

    onMounted(() => {
        subscription = liveQuery(() =>
            db.outbox.where('unit').equals(unitId).sortBy('created'),
        ).subscribe({
            next: (items) => {
                queue.value = items;
            },
        });
        stop = worker.on((next, seqs) => {
            status.value = next;
            const seq = seqs[unitId];
            if (seq !== undefined && seq !== snap.value.unit.seq) {
                void refresh();
            }
        });
        worker.start();
        poll = setInterval(() => void refresh(), 4000);
        window.addEventListener('online', setOnline);
        window.addEventListener('offline', setOnline);
    });

    onBeforeUnmount(() => {
        subscription?.unsubscribe();
        stop?.();
        if (poll) {
            clearInterval(poll);
        }
        window.removeEventListener('online', setOnline);
        window.removeEventListener('offline', setOnline);
    });

    const pending = computed(() =>
        queue.value.filter((item) => item.state === 'pending'),
    );
    const problems = computed(() =>
        queue.value.filter((item) => item.state !== 'pending'),
    );

    const heights = computed<number[]>(() => {
        const change = [...pending.value]
            .reverse()
            .find((item) => item.type === 'heights');

        return change && change.type === 'heights'
            ? change.heights
            : snap.value.settings.heights;
    });

    /** Current attempt in every slot, unsent changes included. */
    const attempts = computed<Attempt[]>(() => {
        const slots = new Map<string, Attempt>();
        for (const attempt of snap.value.attempts) {
            slots.set(slotKey(attempt), attempt);
        }

        for (const item of pending.value) {
            if (item.type !== 'attempt') {
                continue;
            }
            slots.set(slotKey(item), {
                uuid: item.uuid,
                athlete: item.athlete,
                round: item.round ?? 0,
                height: item.height ?? 0,
                attempt_no: item.attempt_no ?? 1,
                result: item.result,
                mark_raw: item.mark ?? null,
                mark: item.mark ? parseLength(item.mark) : null,
                wind: item.wind ?? null,
                entered_at: item.entered_at,
                pending: true,
            });
        }

        return [...slots.values()].filter(
            (attempt) => attempt.result !== 'void',
        );
    });

    const order = computed(() =>
        snap.value.athletes.map((athlete) => String(athlete.id)),
    );
    /** The competition order skips absent athletes; the ranking keeps them. */
    const present = computed(() =>
        snap.value.athletes
            .filter((athlete) => !athlete.absent)
            .map((athlete) => String(athlete.id)),
    );
    const athletes = computed(
        () =>
            new Map(
                snap.value.athletes.map((athlete) => [athlete.id, athlete]),
            ),
    );

    /** Horizontal: athlete id → attempts by round (index 0 = round 1). */
    const series = computed<Record<string, HAttempt[]>>(() => {
        const out: Record<string, HAttempt[]> = Object.fromEntries(
            order.value.map((key) => [key, []]),
        );
        for (const attempt of attempts.value) {
            const list = (out[String(attempt.athlete)] ??= []);
            list[attempt.round - 1] =
                attempt.result === 'mark'
                    ? (attempt.mark ?? 0)
                    : (attempt.result as HAttempt);
        }
        for (const key of Object.keys(out)) {
            out[key] = Array.from(out[key], (value) => value ?? null);
        }

        return out;
    });

    /** Vertical: athlete id → height → "XO". */
    const records = computed<Record<string, VRecord>>(() => {
        const out: Record<string, VRecord> = Object.fromEntries(
            order.value.map((key) => [key, {}]),
        );
        const sorted = [...attempts.value].sort(
            (a, b) => a.height - b.height || a.attempt_no - b.attempt_no,
        );
        for (const attempt of sorted) {
            const record = (out[String(attempt.athlete)] ??= {});
            record[attempt.height] =
                (record[attempt.height] ?? '') + attempt.result;
        }

        return out;
    });

    const settings = computed(() => snap.value.settings);
    const vertical = computed(() => settings.value.kind === 'vertical');

    const horizontalRanking = computed<HRow[]>(() =>
        rankHorizontal(series.value),
    );
    const horizontalPlan = computed<HPlan>(() =>
        planHorizontal(
            present.value,
            series.value,
            settings.value.rounds,
            settings.value.cut,
            settings.value.finalists,
        ),
    );
    const verticalRanking = computed<VRow[]>(() =>
        rankVertical(heights.value, records.value, settings.value.jump_off),
    );
    const verticalPlan = computed<VPlan>(() =>
        planVertical(present.value, heights.value, records.value),
    );
    const nextHeight = computed(() =>
        suggestNext(
            heights.value,
            settings.value.start_height,
            settings.value.increment,
        ),
    );

    function slot(
        athlete: number,
        round: number,
        height = 0,
        attemptNo = 1,
    ): Attempt | undefined {
        return attempts.value.find(
            (a) =>
                a.athlete === athlete &&
                a.round === round &&
                a.height === height &&
                a.attempt_no === attemptNo,
        );
    }

    /** Includes voided slots, so a removed attempt can be written again. */
    function rawSlot(key: string): Attempt | undefined {
        const fromQueue = [...pending.value]
            .reverse()
            .find((item) => item.type === 'attempt' && slotKey(item) === key);
        if (fromQueue && fromQueue.type === 'attempt') {
            return {
                uuid: fromQueue.uuid,
                result: fromQueue.result,
            } as Attempt;
        }

        return snap.value.attempts.find((a) => slotKey(a) === key);
    }

    async function record(
        change: Omit<AttemptChange, 'type' | 'supersedes'>,
    ): Promise<void> {
        // A change names the attempt it replaces, so the server can spot
        // two pads correcting the same attempt.
        const existing = rawSlot(slotKey(change));
        await enqueue(unitId, {
            type: 'attempt',
            ...change,
            supersedes: existing?.uuid ?? null,
        });
    }

    async function setHeights(list: number[]): Promise<void> {
        await enqueue(unitId, {
            type: 'heights',
            heights: [...new Set(list)].sort((a, b) => a - b),
        });
    }

    return {
        snap,
        settings,
        vertical,
        athletes,
        attempts,
        heights,
        series,
        records,
        horizontalRanking,
        horizontalPlan,
        verticalRanking,
        verticalPlan,
        nextHeight,
        pending,
        problems,
        status,
        online,
        lastSync: lastSync as Ref<number | null>,
        slot,
        record,
        setHeights,
        refresh,
        dismiss,
        retry: () => worker.kick(),
    };
}
