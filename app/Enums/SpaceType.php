<?php

namespace App\Enums;

/**
 * Kinds of space at the venue (blueprint 09 §1). Athletics areas keep their
 * short codes; the rest serve football, hire and shows.
 */
enum SpaceType: string
{
    use HasOptions;

    case Track = 'track';
    case LongTripleJump = 'lj_tj';
    case HighJump = 'hj';
    case PoleVault = 'pv';
    case ShotPut = 'sp';
    case DiscusHammer = 'dt_ht';
    case Javelin = 'jt';
    case Pitch = 'pitch';
    case Field = 'field';
    case Hall = 'hall';
    case Lounge = 'lounge';
    case Stage = 'stage';
    case Stand = 'stand';
    case Parking = 'parking';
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
            self::Pitch => 'Football pitch',
            self::Field => 'Open field',
            self::Hall => 'Hall',
            self::Lounge => 'Lounge / VIP',
            self::Stage => 'Stage area',
            self::Stand => 'Grandstand / seating',
            self::Parking => 'Parking',
            self::CallRoom => 'Call room',
            self::Gate => 'Gate',
            self::Other => 'Other',
        };
    }

    /**
     * Athletics competition areas (used by the discipline catalogue).
     */
    public function isAthletics(): bool
    {
        return in_array($this, [self::Track, self::LongTripleJump, self::HighJump, self::PoleVault, self::ShotPut, self::DiscusHammer, self::Javelin], true);
    }
}
