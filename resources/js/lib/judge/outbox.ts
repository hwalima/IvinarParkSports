import Dexie from 'dexie';
import type { Table } from 'dexie';
import { sync as syncRoute } from '@/routes/results';

/**
 * The judge pad's outbox (blueprint 04 §4, principle P2).
 *
 * Every change is written to IndexedDB on the device first, so a dropped
 * network or a closed tab loses nothing. A worker sends the queue in
 * batches, oldest first, and keeps trying with backoff. Each change has a
 * uuid, so the server accepts it at most once however often it is sent.
 */

export type OutboxState = 'pending' | 'conflict' | 'rejected';

export type AttemptChange = {
    type: 'attempt';
    athlete: number;
    round?: number;
    height?: number;
    attempt_no?: number;
    result: string;
    mark?: string;
    wind?: string;
    supersedes?: string | null;
};

export type HeightsChange = {
    type: 'heights';
    heights: number[];
};

/* Track (blueprint 05 §7). Times are ms on the server's clock. */
export type StartChange = {
    type: 'start';
    at: number;
    source?: 'button' | 'audio';
};

export type RecallChange = { type: 'recall'; start: string };

export type StopChange = {
    type: 'stop';
    target: 'lane' | 'place';
    target_no: number;
    watch_no: number;
    at?: number;
    time?: string;
    void?: boolean;
    supersedes?: string | null;
};

export type AthleteChange = {
    type: 'athlete';
    athlete: number;
    status: 'ok' | 'dns' | 'dnf' | 'dq';
    dq_rule?: string | null;
    warned?: boolean;
    time?: string | null;
    supersedes?: string | null;
};

export type WindChange = { type: 'wind'; wind: string };

export type FinishChange = { type: 'finish'; order: number[] };

export type TrackChange =
    | StartChange
    | RecallChange
    | StopChange
    | AthleteChange
    | WindChange
    | FinishChange;

export type Change = AttemptChange | HeightsChange | TrackChange;

export type OutboxItem = Change & {
    uuid: string;
    unit: number;
    entered_at: string;
    created: number;
    state: OutboxState;
    message?: string;
    tries: number;
};

export type SyncAnswer = {
    uuid: string | null;
    status: 'ok' | 'duplicate' | 'conflict' | 'rejected';
    message?: string;
    seq?: number;
};

class JudgeDb extends Dexie {
    outbox!: Table<OutboxItem, string>;

    constructor() {
        super('arena-judge');
        this.version(1).stores({ outbox: 'uuid, unit, created, state' });
    }
}

export const db = new JudgeDb();

/**
 * A v4 uuid. crypto.randomUUID only exists on https or localhost, and the
 * venue network may serve the pad over plain http.
 */
