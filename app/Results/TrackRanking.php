<?php

namespace App\Results;

/**
 * Places in a heat from official times (blueprint 05 §7).
 *
 * Fastest first. Equal times are split by the finishing order from the
 * place judges when it is known; otherwise the athletes share the place.
 * DNS, DNF and DQ are listed after, unranked. Athletes still waiting for a
 * time are "pending".
 *
 * Mirrored in resources/js/lib/judge/timing.ts; change them together.
 */
final class TrackRanking
{
    private const WEIGHT = ['ranked' => 0, 'pending' => 1, 'dnf' => 2, 'dq' => 3, 'dns' => 4];

    /**
     * @param  array<int|string, array{status: string, time: int|null}>  $rows  key => status (ok|dns|dnf|dq) and official time
     * @param  list<int|string>  $finish  keys in the place judges' finishing order
     * @return list<array{key: string, place: int|null, time: int|null, status: string}>
     */
    public static function rank(array $rows, array $finish = []): array
    {
        $order = array_flip(array_map('strval', $finish));
        $list = [];

        foreach ($rows as $key => $row) {
            $status = $row['status'] === 'ok'
                ? ($row['time'] !== null ? 'ranked' : 'pending')
                : $row['status'];

            $list[] = ['key' => (string) $key, 'place' => null, 'time' => $status === 'ranked' ? $row['time'] : null, 'status' => $status];
        }

        $finishAt = fn (array $row) => $order[$row['key']] ?? PHP_INT_MAX;
        $compare = fn (array $a, array $b) => $a['time'] <=> $b['time'] ?: $finishAt($a) <=> $finishAt($b);

        usort($list, fn (array $a, array $b) => (self::WEIGHT[$a['status']] ?? 9) <=> (self::WEIGHT[$b['status']] ?? 9)
            ?: ($a['status'] === 'ranked' ? $compare($a, $b) : 0)
            ?: $finishAt($a) <=> $finishAt($b)
            ?: strnatcmp($a['key'], $b['key']));

        $place = 0;
        $previous = null;
        foreach ($list as $index => $row) {
            if ($row['status'] !== 'ranked') {
                continue;
            }

            if ($previous === null || $compare($previous, $row) !== 0) {
                $place = $index + 1;
            }

            $list[$index]['place'] = $place;
            $previous = $row;
        }

        return $list;
    }
}
