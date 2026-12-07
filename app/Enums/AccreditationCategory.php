<?php

namespace App\Enums;

/**
 * Who a tag is for (blueprint 06 §1). The colour is the band printed across
 * the tag, so a steward can tell the category from across a gate.
 */
enum AccreditationCategory: string
{
    use HasOptions;

    case Athlete = 'athlete';
    case TeamOfficial = 'team_official';
    case TechnicalOfficial = 'technical_official';
    case Staff = 'staff';
    case Media = 'media';
    case Vip = 'vip';
    case Vendor = 'vendor';
    case Spectator = 'spectator';

    public function label(): string
    {
        return match ($this) {
            self::Athlete => 'Athlete',
            self::TeamOfficial => 'Team official',
            self::TechnicalOfficial => 'Technical official',
            self::Staff => 'Volunteer / staff',
            self::Media => 'Media',
            self::Vip => 'VIP / sponsor',
            self::Vendor => 'Vendor / exhibitor',
            self::Spectator => 'Spectator',
        };
    }

    /** Band colour on the printed tag. */
    public function colour(): string
    {
        return match ($this) {
            self::Athlete => '#2563eb',
            self::TeamOfficial => '#16a34a',
            self::TechnicalOfficial => '#dc2626',
            self::Staff => '#f97316',
            self::Media => '#7c3aed',
            self::Vip => '#fcb913',
            self::Vendor => '#0d9488',
            self::Spectator => '#6b7280',
        };
    }

    /** Text colour that reads on the band (ink on gold, white elsewhere). */
    public function ink(): string
    {
        return $this === self::Vip ? '#0a0a0a' : '#ffffff';
    }

    /** One letter printed large on the band. */
    public function letter(): string
    {
        return match ($this) {
            self::Athlete => 'A',
            self::TeamOfficial => 'T',
            self::TechnicalOfficial => 'O',
            self::Staff => 'S',
            self::Media => 'M',
            self::Vip => 'V',
            self::Vendor => 'E',
            self::Spectator => 'P',
        };
    }

    /**
     * Category, label and colours for the front end.
     *
     * @return list<array{value: string, label: string, colour: string, ink: string, letter: string}>
     */
    public static function palette(): array
    {
        return array_map(fn (self $c) => [
            'value' => $c->value,
            'label' => $c->label(),
            'colour' => $c->colour(),
            'ink' => $c->ink(),
            'letter' => $c->letter(),
        ], self::cases());
    }
}
