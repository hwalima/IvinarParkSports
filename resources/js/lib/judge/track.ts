import { liveQuery } from 'dexie';
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { snapshot as snapshotRoute } from '@/routes/track';
import { clock } from './clock';
import type { AthleteChange, OutboxItem, WorkerStatus } from './outbox';
import { db, dismiss, enqueue, worker } from './outbox';
import type { HandRule, TrackStatus } from './timing';
import { formatTime, official, parseTime, rankTrack, roundUp } from './timing';

export type TrackAthlete = {
    id: number;
    lane: number | null;
    position: number;
    bib: number | null;
    name: string;
    school: string;
    withdrawn: boolean;
};

export type HandTimeRow = {
    uuid: string;
    target: 'lane' | 'place';
    target_no: number;
    watch_no: number;
    at: number | null;
    elapsed: number | null;
    void: boolean;
    pending?: boolean;
};

export type PerformanceRow = {
    uuid: string;
    athlete: number;
    status: TrackStatus;
    dq_rule: string | null;
    warned: boolean;
    time: number | null;
    pending?: boolean;
};

export type TrackSettings = {
    code: string;
    wind: boolean;
    relay: boolean;
    mode: 'lane' | 'place';
    watches: number;
    lanes: number[];
};

export type StartRow = {
    uuid: string;
    at: number;
    source: string;
    pending?: boolean;
};

export type ResultRow = {
    athlete: number;
    lane: number | null;
    target: number | null;
    watches: (number | null)[];
    hand: number | null;
    rule: HandRule;
    manual: boolean;
    time: number | null;
    status: TrackStatus;
    place: number | null;
    warned: boolean;
    dq_rule: string | null;
};

export type TrackSnapshot = {
    unit: {
        id: number;
        number: number;
        label: string;
        heats: number;
        status: string;
        status_label: string;
        accepts_results: boolean;
        seq: number;
        title: string;
        item_id: number;
        event: { id: number; name: string };
        scheduled_at: string | null;
    };
    settings: TrackSettings;
    athletes: TrackAthlete[];
    start: StartRow | null;
    recalls: number;
    hand_times: HandTimeRow[];
    performances: PerformanceRow[];
    wind: string | null;
    finish: number[];
    results: ResultRow[];
};

/** The longest race we time: six hours, as on the server. */
const MAX_MS = 6 * 3600 * 1000;

const watchKey = (t: { target: string; target_no: number; watch_no: number }) =>
    `${t.target}:${t.target_no}:${t.watch_no}`;

/** How long a watch ran: a typed reading, or its stop minus the START. */
export function elapsed(
    time: Pick<HandTimeRow, 'at' | 'elapsed'>,
    start: Pick<StartRow, 'at'> | null,
): number | null {
    if (time.elapsed !== null) {
        return time.elapsed;
    }
    if (time.at === null || start === null) {
        return null;
    }
    const ms = time.at - start.at;

    return ms > 0 && ms < MAX_MS ? ms : null;
}

/**
 * The live state of one heat on this device: the server's last snapshot
 * with this device's unsent changes laid over it. Mirrors
 * App\Results\TrackResults::results so times and places show offline.
 */
