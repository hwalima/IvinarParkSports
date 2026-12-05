<?php

namespace App\Results;

use App\Enums\DisciplineType;
use App\Models\Unit;

/**
 * How a field flight runs: rounds and the top-8 cut for horizontal events,
 * bar heights for vertical ones. The Technical Delegate sets the rules on
 * the round (settings.field); the judge raises the bar on the unit
 * (settings.heights). Blueprint P6: settings in data, rules in code.
 */
final class FieldSettings
{
    public const HORIZONTAL = 'horizontal';

    public const VERTICAL = 'vertical';

    /**
     * Marks outside these ranges (mm) ask the judge to confirm.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    private const SENSIBLE = [
        'LJ' => [2000, 9000],
        'TJ' => [5000, 18500],
        'SP' => [2000, 23500],
        'DT' => [5000, 75000],
        'HT' => [5000, 85000],
        'JT' => [5000, 100000],
        'HJ' => [800, 2500],
        'PV' => [1000, 6500],
    ];

    /**
     * Default bar: start height and step in mm.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    private const BAR = [
        'HJ' => [1200, 50],
        'PV' => [1800, 100],
    ];

    public static function kind(DisciplineType $type): ?string
    {
        return match ($type) {
            DisciplineType::HorizontalJump, DisciplineType::Throw => self::HORIZONTAL,
            DisciplineType::VerticalJump => self::VERTICAL,
            default => null,
        };
    }

    /**
     * The rules a Technical Delegate may set, with their defaults.
     *
     * @param  array<string, mixed>  $stored
     * @return array{rounds: int, cut: int, finalists: int, start_height: int, increment: int, jump_off: bool}
     */
    public static function rules(string $code, array $stored = []): array
    {
        [$start, $step] = self::BAR[$code] ?? [1200, 50];
        $rounds = max(1, min(6, (int) ($stored['rounds'] ?? 6)));

        return [
            'rounds' => $rounds,
            'cut' => max(1, min($rounds, (int) ($stored['cut'] ?? min(3, $rounds)))),
            'finalists' => max(1, min(12, (int) ($stored['finalists'] ?? 8))),
            'start_height' => max(500, (int) ($stored['start_height'] ?? $start)),
            'increment' => max(10, (int) ($stored['increment'] ?? $step)),
            'jump_off' => (bool) ($stored['jump_off'] ?? false),
        ];
    }

    /**
     * Everything the judge pad and the results service need.
     *
     * @return array{kind: string, code: string, wind: bool, rounds: int, cut: int, finalists: int, start_height: int, increment: int, jump_off: bool, heights: list<int>, range: array{0: int, 1: int}}
     */
    public static function for(Unit $unit): array
    {
        $unit->loadMissing('round.programmeItem.discipline');
        $discipline = $unit->round->programmeItem->discipline;
        $kind = self::kind($discipline->type);

        if ($kind === null) {
            throw new \InvalidArgumentException("{$discipline->code} is not a field event.");
        }

        $rules = self::rules($discipline->code, (array) ($unit->round->settings['field'] ?? []));
        $heights = array_values(array_map('intval', (array) ($unit->settings['heights'] ?? [])));
        sort($heights);

        return [
            'kind' => $kind,
            'code' => $discipline->code,
            'wind' => $discipline->wind_required,
            ...$rules,
            'heights' => $heights,
            'range' => self::SENSIBLE[$discipline->code] ?? [100, 120000],
        ];
    }
}
