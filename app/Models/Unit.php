<?php

namespace App\Models;

use App\Enums\UnitStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A heat (track) or a flight (field): the thing officials actually run.
 *
 * @property int $id
 * @property int $round_id
 * @property int $number
 * @property CarbonInterface|null $scheduled_at
 * @property UnitStatus $status
 * @property CarbonInterface|null $state_changed_at
 * @property-read Round $round
 */
class Unit extends Model
{
    protected $fillable = ['number', 'scheduled_at', 'status', 'state_changed_at'];

    /**
     * @return BelongsTo<Round, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    /**
     * @return HasMany<StartPosition, $this>
     */
    public function startPositions(): HasMany
    {
        return $this->hasMany(StartPosition::class)->orderBy('position');
    }

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'scheduled_at' => 'datetime',
            'status' => UnitStatus::class,
            'state_changed_at' => 'datetime',
        ];
    }
}
