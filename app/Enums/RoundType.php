<?php

namespace App\Enums;

enum RoundType: string
{
    use HasOptions;

    case Heat = 'heat';
    case Semi = 'semi';
    case Final = 'final';
    case Qualification = 'qualification';

    public function label(): string
    {
        return match ($this) {
            self::Heat => 'Heats',
            self::Semi => 'Semi-finals',
            self::Final => 'Final',
            self::Qualification => 'Qualification',
        };
    }

    /**
     * What one unit of this round is called: "Heat 2", "Flight A"...
     */
    public function unitLabel(bool $field, int $number): string
    {
        if ($field) {
            return $this === self::Final ? 'Final' : 'Flight '.chr(64 + $number);
        }

        return match ($this) {
            self::Final => 'Final',
            self::Semi => 'Semi '.$number,
            default => 'Heat '.$number,
        };
    }
}
