<?php

namespace App\Enums;

enum EntryStatus: string
{
    use HasOptions;

    case Entered = 'entered';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Entered => 'Entered',
            self::Withdrawn => 'Withdrawn',
        };
    }
}
