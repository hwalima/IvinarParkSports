<?php

namespace App\Models;

use App\Enums\AccreditationCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One zone of an event's access matrix (blueprint 06 §1). The number is
 * printed big on the tag; categories say who gets the zone by default.
 *
 * @property int $id
 * @property int $event_id
 * @property int $number
 * @property string $name
 * @property list<string>|null $categories
 */
class AccessZone extends Model
{
    protected $fillable = ['event_id', 'number', 'name', 'categories'];

    /**
     * The default matrix (blueprint 06 §1): Z1 field of play, Z2 call room
     * and warm-up, Z3 officials and results, Z4 media, Z5 VIP, Z6 expo and
     * Z7 stands for everyone. Camera operators get Z4 on their own tag.
     *
     * @return list<array{number: int, name: string, categories: list<string>}>
     */
    public static function defaults(): array
    {
        $a = AccreditationCategory::Athlete->value;
        $team = AccreditationCategory::TeamOfficial->value;
        $tech = AccreditationCategory::TechnicalOfficial->value;
        $staff = AccreditationCategory::Staff->value;
        $media = AccreditationCategory::Media->value;
        $vip = AccreditationCategory::Vip->value;

        $all = AccreditationCategory::values();

        return [
            ['number' => 1, 'name' => 'Field of play', 'categories' => [$a, $tech]],
            ['number' => 2, 'name' => 'Call room and warm-up', 'categories' => [$a, $team]],
            ['number' => 3, 'name' => 'Officials and results office', 'categories' => [$tech, $staff]],
            ['number' => 4, 'name' => 'Media area', 'categories' => [$media]],
            ['number' => 5, 'name' => 'VIP area', 'categories' => [$vip]],
            ['number' => 6, 'name' => 'Expo village', 'categories' => $all],
            ['number' => 7, 'name' => 'Stands', 'categories' => $all],
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    protected function casts(): array
    {
        return ['categories' => 'array'];
    }
}
