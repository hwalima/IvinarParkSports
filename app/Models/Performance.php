<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One athlete's standing in a heat beyond the watches: DNS, DNF, DQ with
 * the rule, a false-start warning, or a time set by the Chief Timekeeper.
 * Append-only, like attempts.
 *
 * @property int $id
 * @property string $uuid
 * @property int $unit_id
 * @property int $start_position_id
 * @property string $status
 * @property string|null $dq_rule
 * @property bool $warned
 * @property int|null $time_ms
 * @property int $version
 * @property int|null $supersedes_id
 * @property CarbonInterface|null $superseded_at
 * @property int|null $entered_by
 * @property string|null $client_id
 * @property int|null $device_id
 */
class Performance extends Model
{
    public const OK = 'ok';

    public const DNS = 'dns';

    public const DNF = 'dnf';

    public const DQ = 'dq';

    public const STATUSES = [self::OK, self::DNS, self::DNF, self::DQ];

    protected $fillable = [
        'uuid', 'start_position_id', 'status', 'dq_rule', 'warned', 'time_ms', 'version',
        'supersedes_id', 'superseded_at', 'entered_by', 'client_id', 'device_id',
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

    protected function casts(): array
    {
        return [
            'warned' => 'boolean',
            'time_ms' => 'integer',
            'version' => 'integer',
            'superseded_at' => 'datetime',
        ];
    }
}
