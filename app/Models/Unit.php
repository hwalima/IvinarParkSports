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
 * @property array<string, mixed>|null $settings
 * @property int $seq
 * @property CarbonInterface|null $state_changed_at
 * @property-read Round $round
 */
class Unit extends Model
{
    protected $fillable = ['number', 'scheduled_at', 'status', 'settings', 'seq', 'state_changed_at'];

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

    /**
     * Every attempt ever written, corrections included.
     *
     * @return HasMany<Attempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    /**
     * The attempts that stand: not superseded by a correction.
     *
     * @return HasMany<Attempt, $this>
     */
    public function currentAttempts(): HasMany
    {
        return $this->attempts()->whereNull('superseded_at');
    }

    /**
     * Results can still be entered or corrected by the judges.
     */
    public function acceptsResults(): bool
    {
        return in_array($this->status, [
            UnitStatus::Scheduled,
            UnitStatus::CallRoomOpen,
            UnitStatus::CallRoomClosed,
            UnitStatus::InProgress,
        ], true);
    }

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'scheduled_at' => 'datetime',
            'status' => UnitStatus::class,
            'settings' => 'array',
            'seq' => 'integer',
            'state_changed_at' => 'datetime',
        ];
    }
}
