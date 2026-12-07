<?php

namespace App\Results;

use App\Enums\DisciplineType;
use App\Models\Unit;

/**
 * How a heat is timed (blueprint 05 §7). The Technical Delegate sets it on
 * the round (settings.track):
 *
 *  - mode "lane": each timekeeper watches one lane (sprints, hurdles).
 *    mode "place": each timekeeper times the Nth finisher (distance races
 *    without lanes); the place judges' finishing order says who that was.
 *  - watches: timekeepers per lane or place, 1 to 3 (three by default).
 */
final class TrackSettings
{
    public const LANE = 'lane';

    public const PLACE = 'place';

    public static function isTrack(DisciplineType $type): bool
    {
        return in_array($type, [DisciplineType::Track, DisciplineType::Relay], true);
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return array{mode: string|null, watches: int}
     */
    public static function rules(array $stored = []): array
    {
        $mode = $stored['mode'] ?? null;

        return [
            'mode' => in_array($mode, [self::LANE, self::PLACE], true) ? $mode : null,
            'watches' => max(1, min(3, (int) ($stored['watches'] ?? 3))),
        ];
    }

    /**
     * @return array{code: string, wind: bool, relay: bool, mode: string, watches: int, lanes: list<int>}
     */
    public static function for(Unit $unit): array
    {
        $unit->loadMissing('round.programmeItem.discipline');
        $discipline = $unit->round->programmeItem->discipline;

        if (! self::isTrack($discipline->type)) {
            throw new \InvalidArgumentException("{$discipline->code} is not a track event.");
        }

        $rules = self::rules((array) ($unit->round->settings['track'] ?? []));
        $lanes = array_values(array_map('intval', $unit->startPositions()->whereNotNull('lane')->orderBy('lane')->pluck('lane')->all()));
        $laned = $lanes !== [] && ! $unit->startPositions()->whereNull('lane')->exists();

        return [
            'code' => $discipline->code,
            'wind' => $discipline->wind_required,
            'relay' => $discipline->type === DisciplineType::Relay,
            'mode' => $rules['mode'] ?? ($laned ? self::LANE : self::PLACE),
            'watches' => $rules['watches'],
            'lanes' => $lanes,
        ];
    }
}
