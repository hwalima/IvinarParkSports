<?php

namespace App\Models;

use App\Enums\VenueAreaType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $venue_id
 * @property VenueAreaType $type
 * @property string $name
 * @property int $sort
 * @property bool $is_active
 */
class VenueArea extends Model
{
    protected $fillable = ['type', 'name', 'sort', 'is_active'];

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    protected function casts(): array
    {
        return [
            'type' => VenueAreaType::class,
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }
}
