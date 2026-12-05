/**
 * The hand-timing rule and heat places, mirrored from
 * app/Results/HandTiming.php and TrackRanking.php so pads can show results
 * while offline. Both copies are tested against tests/fixtures/timing/*.json;
 * change them together. Times are whole milliseconds.
 */

export type HandRule =
    | 'none'
    | 'single'
    | 'agree'
    | 'majority'
    | 'slower'
    | 'middle';

export type Official = {
    time: number | null;
    rule: HandRule;
    readings: number[];
};

/** Read a watch up to the next tenth of a second. */
export function roundUp(ms: number): number {
    return Math.floor((ms + 99) / 100) * 100;
}

export function official(watches: (number | null | undefined)[]): Official {
    const readings = watches
        .filter((ms): ms is number => typeof ms === 'number' && ms > 0)
        .map(roundUp)
        .sort((a, b) => a - b);

    if (readings.length === 0) {
        return { time: null, rule: 'none', readings };
    }
    if (readings.length === 1) {
        return { time: readings[0], rule: 'single', readings };
    }
    if (new Set(readings).size === 1) {
        return { time: readings[0], rule: 'agree', readings };
    }
    if (readings.length === 2) {
        return { time: readings[1], rule: 'slower', readings };
    }

    const tally = new Map<number, number>();
    for (const reading of readings) {
        tally.set(reading, (tally.get(reading) ?? 0) + 1);
    }
    let top = readings[0];
    for (const [reading, count] of tally) {
        if (count > (tally.get(top) ?? 0)) {
            top = reading;
        }
    }
    if ((tally.get(top) ?? 0) >= 2) {
        return { time: top, rule: 'majority', readings };
    }

    return {
        time: readings[Math.floor((readings.length - 1) / 2)],
        rule: 'middle',
        readings,
    };
}

export const ruleLabel: Record<HandRule, string> = {
    none: 'No watch yet',
    single: 'One watch',
    agree: 'Watches agree',
    majority: 'Two of three agree',
    slower: 'Slower of two',
    middle: 'Middle of three',
};

export type TrackStatus = 'ok' | 'dns' | 'dnf' | 'dq';
export type TrackRow = {
    key: string;
    place: number | null;
    time: number | null;
    status: 'ranked' | 'pending' | 'dnf' | 'dq' | 'dns';
};

const weight: Record<TrackRow['status'], number> = {
    ranked: 0,
    pending: 1,
    dnf: 2,
    dq: 3,
    dns: 4,
};
const cmp = (a: number, b: number): number => (a < b ? -1 : a > b ? 1 : 0);

export function rankTrack(
    rows: Record<string, { status: TrackStatus; time: number | null }>,
    finish: string[] = [],
): TrackRow[] {
    const order = new Map(finish.map((key, index) => [String(key), index]));
    const at = (row: TrackRow) => order.get(row.key) ?? Number.MAX_SAFE_INTEGER;
    const compare = (a: TrackRow, b: TrackRow) =>
        cmp(a.time ?? 0, b.time ?? 0) || cmp(at(a), at(b));

    const list: TrackRow[] = Object.entries(rows).map(([key, row]) => {
        const status: TrackRow['status'] =
            row.status === 'ok'
                ? row.time !== null
                    ? 'ranked'
                    : 'pending'
                : row.status;

        return {
            key,
            place: null,
            time: status === 'ranked' ? row.time : null,
            status,
        };
    });

    list.sort(
        (a, b) =>
            cmp(weight[a.status], weight[b.status]) ||
            (a.status === 'ranked' ? compare(a, b) : 0) ||
            cmp(at(a), at(b)) ||
            a.key.localeCompare(b.key, undefined, { numeric: true }),
    );

    let place = 0;
    let previous: TrackRow | null = null;
    list.forEach((row, index) => {
        if (row.status !== 'ranked') {
            return;
        }
        if (previous === null || compare(previous, row) !== 0) {
            place = index + 1;
        }
        row.place = place;
        previous = row;
    });

    return list;
}

/** 12400 → "12.4", 125100 → "2:05.1". Hand times show tenths. */
export function formatTime(ms: number | null | undefined, digits = 1): string {
    if (ms === null || ms === undefined) {
        return '';
    }
    const scale = 10 ** digits;
    const units = Math.floor((ms * scale) / 1000);
    const seconds = Math.floor(units / scale);
    const fraction = String(units % scale).padStart(digits, '0');
    const tail = digits > 0 ? `.${fraction}` : '';
    if (seconds < 60) {
        return `${seconds}${tail}`;
    }
    const minutes = Math.floor(seconds / 60);

    return `${minutes}:${String(seconds % 60).padStart(2, '0')}${tail}`;
}

/** "12.4", "2:05.1", "65.3" to ms, as App\Support\Marks::parse('time') does. */
export function parseTime(raw: string): number | null {
    const match = raw
        .trim()
        .replace(',', '.')
        .match(/^(?:(\d{1,2}):)?(\d{1,2})(?:\.(\d{1,3}))?$/);
    if (!match) {
        return null;
    }
    const minutes = Number(match[1] ?? 0);
    const seconds = Number(match[2]);
    if (match[1] !== undefined && seconds > 59) {
        return null;
    }
    const fraction = Number((match[3] ?? '').padEnd(3, '0') || 0);
    const ms = (minutes * 60 + seconds) * 1000 + fraction;

    return ms > 0 ? ms : null;
}
