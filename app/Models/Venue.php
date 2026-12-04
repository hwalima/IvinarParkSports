<?php

namespace App\Models;

use Database\Factories\VenueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $short_name
 * @property int $lane_count
 * @property string $timezone
 * @property string|null $address
 * @property string|null $notes
 */
class Venue extends Model
{
    /** @use HasFactory<VenueFactory> */
    use HasFactory;

    protected $fillable = ['name', 'short_name', 'lane_count', 'timezone', 'address', 'notes'];

    /**
     * @return HasMany<VenueArea, $this>
     */
    public function areas(): HasMany
    {
        return $this->hasMany(VenueArea::class)->orderBy('sort')->orderBy('name');
    }

    /**
     * @return HasMany<Meet, $this>
     */
    public function meets(): HasMany
    {
        return $this->hasMany(Meet::class);
    }

    protected function casts(): array
    {
        return ['lane_count' => 'integer'];
    }
}
