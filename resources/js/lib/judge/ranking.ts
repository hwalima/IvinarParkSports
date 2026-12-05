/**
 * Field ranking and competition order, mirrored from app/Results/*.php so a
 * judge pad can show standings while offline. Both copies are tested
 * against tests/fixtures/ranking/*.json; change them together.
 *
 * Keys are strings (start position ids as text). Marks are whole mm.
 */

export type HAttempt = number | 'X' | '-' | 'r' | null;
export type Status = 'ranked' | 'nm' | 'dns';

export type HRow = {
    key: string;
    place: number | null;
    best: number | null;
    marks: number[];
    status: Status;
};

const weight: Record<Status, number> = { ranked: 0, nm: 1, dns: 2 };
const cmp = (a: number, b: number): number => (a < b ? -1 : a > b ? 1 : 0);

/** Best marks first; an extra valid mark beats none. */
export function compareMarks(a: number[], b: number[]): number {
    const length = Math.max(a.length, b.length);

    for (let i = 0; i < length; i++) {
        const left = a[i];
        const right = b[i];

        if (left === right) {
            continue;
        }

        if (left === undefined) {
            return 1;
        }

        if (right === undefined) {
            return -1;
        }

        return cmp(right, left);
    }

    return 0;
}

export function rankHorizontal(attempts: Record<string, HAttempt[]>): HRow[] {
    const rows: HRow[] = Object.entries(attempts).map(([key, list]) => {
        const marks = list
            .filter((a): a is number => typeof a === 'number' && a > 0)
            .sort((x, y) => y - x);
        const tried = marks.length > 0 || list.includes('X');

        return {
            key,
            place: null,
            best: marks[0] ?? null,
            marks,
            status: marks.length > 0 ? 'ranked' : tried ? 'nm' : 'dns',
        };
    });

    rows.sort(
        (a, b) =>
            cmp(weight[a.status], weight[b.status]) ||
            compareMarks(a.marks, b.marks),
    );

    let place = 0;
    let previous: HRow | null = null;
    rows.forEach((row, index) => {
        if (row.status !== 'ranked') {
            return;
        }

        if (
            previous === null ||
            compareMarks(previous.marks, row.marks) !== 0
        ) {
            place = index + 1;
        }

        row.place = place;
        previous = row;
    });

    return rows;
}

export type HSlot = { key: string; round: number };

export type HPlan = {
    rounds: Record<number, string[]>;
    current: HSlot | null;
    next: HSlot | null;
};

export function finalOrder(
    startOrder: string[],
    attempts: Record<string, HAttempt[]>,
    cut: number,
    finalists: number,
): string[] {
    const early: Record<string, HAttempt[]> = {};
    for (const key of startOrder) {
        early[key] = (attempts[key] ?? []).slice(0, cut);
    }

    const ranking = rankHorizontal(early);
    const draw = new Map(startOrder.map((key, index) => [key, index]));
    const at = (key: string): number => draw.get(key) ?? 0;

    let ranked = ranking.filter((row) => row.status === 'ranked');
    let unranked = ranking.filter((row) => row.status !== 'ranked');

    if (startOrder.length > finalists) {
        const lastPlace = ranked[finalists - 1]?.place ?? null;
        if (lastPlace !== null) {
            ranked = ranked.filter((row) => (row.place ?? 0) <= lastPlace);
        }
        unranked =
            ranked.length >= finalists
                ? []
                : unranked.slice(0, finalists - ranked.length);
    }

    ranked.sort(
        (a, b) => cmp(b.place ?? 0, a.place ?? 0) || cmp(at(a.key), at(b.key)),
    );
    unranked.sort((a, b) => cmp(at(a.key), at(b.key)));

    return [...unranked, ...ranked]
        .map((row) => row.key)
        .filter((key) => !(early[key] ?? []).includes('r'));
}

export function planHorizontal(
    startOrder: string[],
    attempts: Record<string, HAttempt[]>,
    rounds: number,
    cut: number,
    finalists: number,
): HPlan {
    const plan: Record<number, string[]> = {};
    cut = Math.min(Math.max(1, cut), rounds);

    for (let round = 1; round <= cut; round++) {
        plan[round] = startOrder;
    }

    if (rounds > cut) {
        const order = finalOrder(startOrder, attempts, cut, finalists);
        for (let round = cut + 1; round <= rounds; round++) {
            plan[round] = order;
        }
    }

    const queue: HSlot[] = [];
    for (let round = 1; round <= rounds; round++) {
        for (const key of plan[round] ?? []) {
            const done = attempts[key] ?? [];
            if (done.slice(0, round - 1).includes('r')) {
                continue;
            }
            if (done[round - 1] === undefined || done[round - 1] === null) {
                queue.push({ key, round });
            }
        }
    }

    return { rounds: plan, current: queue[0] ?? null, next: queue[1] ?? null };
}

