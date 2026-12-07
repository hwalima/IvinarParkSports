<?php

namespace App\Results;

/**
 * Who jumps next in high jump or pole vault (blueprint 05 §6).
 *
 * The bar is at the lowest height where an athlete still in the competition
 * has not cleared, passed or been eliminated. At that height athletes jump
 * in rotation: everyone's first attempt in the drawn order, then second
 * attempts, then third. When nobody is owed a jump at any height, the bar
 * must go up (or the competition is over when nobody is left).
 *
 * Mirrored in resources/js/lib/judge/ranking.ts (tests/fixtures/ranking/vertical-order.json).
 */
final class VerticalOrder
{
    /**
     * @param  list<int|string>  $startOrder
     * @param  list<int>  $heights  mm, lowest first
     * @param  array<int|string, array<int, string>>  $records
     * @return array{height: int|null, current: int|string|null, next: int|string|null, waiting: list<int|string>, active: int, needs_height: bool}
     */
    public static function plan(array $startOrder, array $heights, array $records): array
    {
        $draw = array_flip($startOrder);
        $active = array_values(array_filter($startOrder, function ($key) use ($heights, $records) {
            return ! VerticalRanking::summarise($heights, $records[$key] ?? [])['out'];
        }));

        foreach ($heights as $index => $height) {
            $lower = array_slice($heights, 0, $index + 1);
            $pending = [];

            foreach ($active as $key) {
                $record = $records[$key][$height] ?? '';
                if (str_contains($record, VerticalRanking::CLEAR) || str_ends_with($record, VerticalRanking::PASS)) {
                    continue;
                }
                if (VerticalRanking::summarise($lower, $records[$key] ?? [])['out']) {
                    continue;
                }
                $pending[] = ['key' => $key, 'tries' => substr_count($record, VerticalRanking::FAIL)];
            }

            if ($pending !== []) {
                usort($pending, fn (array $a, array $b) => ($a['tries'] <=> $b['tries']) ?: ($draw[$a['key']] <=> $draw[$b['key']]));
                $keys = array_column($pending, 'key');

                return [
                    'height' => $height,
                    'current' => $keys[0],
                    'next' => $keys[1] ?? null,
                    'waiting' => $keys,
                    'active' => count($active),
                    'needs_height' => false,
                ];
            }
        }

        return [
            'height' => null,
            'current' => null,
            'next' => null,
            'waiting' => [],
            'active' => count($active),
            'needs_height' => $active !== [],
        ];
    }

    /**
     * The next bar height: the last step of the progression repeated, or
     * the start height when there is none yet.
     *
     * @param  list<int>  $heights
     */
    public static function suggestNext(array $heights, int $start, int $increment): int
    {
        if ($heights === []) {
            return $start;
        }

        $last = $heights[count($heights) - 1];
        $step = count($heights) >= 2 ? $last - $heights[count($heights) - 2] : $increment;

        return $last + max(10, $step);
    }
}
