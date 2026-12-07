<?php

namespace App\Models;

use App\Enums\SpaceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bookable part of the venue (blueprint 09 §1): the track, a field area,
 * the pitch, the hall, parking...
 *
 * @property int $id
 * @property int $venue_id
 * @property SpaceType $type
 * @property string $name
 * @property int|null $capacity
 * @property bool $is_bookable
 * @property int $sort
 * @property bool $is_active
 */
class Space extends Model
{
    protected $fillable = ['type', 'name', 'capacity', 'is_bookable', 'sort', 'is_active'];

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    /**
     * @return HasMany<SpaceBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(SpaceBooking::class);
    }

    protected function casts(): array
    {
        return [
            'type' => SpaceType::class,
            'capacity' => 'integer',
            'is_bookable' => 'boolean',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }
}
