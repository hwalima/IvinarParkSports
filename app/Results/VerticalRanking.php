<?php

namespace App\Results;

/**
 * High jump and pole vault (blueprint 05 §6, World Athletics TR 26.8).
 *
 * Each athlete has a record per bar height: a string of "O" (cleared),
 * "X" (failed), "-" (passed) and "r" (retired), e.g. "XXO" or "X-".
 * Failures carry over a pass, so three failures in a row (at any heights)
 * eliminate the athlete.
 *
 * Ranking by count-back:
 *  1. highest height cleared;
 *  2. fewest failures at that height;
 *  3. fewest failures in total up to and including that height;
 *  4. still level: they share the place. Athletes level for first place are
 *     flagged for a jump-off when the rules ask for one.
 *
 * Mirrored in resources/js/lib/judge/ranking.ts (tests/fixtures/ranking/vertical.json).
 */
final class VerticalRanking
{
    public const CLEAR = 'O';

    public const FAIL = 'X';

    public const PASS = '-';

    public const RETIRED = 'r';

    /**
     * @param  list<int>  $heights  bar heights in mm, lowest first
     * @param  array<int|string, array<int, string>>  $records  athlete key => height => record
     * @return list<array{key: int|string, place: int|null, best: int|null, failures_at_best: int, total_failures: int, status: string, out: bool, jump_off: bool}>
     */
    public static function rank(array $heights, array $records, bool $jumpOffForFirst = false): array
    {
        $rows = [];

        foreach ($records as $key => $byHeight) {
            $rows[] = ['key' => $key, 'place' => null] + self::summarise($heights, $byHeight) + ['jump_off' => false];
        }

        usort($rows, fn (array $a, array $b) => self::compare($a, $b));

        $place = 0;
        $previous = null;
        foreach ($rows as $index => $row) {
            if ($row['status'] !== 'ranked') {
                continue;
            }

            if ($previous === null || self::compare($previous, $row) !== 0) {
                $place = $index + 1;
            }

            $rows[$index]['place'] = $place;
            $previous = $row;
        }

        if ($jumpOffForFirst) {
            $tied = count(array_filter($rows, fn (array $row) => $row['place'] === 1)) > 1;
            if ($tied) {
                $rows = array_map(fn (array $row) => $row['place'] === 1 ? [...$row, 'jump_off' => true] : $row, $rows);
            }
        }

        return $rows;
    }

    /**
     * @param  list<int>  $heights
     * @param  array<int, string>  $byHeight
     * @return array{best: int|null, failures_at_best: int, total_failures: int, status: string, out: bool}
     */
    public static function summarise(array $heights, array $byHeight): array
    {
        $best = null;
        $failuresAtBest = 0;
        $failuresSoFar = 0;
        $totalAtBest = 0;
        $inARow = 0;
        $out = false;
        $tried = false;

        foreach ($heights as $height) {
            $record = $byHeight[$height] ?? '';
            $failures = 0;

            foreach (str_split($record) as $mark) {
                if ($mark === self::FAIL) {
                    $failures++;
                    $failuresSoFar++;
                    $inARow++;
                    $tried = true;
                    $out = $out || $inARow >= 3;
                } elseif ($mark === self::CLEAR) {
                    $inARow = 0;
                    $tried = true;
                    $best = $height;
                    $failuresAtBest = $failures;
                    $totalAtBest = $failuresSoFar;
                } elseif ($mark === self::RETIRED) {
                    $out = true;
                }
            }
        }

        return [
            'best' => $best,
            'failures_at_best' => $failuresAtBest,
            'total_failures' => $totalAtBest,
            'status' => $best !== null ? 'ranked' : ($tried ? 'nm' : 'dns'),
            'out' => $out,
        ];
    }

    /**
     * @param  array{best: int|null, failures_at_best: int, total_failures: int, status: string}  $a
     * @param  array{best: int|null, failures_at_best: int, total_failures: int, status: string}  $b
     */
    private static function compare(array $a, array $b): int
    {
        $weight = ['ranked' => 0, 'nm' => 1, 'dns' => 2];

        return ($weight[$a['status']] <=> $weight[$b['status']])
            ?: ($b['best'] <=> $a['best'])
            ?: ($a['failures_at_best'] <=> $b['failures_at_best'])
            ?: ($a['total_failures'] <=> $b['total_failures']);
    }
}