export function useTrack(initial: TrackSnapshot) {
    const snap = shallowRef<TrackSnapshot>(initial);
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
                snapshot?: TrackSnapshot;
            };
            if (body.changed && body.snapshot) {
                snap.value = body.snapshot;
            }
            lastSync.value = Date.now();
        } catch {
            // The next poll tries again.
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
        clock.start();
        // Races move fast: a timekeeper waiting for the gun needs the START
        // within a couple of seconds.
        poll = setInterval(() => void refresh(), 2000);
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

    const settings = computed(() => snap.value.settings);
    const athletes = computed(
        () => new Map(snap.value.athletes.map((a) => [a.id, a])),
    );

    /** The START that counts, with unsent starts and recalls applied. */
    const start = computed<StartRow | null>(() => {
        let current: StartRow | null = snap.value.start;
        for (const item of pending.value) {
            if (item.type === 'start' && current === null) {
                current = {
                    uuid: item.uuid,
                    at: item.at,
                    source: item.source ?? 'button',
                    pending: true,
                };
            } else if (
                item.type === 'recall' &&
                current !== null &&
                item.start === current.uuid
            ) {
                current = null;
            }
        }

        return current;
    });

    const recalls = computed(
        () =>
            snap.value.recalls +
            pending.value.filter((item) => item.type === 'recall').length,
    );

    /** Current watch in every slot, unsent stops and clears included. */
    const handTimes = computed<Map<string, HandTimeRow>>(() => {
        const slots = new Map<string, HandTimeRow>();
        for (const time of snap.value.hand_times) {
            slots.set(watchKey(time), time);
        }
        for (const item of pending.value) {
            if (item.type !== 'stop') {
                continue;
            }
            if (item.void) {
                slots.delete(watchKey(item));
                continue;
            }
            slots.set(watchKey(item), {
                uuid: item.uuid,
                target: item.target,
                target_no: item.target_no,
                watch_no: item.watch_no,
                at: item.at ?? null,
                elapsed: item.time ? parseTime(item.time) : null,
                void: false,
                pending: true,
            });
        }

        return slots;
    });

    const performances = computed<Map<number, PerformanceRow>>(() => {
        const rows = new Map<number, PerformanceRow>();
        for (const row of snap.value.performances) {
            rows.set(row.athlete, row);
        }
        for (const item of pending.value) {
            if (item.type !== 'athlete') {
                continue;
            }
            rows.set(item.athlete, {
                uuid: item.uuid,
                athlete: item.athlete,
                status: item.status,
                dq_rule: item.dq_rule ?? null,
                warned: item.warned ?? false,
                time: item.time ? parseTime(item.time) : null,
                pending: true,
            });
        }

        return rows;
    });

    const wind = computed<string | null>(() => {
        const change = [...pending.value]
            .reverse()
            .find((item) => item.type === 'wind');

        return change && change.type === 'wind'
            ? change.wind || null
            : snap.value.wind;
    });

    const finish = computed<number[]>(() => {
        const change = [...pending.value]
            .reverse()
            .find((item) => item.type === 'finish');

        return change && change.type === 'finish'
            ? change.order
            : snap.value.finish;
    });

    const results = computed<ResultRow[]>(() => {
        const mode = settings.value.mode;
        const byTarget = new Map<number, Map<number, number | null>>();
        for (const time of handTimes.value.values()) {
            if (
                time.target !== mode ||
                time.watch_no > settings.value.watches
            ) {
                continue;
            }
            const watches = byTarget.get(time.target_no) ?? new Map();
            watches.set(time.watch_no, elapsed(time, start.value));
            byTarget.set(time.target_no, watches);
        }

        const placeOf = new Map(finish.value.map((id, i) => [id, i]));
        const rows: Record<
            string,
            { status: TrackStatus; time: number | null }
        > = {};
        const details = new Map<number, ResultRow>();

        for (const athlete of snap.value.athletes) {
            const target =
                mode === 'lane'
                    ? athlete.lane
                    : placeOf.has(athlete.id)
                      ? (placeOf.get(athlete.id) ?? 0) + 1
                      : null;
            const watches = Array.from(
                { length: settings.value.watches },
                (_, i) =>
                    target === null
                        ? null
                        : (byTarget.get(target)?.get(i + 1) ?? null),
            );
            const hand = official(watches);
            const performance = performances.value.get(athlete.id);
            // A time typed by hand is read up to the tenth, like a watch.
            const time =
                performance?.time !== null && performance?.time !== undefined
                    ? roundUp(performance.time)
                    : hand.time;
            const status = performance?.status ?? 'ok';
            rows[String(athlete.id)] = { status, time };
            details.set(athlete.id, {
                athlete: athlete.id,
                lane: athlete.lane,
                target,
                watches,
                hand: hand.time,
                rule: hand.rule,
                manual: (performance?.time ?? null) !== null,
                time: status === 'ok' ? time : null,
                status,
                place: null,
                warned: performance?.warned ?? false,
                dq_rule: performance?.dq_rule ?? null,
            });
        }

        return rankTrack(
            rows,
            finish.value.map((id) => String(id)),
        ).map((row) => ({
            ...(details.get(Number(row.key)) as ResultRow),
            place: row.place,
        }));
    });

    /* ---------------------------------------------------------------- */
    /* Changes                                                            */
    /* ---------------------------------------------------------------- */

    async function startRace(at: number): Promise<void> {
        await enqueue(unitId, { type: 'start', at, source: 'button' });
    }

    async function recall(): Promise<void> {
        if (start.value) {
            await enqueue(unitId, { type: 'recall', start: start.value.uuid });
        }
    }

    function watch(
        target: 'lane' | 'place',
        targetNo: number,
        watchNo: number,
    ): HandTimeRow | undefined {
        return handTimes.value.get(
            watchKey({ target, target_no: targetNo, watch_no: watchNo }),
        );
    }

    async function stopWatch(
        target: 'lane' | 'place',
        targetNo: number,
        watchNo: number,
        value: { at: number } | { time: string } | { void: true },
    ): Promise<void> {
        await enqueue(unitId, {
            type: 'stop',
            target,
            target_no: targetNo,
            watch_no: watchNo,
            ...value,
            supersedes: watch(target, targetNo, watchNo)?.uuid ?? null,
        });
    }

    async function setAthlete(
        athlete: number,
        patch: Partial<Omit<AthleteChange, 'type' | 'athlete' | 'supersedes'>>,
    ): Promise<void> {
        const current = performances.value.get(athlete);
        await enqueue(unitId, {
            type: 'athlete',
            athlete,
            status: patch.status ?? current?.status ?? 'ok',
            dq_rule:
                patch.dq_rule !== undefined
                    ? patch.dq_rule
                    : (current?.dq_rule ?? null),
            warned: patch.warned ?? current?.warned ?? false,
            time:
                patch.time !== undefined
                    ? patch.time
                    : current?.time !== null && current?.time !== undefined
                      ? formatTime(current.time, 3)
                      : null,
            supersedes: current?.uuid ?? null,
        });
    }

    async function setWind(value: string): Promise<void> {
        await enqueue(unitId, { type: 'wind', wind: value });
    }

    async function setFinish(order: number[]): Promise<void> {
        await enqueue(unitId, { type: 'finish', order });
    }

    return {
        snap,
        settings,
        athletes,
        start,
        recalls,
        handTimes,
        performances,
        wind,
        finish,
        results,
        pending,
        problems,
        status,
        online,
        lastSync,
        refresh,
        dismiss,
        retry: () => worker.kick(),
        watch,
        startRace,
        recall,
        stopWatch,
        setAthlete,
        setWind,
        setFinish,
    };
}

export type TrackPad = ReturnType<typeof useTrack>;
