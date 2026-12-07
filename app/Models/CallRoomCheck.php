<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An athlete who reported to the call room for a heat or flight
 * (blueprint 05 §9). Check-in also counts as the athlete's attendance.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $start_position_id
 * @property CarbonInterface $checked_in_at
 * @property int|null $checked_by
 * @property bool $bib_ok
 * @property string|null $notes
 */
class CallRoomCheck extends Model
{
    protected $fillable = ['start_position_id', 'checked_in_at', 'checked_by', 'bib_ok', 'notes'];

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<StartPosition, $this>
     */
    public function startPosition(): BelongsTo
    {
        return $this->belongsTo(StartPosition::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    protected function casts(): array
    {
        return ['checked_in_at' => 'datetime', 'bib_ok' => 'boolean'];
    }
}
