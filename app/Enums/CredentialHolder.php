<?php

namespace App\Enums;

/**
 * What a credential's holder_id points at (blueprint 03 Part D). A guest has
 * no row anywhere else: the name on the credential is all there is.
 */
enum CredentialHolder: string
{
    use HasOptions;

    case Athlete = 'athlete';
    case User = 'user';
    case Guest = 'guest';

    public function label(): string
    {
        return match ($this) {
            self::Athlete => 'Athlete',
            self::User => 'Staff account',
            self::Guest => 'Guest',
        };
    }
}
