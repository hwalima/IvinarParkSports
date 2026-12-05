<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where an entry starts in a unit: a lane (track) and/or an order (field,
 * waterfall starts).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $entry_id
 * @property int|null $lane
 * @property int $position
 * @property-read Entry $entry
 */
class StartPosition extends Model
{
    protected $fillable = ['entry_id', 'lane', 'position'];

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    protected function casts(): array
    {
        return ['lane' => 'integer', 'position' => 'integer'];
    }
}
