<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The starter's START on the synced clock (blueprint 08 §7). A recall after
 * a false start marks it recalled; the heat then waits for a new START.
 *
 * @property int $id
 * @property string $uuid
 * @property int $unit_id
 * @property int $server_time_ms
 * @property string $source
 * @property CarbonInterface|null $recalled_at
 * @property int|null $entered_by
 * @property string|null $client_id
 * @property int|null $device_id
 * @property CarbonInterface $created_at
 */
class StartSignal extends Model
{
    protected $fillable = ['uuid', 'server_time_ms', 'source', 'recalled_at', 'entered_by', 'client_id', 'device_id'];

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
            'server_time_ms' => 'integer',
            'recalled_at' => 'datetime',
        ];
    }
}
