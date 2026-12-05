<?php

namespace App\Enums;

enum DisciplineType: string
{
    use HasOptions;

    case Track = 'track';
    case Relay = 'relay';
    case HorizontalJump = 'horizontal_jump';
    case VerticalJump = 'vertical_jump';
    case Throw = 'throw';
    case Combined = 'combined';

    public function label(): string
    {
        return match ($this) {
            self::Track => 'Track',
            self::Relay => 'Relay',
            self::HorizontalJump => 'Horizontal jump',
            self::VerticalJump => 'Vertical jump',
            self::Throw => 'Throw',
            self::Combined => 'Combined',
        };
    }

    /**
     * What a mark in this discipline measures.
     */
    public function unit(): string
    {
        return match ($this) {
            self::Track, self::Relay => 'time',
            self::HorizontalJump, self::Throw => 'distance',
            self::VerticalJump => 'height',
            self::Combined => 'points',
        };
    }
}
