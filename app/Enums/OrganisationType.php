<?php

namespace App\Enums;

/**
 * The NASH hierarchy: Province → District → (Cluster) → School.
 */
enum OrganisationType: string
{
    use HasOptions;

    case Province = 'province';
    case District = 'district';
    case Cluster = 'cluster';
    case School = 'school';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Which types may be this type's parent.
     *
     * @return list<self>
     */
    public function allowedParents(): array
    {
        return match ($this) {
            self::Province => [],
            self::District => [self::Province],
            self::Cluster => [self::District],
            self::School => [self::District, self::Cluster],
        };
    }
}
