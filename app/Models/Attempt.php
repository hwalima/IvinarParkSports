<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One field attempt (blueprint 03). Append-only: a correction is a new
 * row with a higher version; the row it replaces gets superseded_at.
 *
 * @property int $id
 * @property string $uuid
 * @property int $unit_id
 * @property int $start_position_id
 * @property int $round_no
 * @property int $height
 * @property int $attempt_no
 * @property string $result
 * @property string|null $mark_raw
 * @property int|null $mark_numeric
 * @property string|null $wind
 * @property int $version
 * @property int|null $supersedes_id
 * @property CarbonInterface|null $superseded_at
 * @property int|null $entered_by
 * @property string|null $client_id
 * @property int|null $device_id
 * @property CarbonInterface|null $entered_at
 * @property CarbonInterface $created_at
 * @property-read User|null $enteredBy
 */
class Attempt extends Model
{
    public const MARK = 'mark';

    public const FOUL = 'X';

    public const PASS = '-';

    public const CLEAR = 'O';

    public const RETIRED = 'r';

    public const VOID = 'void';

    protected $fillable = [
        'uuid', 'start_position_id', 'round_no', 'height', 'attempt_no', 'result', 'mark_raw',
        'mark_numeric', 'wind', 'version', 'supersedes_id', 'superseded_at', 'entered_by',
        'client_id', 'device_id', 'entered_at',
    ];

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
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /**
     * @return BelongsTo<Attempt, $this>
     */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(Attempt::class, 'supersedes_id');
    }

    protected function casts(): array
    {
        return [
            'round_no' => 'integer',
            'height' => 'integer',
            'attempt_no' => 'integer',
            'mark_numeric' => 'integer',
            'wind' => 'decimal:1',
            'version' => 'integer',
            'superseded_at' => 'datetime',
            'entered_at' => 'datetime',
        ];
    }
}
