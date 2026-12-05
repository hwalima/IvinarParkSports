import { describe, expect, it } from 'vite-plus/test';
import handJson from '../../../../tests/fixtures/timing/hand.json';
import trackJson from '../../../../tests/fixtures/timing/track.json';
import { estimate, sample } from './clock';
import type { TrackStatus } from './timing';
import { formatTime, official, parseTime, rankTrack, roundUp } from './timing';

type HandCase = {
    name: string;
    watches: (number | null)[];
    expected: { time: number | null; rule: string };
};
type TrackCase = {
    name: string;
    rows: Record<string, { status: TrackStatus; time: number | null }>;
    finish: string[];
    expected: unknown;
};

describe('hand-timing rule (shared fixtures)', () => {
    for (const c of handJson as unknown as HandCase[]) {
        it(c.name, () => {
            const result = official(c.watches);
            expect({ time: result.time, rule: result.rule }).toEqual(
                c.expected,
            );
        });
    }

    it('reads up to the next tenth', () => {
        expect(roundUp(10000)).toBe(10000);
        expect(roundUp(10001)).toBe(10100);
    });
});

describe('heat places (shared fixtures)', () => {
    for (const c of trackJson as unknown as TrackCase[]) {
        it(c.name, () => {
            const ranked = rankTrack(c.rows, c.finish).map(
                ({ key, place, status }) => ({ key, place, status }),
            );
            expect(ranked).toEqual(c.expected);
        });
    }
});

describe('time text', () => {
    it('formats and parses', () => {
        expect(formatTime(12400)).toBe('12.4');
        expect(formatTime(125100)).toBe('2:05.1');
        expect(formatTime(9870, 2)).toBe('9.87');
        expect(parseTime('12.4')).toBe(12400);
        expect(parseTime('2:05.1')).toBe(125100);
        expect(parseTime('1:75')).toBeNull();
        expect(parseTime('abc')).toBeNull();
    });
});

describe('clock sync', () => {
    it('measures the offset from the middle of the round trip', () => {
        expect(sample(1000, 6050, 1100)).toEqual({ offset: 5000, rtt: 100 });
    });

    it('keeps the fastest half and takes the median', () => {
        const result = estimate([
            { offset: 5000, rtt: 20 },
            { offset: 5004, rtt: 22 },
            { offset: 5002, rtt: 18 },
            { offset: 5900, rtt: 400 },
            { offset: 4100, rtt: 350 },
            { offset: 5300, rtt: 300 },
        ]);
        expect(result).toEqual({ offset: 5002, rtt: 22 });
    });

    it('gives nothing without samples', () => {
        expect(estimate([])).toBeNull();
    });
});
