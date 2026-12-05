import { describe, expect, it } from 'vite-plus/test';
import horizontalJson from '../../../../tests/fixtures/ranking/horizontal.json';
import orderJson from '../../../../tests/fixtures/ranking/order.json';
import verticalOrderJson from '../../../../tests/fixtures/ranking/vertical-order.json';
import verticalJson from '../../../../tests/fixtures/ranking/vertical.json';
import type { HAttempt, VRecord } from './ranking';
import {
    planHorizontal,
    planVertical,
    rankHorizontal,
    rankVertical,
    suggestNext,
} from './ranking';

type HCase = {
    name: string;
    attempts: Record<string, HAttempt[]>;
    expected: unknown;
};
type OCase = HCase & {
    start: string[];
    rounds: number;
    cut: number;
    finalists: number;
    final_order: string[] | null;
    current: unknown;
    next: unknown;
};
type VCase = {
    name: string;
    heights: number[];
    records: Record<string, VRecord>;
    jump_off: boolean;
    expected: unknown;
};
type VOCase = {
    name: string;
    start: string[];
    heights: number[];
    records: Record<string, VRecord>;
    expected: Record<string, unknown>;
};

// JSON imports are typed by their literal shape; each file holds one case type.
const horizontal = horizontalJson as unknown as HCase[];
const order = orderJson as unknown as OCase[];
const vertical = verticalJson as unknown as VCase[];
const verticalOrder = verticalOrderJson as unknown as VOCase[];

/*
 * The same cases tests/Unit/FieldRankingTest.php runs against the PHP
 * engines, so the pad and the server always agree on places and order.
 */

describe('horizontal ranking', () => {
    it.each(horizontal.map((c) => [c.name, c] as const))('%s', (_, c) => {
        const rows = rankHorizontal(c.attempts);

        expect(
            rows.map(({ key, place, status }) => ({ key, place, status })),
        ).toEqual(c.expected);
    });
});

describe('horizontal competition order', () => {
    it.each(order.map((c) => [c.name, c] as const))('%s', (_, c) => {
        const plan = planHorizontal(
            c.start,
            c.attempts,
            c.rounds,
            c.cut,
            c.finalists,
        );

        if (c.final_order !== null) {
            expect(plan.rounds[c.cut + 1]).toEqual(c.final_order);
        }

        expect(plan.current).toEqual(c.current);
        expect(plan.next).toEqual(c.next);
    });
});

describe('vertical count-back', () => {
    it.each(vertical.map((c) => [c.name, c] as const))('%s', (_, c) => {
        const rows = rankVertical(c.heights, c.records, c.jump_off);

        expect(
            rows.map(({ key, place, status, best, out, jump_off }) => ({
                key,
                place,
                status,
                best,
                out,
                jump_off,
            })),
        ).toEqual(c.expected);
    });
});

describe('vertical order', () => {
    it.each(verticalOrder.map((c) => [c.name, c] as const))('%s', (_, c) => {
        const plan = planVertical(c.start, c.heights, c.records);
        const picked = Object.fromEntries(
            Object.keys(c.expected).map((key) => [
                key,
                plan[key as keyof typeof plan],
            ]),
        );

        expect(picked).toEqual(c.expected);
    });

    it('suggests the next bar from the last step', () => {
        expect(suggestNext([], 1200, 50)).toBe(1200);
        expect(suggestNext([1200], 1200, 50)).toBe(1250);
        expect(suggestNext([1200, 1250, 1280, 1300], 1200, 50)).toBe(1320);
    });
});
