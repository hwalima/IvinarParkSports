<?php

namespace App\Enums;

enum VenueAreaType: string
{
    use HasOptions;

    case Track = 'track';
    case LongTripleJump = 'lj_tj';
    case HighJump = 'hj';
    case PoleVault = 'pv';
    case ShotPut = 'sp';
    case DiscusHammer = 'dt_ht';
    case Javelin = 'jt';
    case CallRoom = 'call_room';
    case Gate = 'gate';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Track => 'Track',
            self::LongTripleJump => 'Long / triple jump',
            self::HighJump => 'High jump',
            self::PoleVault => 'Pole vault',
            self::ShotPut => 'Shot put circle',
            self::DiscusHammer => 'Discus / hammer cage',
            self::Javelin => 'Javelin runway',
            self::CallRoom => 'Call room',
            self::Gate => 'Gate',
            self::Other => 'Other',
        };
    }
}