/* ------------------------------------------------------------------ */
/* Vertical jumps                                                       */
/* ------------------------------------------------------------------ */

export type VRecord = Record<number | string, string>;

export type VSummary = {
    best: number | null;
    failures_at_best: number;
    total_failures: number;
    status: Status;
    out: boolean;
};

export type VRow = VSummary & {
    key: string;
    place: number | null;
    jump_off: boolean;
};

export function summarise(heights: number[], byHeight: VRecord): VSummary {
    let best: number | null = null;
    let failuresAtBest = 0;
    let failuresSoFar = 0;
    let totalAtBest = 0;
    let inARow = 0;
    let out = false;
    let tried = false;

    for (const height of heights) {
        const record = byHeight[height] ?? '';
        let failures = 0;

        for (const mark of record) {
            if (mark === 'X') {
                failures++;
                failuresSoFar++;
                inARow++;
                tried = true;
                out = out || inARow >= 3;
            } else if (mark === 'O') {
                inARow = 0;
                tried = true;
                best = height;
                failuresAtBest = failures;
                totalAtBest = failuresSoFar;
            } else if (mark === 'r') {
                out = true;
            }
        }
    }

    return {
        best,
        failures_at_best: failuresAtBest,
        total_failures: totalAtBest,
        status: best !== null ? 'ranked' : tried ? 'nm' : 'dns',
        out,
    };
}

function compareVertical(a: VSummary, b: VSummary): number {
    return (
        cmp(weight[a.status], weight[b.status]) ||
        cmp(b.best ?? 0, a.best ?? 0) ||
        cmp(a.failures_at_best, b.failures_at_best) ||
        cmp(a.total_failures, b.total_failures)
    );
}

export function rankVertical(
    heights: number[],
    records: Record<string, VRecord>,
    jumpOffForFirst = false,
): VRow[] {
    const rows: VRow[] = Object.entries(records).map(([key, byHeight]) => ({
        key,
        place: null,
        ...summarise(heights, byHeight),
        jump_off: false,
    }));

    rows.sort(compareVertical);

    let place = 0;
    let previous: VRow | null = null;
    rows.forEach((row, index) => {
        if (row.status !== 'ranked') {
            return;
        }

        if (previous === null || compareVertical(previous, row) !== 0) {
            place = index + 1;
        }

        row.place = place;
        previous = row;
    });

    if (jumpOffForFirst && rows.filter((row) => row.place === 1).length > 1) {
        rows.forEach((row) => {
            if (row.place === 1) {
                row.jump_off = true;
            }
        });
    }

    return rows;
}

export type VPlan = {
    height: number | null;
    current: string | null;
    next: string | null;
    waiting: string[];
    active: number;
    needs_height: boolean;
};

export function planVertical(
    startOrder: string[],
    heights: number[],
    records: Record<string, VRecord>,
): VPlan {
    const draw = new Map(startOrder.map((key, index) => [key, index]));
    const active = startOrder.filter(
        (key) => !summarise(heights, records[key] ?? {}).out,
    );

    for (let index = 0; index < heights.length; index++) {
        const height = heights[index];
        const lower = heights.slice(0, index + 1);
        const pending: { key: string; tries: number }[] = [];

        for (const key of active) {
            const record = records[key]?.[height] ?? '';
            if (record.includes('O') || record.endsWith('-')) {
                continue;
            }
            if (summarise(lower, records[key] ?? {}).out) {
                continue;
            }
            pending.push({ key, tries: record.split('X').length - 1 });
        }

        if (pending.length > 0) {
            pending.sort(
                (a, b) =>
                    cmp(a.tries, b.tries) ||
                    cmp(draw.get(a.key) ?? 0, draw.get(b.key) ?? 0),
            );
            const keys = pending.map((p) => p.key);

            return {
                height,
                current: keys[0],
                next: keys[1] ?? null,
                waiting: keys,
                active: active.length,
                needs_height: false,
            };
        }
    }

    return {
        height: null,
        current: null,
        next: null,
        waiting: [],
        active: active.length,
        needs_height: active.length > 0,
    };
}

export function suggestNext(
    heights: number[],
    start: number,
    increment: number,
): number {
    if (heights.length === 0) {
        return start;
    }

    const last = heights[heights.length - 1];
    const step =
        heights.length >= 2 ? last - heights[heights.length - 2] : increment;

    return last + Math.max(10, step);
}
