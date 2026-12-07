<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One timekeeper's watch for one lane or finishing place (blueprint 05 §7).
 * Either a stop on the synced clock (stop_at_ms) or a reading typed from a
 * stopwatch (elapsed_ms). Append-only: a correction supersedes the row.
 *
 * @property int $id
 * @property string $uuid
 * @property int $unit_id
 * @property string $target
 * @property int $target_no
 * @property int $watch_no
 * @property int|null $stop_at_ms
 * @property int|null $elapsed_ms
 * @property bool $void
 * @property int $version
 * @property int|null $supersedes_id
 * @property CarbonInterface|null $superseded_at
 * @property int|null $entered_by
 * @property string|null $client_id
 * @property int|null $device_id
 * @property CarbonInterface $created_at
 */
class HandTime extends Model
{
    public const LANE = 'lane';

    public const PLACE = 'place';

    protected $fillable = [
        'uuid', 'target', 'target_no', 'watch_no', 'stop_at_ms', 'elapsed_ms', 'void', 'version',
        'supersedes_id', 'superseded_at', 'entered_by', 'client_id', 'device_id',
    ];

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    protected function casts(): array
    {
        return [
            'target_no' => 'integer',
            'watch_no' => 'integer',
            'stop_at_ms' => 'integer',
            'elapsed_ms' => 'integer',
            'void' => 'boolean',
            'version' => 'integer',
            'superseded_at' => 'datetime',
        ];
    }
}
