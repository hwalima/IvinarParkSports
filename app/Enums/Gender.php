<?php

namespace App\Enums;

/**
 * Competition category. School athletics labels them Girls / Boys.
 */
enum Gender: string
{
    use HasOptions;

    case Female = 'female';
    case Male = 'male';

    public function label(): string
    {
        return match ($this) {
            self::Female => 'Girls',
            self::Male => 'Boys',
        };
    }

    public static function fromLoose(string $value): ?self
    {
        return match (strtolower(trim($value))) {
            'f', 'female', 'girl', 'girls', 'g' => self::Female,
            'm', 'male', 'boy', 'boys', 'b' => self::Male,
            default => null,
        };
    }
}
