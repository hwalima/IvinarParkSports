<?php

namespace App\Results;

/**
 * Competition order for horizontal jumps and throws (blueprint 05 §4, 05 §6):
 *
 *  - rounds 1 to $cut run in the drawn start order;
 *  - after round $cut only the best $finalists continue (everyone if there
 *    are that many or fewer; athletes tied for the last place all continue),
 *    in reverse order of their ranking after round $cut. Tied athletes keep
 *    their drawn order. Athletes with no valid mark go first;
 *  - retired athletes take no further attempts.
 *
 * Mirrored in resources/js/lib/judge/ranking.ts (tests/fixtures/ranking/order.json).
 */
final class HorizontalOrder
{
    /**
     * @param  list<int|string>  $startOrder  athlete keys in drawn order
     * @param  array<int|string, list<int|string|null>>  $attempts  athlete key => attempts by round (index 0 = round 1)
     * @return array{rounds: array<int, list<int|string>>, current: array{key: int|string, round: int}|null, next: array{key: int|string, round: int}|null}
     */
    public static function plan(array $startOrder, array $attempts, int $rounds, int $cut, int $finalists): array
    {
        $plan = [];
        $cut = min(max(1, $cut), $rounds);

        for ($round = 1; $round <= $cut; $round++) {
            $plan[$round] = $startOrder;
        }

        if ($rounds > $cut) {
            $finalOrder = self::finalOrder($startOrder, $attempts, $cut, $finalists);
            for ($round = $cut + 1; $round <= $rounds; $round++) {
                $plan[$round] = $finalOrder;
            }
        }

        // Who is up: the first athlete, round by round, still owed this attempt.
        $queue = [];
        foreach ($plan as $round => $keys) {
            foreach ($keys as $key) {
                $done = $attempts[$key] ?? [];
                if (self::retiredBefore($done, $round)) {
                    continue;
                }
                if (! array_key_exists($round - 1, $done) || $done[$round - 1] === null) {
                    $queue[] = ['key' => $key, 'round' => $round];
                }
            }
        }

        return ['rounds' => $plan, 'current' => $queue[0] ?? null, 'next' => $queue[1] ?? null];
    }

    /**
     * @param  list<int|string>  $startOrder
     * @param  array<int|string, list<int|string|null>>  $attempts
     * @return list<int|string>
     */
    public static function finalOrder(array $startOrder, array $attempts, int $cut, int $finalists): array
    {
        $early = [];
        foreach ($startOrder as $key) {
            $early[$key] = array_slice($attempts[$key] ?? [], 0, $cut);
        }

        $ranking = HorizontalRanking::rank($early);
        $draw = array_flip($startOrder);

        $ranked = array_values(array_filter($ranking, fn (array $row) => $row['status'] === 'ranked'));
        $unranked = array_values(array_filter($ranking, fn (array $row) => $row['status'] !== 'ranked'));

        if (count($startOrder) > $finalists) {
            $lastPlace = $ranked[$finalists - 1]['place'] ?? null;
            $ranked = $lastPlace === null
                ? $ranked
                : array_values(array_filter($ranked, fn (array $row) => $row['place'] <= $lastPlace));
            $unranked = count($ranked) >= $finalists ? [] : array_slice($unranked, 0, $finalists - count($ranked));
        }

        // Reverse ranking; athletes sharing a place keep the drawn order.
        usort($ranked, fn (array $a, array $b) => ($b['place'] <=> $a['place']) ?: ($draw[$a['key']] <=> $draw[$b['key']]));
        usort($unranked, fn (array $a, array $b) => $draw[$a['key']] <=> $draw[$b['key']]);

        $order = array_merge(array_column($unranked, 'key'), array_column($ranked, 'key'));

        return array_values(array_filter($order, fn ($key) => ! in_array(HorizontalRanking::RETIRED, $early[$key], true)));
    }

    /**
     * @param  list<int|string|null>  $done
     */
    private static function retiredBefore(array $done, int $round): bool
    {
        for ($i = 0; $i < $round - 1; $i++) {
            if (($done[$i] ?? null) === HorizontalRanking::RETIRED) {
                return true;
            }
        }

        return false;
    }
}