export function uuid(): string {
    if (typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = [...bytes].map((b) => b.toString(16).padStart(2, '0'));

    return `${hex.slice(0, 4).join('')}-${hex.slice(4, 6).join('')}-${hex.slice(6, 8).join('')}-${hex.slice(8, 10).join('')}-${hex.slice(10).join('')}`;
}

/** This device, so the audit trail can tell two pads apart. */
export function clientId(): string {
    const key = 'arena.judge.client';
    let id = localStorage.getItem(key);
    if (!id) {
        id = uuid();
        localStorage.setItem(key, id);
    }

    return id;
}

export async function enqueue(
    unit: number,
    change: Change,
): Promise<OutboxItem> {
    const item: OutboxItem = {
        ...change,
        uuid: uuid(),
        unit,
        entered_at: new Date().toISOString(),
        created: Date.now(),
        state: 'pending',
        tries: 0,
    };
    await db.outbox.put(item);
    worker.kick();

    return item;
}

export async function dismiss(uuidToDrop: string): Promise<void> {
    await db.outbox.delete(uuidToDrop);
}

export function xsrfToken(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : null;
}

export type WorkerStatus =
    | 'idle'
    | 'sending'
    | 'offline'
    | 'signed-out'
    | 'error';

type Listener = (status: WorkerStatus, seqs: Record<number, number>) => void;

/**
 * Sends the outbox. One worker per tab; several tabs are harmless because
 * the server deduplicates by uuid.
 */
class SyncWorker {
    private status: WorkerStatus = 'idle';
    private timer: ReturnType<typeof setTimeout> | null = null;
    private running = false;
    private again = false;
    private delay = 0;
    private listeners = new Set<Listener>();
    private started = false;

    start(): void {
        if (this.started) {
            return;
        }
        this.started = true;
        window.addEventListener('online', () => this.kick());
        window.addEventListener('offline', () => this.set('offline'));
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                this.kick();
            }
        });
        this.kick();
    }

    on(listener: Listener): () => void {
        this.listeners.add(listener);
        listener(this.status, {});

        return () => this.listeners.delete(listener);
    }

    current(): WorkerStatus {
        return this.status;
    }

    kick(): void {
        this.delay = 0;
        this.schedule(0);
    }

    private schedule(ms: number): void {
        if (this.timer) {
            clearTimeout(this.timer);
        }
        this.timer = setTimeout(() => void this.run(), ms);
    }

    private set(status: WorkerStatus, seqs: Record<number, number> = {}): void {
        this.status = status;
        this.listeners.forEach((listener) => listener(status, seqs));
    }

    private backoff(status: WorkerStatus): void {
        this.delay = Math.min(30_000, this.delay ? this.delay * 2 : 2_000);
        this.set(status);
        this.schedule(this.delay);
    }

    private async run(): Promise<void> {
        if (this.running) {
            this.again = true;

            return;
        }

        if (!navigator.onLine) {
            this.set('offline');

            return;
        }

        this.running = true;

        try {
            const batch = await db.outbox
                .where('state')
                .equals('pending')
                .sortBy('created')
                .then((items) => items.slice(0, 50));

            if (batch.length === 0) {
                this.set('idle');

                return;
            }

            this.set('sending');
            const response = await fetch(syncRoute.url(), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken() ?? '',
                },
                body: JSON.stringify({
                    client_id: clientId(),
                    items: batch.map((item) => {
                        // eslint-disable-next-line @typescript-eslint/no-unused-vars
                        const { state, message, tries, created, ...wire } =
                            item;

                        return wire;
                    }),
                }),
            });

            if (response.status === 401 || response.status === 403) {
                this.set('signed-out');

                return;
            }

            if (response.status === 419) {
                // The session token rotated: any GET refreshes the cookie.
                await fetch(window.location.href, {
                    credentials: 'same-origin',
                    headers: { Accept: 'text/html' },
                });
                this.backoff('error');

                return;
            }

            if (!response.ok) {
                await db.outbox.bulkUpdate(
                    batch.map((item) => ({
                        key: item.uuid,
                        changes: { tries: item.tries + 1 },
                    })),
                );
                this.backoff('error');

                return;
            }

            const body = (await response.json()) as {
                results: SyncAnswer[];
                seqs: Record<number, number>;
                revoked?: boolean;
            };
            await db.transaction('rw', db.outbox, async () => {
                for (const answer of body.results) {
                    if (!answer.uuid) {
                        continue;
                    }
                    if (
                        answer.status === 'ok' ||
                        answer.status === 'duplicate'
                    ) {
                        await db.outbox.delete(answer.uuid);
                    } else {
                        await db.outbox.update(answer.uuid, {
                            state: answer.status,
                            message: answer.message,
                        });
                    }
                }
            });

            // A revoked device (blueprint 04 §2): the server refused the
            // batch and ended the session. Stop sending from here.
            if (body.revoked) {
                this.set('signed-out');

                return;
            }

            this.delay = 0;
            this.set('idle', body.seqs ?? {});

            if (batch.length === 50) {
                this.again = true;
            }
        } catch {
            this.backoff(navigator.onLine ? 'error' : 'offline');
        } finally {
            this.running = false;
            if (this.again) {
                this.again = false;
                this.schedule(0);
            }
        }
    }
}

export const worker = new SyncWorker();
