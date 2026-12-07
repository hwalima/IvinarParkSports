<?php

namespace App\Results;

/**
 * Ranks horizontal jumps and throws (blueprint 05 §6, World Athletics TR 25.22):
 *
 *  - the best valid mark ranks first;
 *  - a tie is broken by the second-best mark, then the third-best, and so on
 *    (an athlete with another valid mark beats one without);
 *  - athletes still level share the place, and the next place is skipped.
 *
 * Attempts are given per athlete in order. Each one is a mark in millimetres
 * (int), a foul "X", a pass "-" or "r" for retired. Athletes with attempts
 * but no valid mark are "nm" (no mark); athletes without a single foul or
 * mark are "dns". Neither gets a place.
 *
 * Mirrored in resources/js/lib/judge/ranking.ts: both read the cases in
 * tests/fixtures/ranking/horizontal.json.
 */
final class HorizontalRanking
{
    public const FOUL = 'X';

    public const PASS = '-';

    public const RETIRED = 'r';

    /**
     * @param  array<int|string, list<int|string|null>>  $attempts  athlete key => attempts in order
     * @return list<array{key: int|string, place: int|null, best: int|null, marks: list<int>, status: string}>
     */
    public static function rank(array $attempts): array
    {
        $rows = [];

        foreach ($attempts as $key => $list) {
            $marks = array_values(array_filter($list, fn ($attempt) => is_int($attempt) && $attempt > 0));
            rsort($marks);
            $tried = $marks !== [] || in_array(self::FOUL, $list, true);

            $rows[] = [
                'key' => $key,
                'place' => null,
                'best' => $marks[0] ?? null,
                'marks' => $marks,
                'status' => $marks !== [] ? 'ranked' : ($tried ? 'nm' : 'dns'),
            ];
        }

        // Stable: equal athletes keep the order they were given in.
        usort($rows, fn (array $a, array $b) => self::compare($a, $b));

        $place = 0;
        $previous = null;
        foreach ($rows as $index => $row) {
            if ($row['status'] !== 'ranked') {
                continue;
            }

            if ($previous === null || self::compareMarks($previous['marks'], $row['marks']) !== 0) {
                $place = $index + 1;
            }

            $rows[$index]['place'] = $place;
            $previous = $row;
        }

        return $rows;
    }

    /**
     * Compare two series of valid marks, best first. Negative when $a is better.
     *
     * @param  list<int>  $a
     * @param  list<int>  $b
     */
    public static function compareMarks(array $a, array $b): int
    {
        $length = max(count($a), count($b));

        for ($i = 0; $i < $length; $i++) {
            $left = $a[$i] ?? null;
            $right = $b[$i] ?? null;

            if ($left === $right) {
                continue;
            }

            if ($left === null) {
                return 1;
            }

            if ($right === null) {
                return -1;
            }

            return $right <=> $left;
        }

        return 0;
    }

    /**
     * @param  array{marks: list<int>, status: string}  $a
     * @param  array{marks: list<int>, status: string}  $b
     */
    private static function compare(array $a, array $b): int
    {
        $weight = ['ranked' => 0, 'nm' => 1, 'dns' => 2];

        return ($weight[$a['status']] <=> $weight[$b['status']]) ?: self::compareMarks($a['marks'], $b['marks']);
    }
}
