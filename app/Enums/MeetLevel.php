<?php

namespace App\Enums;

enum MeetLevel: string
{
    use HasOptions;

    case District = 'district';
    case Provincial = 'provincial';
    case National = 'national';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
