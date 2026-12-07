<?php

namespace App\Results;

/**
 * The hand-timing rule (blueprint 05 §7, World Athletics rule 19):
 *
 *  - Each watch is read up to the next 1/10 s (12.31 → 12.4; 12.30 stays).
 *  - Three watches: if two agree, their time stands; if all three differ,
 *    the middle one does.
 *  - Two watches that differ: the slower one stands.
 *  - One watch: its time stands.
 *
 * Mirrored in resources/js/lib/judge/timing.ts and tested against
 * tests/fixtures/timing/*.json; change them together.
 */
final class HandTiming
{
    public const NONE = 'none';

    public const SINGLE = 'single';

    public const AGREE = 'agree';

    public const MAJORITY = 'majority';

    public const SLOWER = 'slower';

    public const MIDDLE = 'middle';

    /**
     * Read a watch up to the next tenth of a second.
     */
    public static function roundUp(int $ms): int
    {
        return intdiv($ms + 99, 100) * 100;
    }

    /**
     * @param  list<int|null>  $watches  elapsed milliseconds, null where a watch has no time
     * @return array{time: int|null, rule: string, readings: list<int>}
     */
    public static function official(array $watches): array
    {
        $readings = array_values(array_map(
            fn (int $ms) => self::roundUp($ms),
            array_filter($watches, fn (?int $ms) => $ms !== null && $ms > 0),
        ));

        sort($readings);
        $count = count($readings);

        if ($count === 0) {
            return ['time' => null, 'rule' => self::NONE, 'readings' => []];
        }

        if ($count === 1) {
            return ['time' => $readings[0], 'rule' => self::SINGLE, 'readings' => $readings];
        }

        if (count(array_unique($readings)) === 1) {
            return ['time' => $readings[0], 'rule' => self::AGREE, 'readings' => $readings];
        }

        if ($count === 2) {
            return ['time' => $readings[1], 'rule' => self::SLOWER, 'readings' => $readings];
        }

        // Three (or more) watches: the time most watches share, else the middle.
        $tally = array_count_values($readings);
        arsort($tally);
        $top = (int) array_key_first($tally);

        if ($tally[$top] >= 2) {
            return ['time' => $top, 'rule' => self::MAJORITY, 'readings' => $readings];
        }

        return ['time' => $readings[intdiv($count - 1, 2)], 'rule' => self::MIDDLE, 'readings' => $readings];
    }
}
