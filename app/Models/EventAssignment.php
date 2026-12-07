<?php

namespace App\Models;

use App\Enums\AssignmentRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who writes what (blueprint 04 §2). Scope: a unit, a programme item, or
 * the whole meet when both are null. The most specific scope that has any
 * assignment for a role decides; with none at all the role permission
 * alone decides, as before.
 *
 * @property int $id
 * @property int $event_id
 * @property int|null $programme_item_id
 * @property int|null $unit_id
 * @property int $user_id
 * @property int|null $device_id
 * @property AssignmentRole $role
 * @property int|null $target_no lane or finishing place, for timekeepers
 * @property int|null $watch_no
 * @property bool $is_writer
 * @property int|null $assigned_by
 */
class EventAssignment extends Model
{
    protected $fillable = ['event_id', 'programme_item_id', 'unit_id', 'user_id', 'device_id', 'role', 'target_no', 'watch_no', 'is_writer', 'assigned_by'];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<ProgrammeItem, $this>
     */
    public function programmeItem(): BelongsTo
    {
        return $this->belongsTo(ProgrammeItem::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /**
     * "Lane 3 · watch 2", "Place 1", or null.
     */
    public function slot(?string $mode = 'lane'): ?string
    {
        if ($this->role !== AssignmentRole::Timekeeper) {
            return null;
        }
        $parts = [];
        if ($this->target_no !== null) {
            $parts[] = ($mode === 'place' ? 'Place ' : 'Lane ').$this->target_no;
        }
        if ($this->watch_no !== null) {
            $parts[] = 'watch '.$this->watch_no;
        }

        return $parts === [] ? null : ucfirst(implode(' · ', $parts));
    }

    protected function casts(): array
    {
        return [
            'role' => AssignmentRole::class,
            'is_writer' => 'boolean',
            'target_no' => 'integer',
            'watch_no' => 'integer',
        ];
    }
}
