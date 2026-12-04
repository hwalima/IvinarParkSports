<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An event's claim on a space for a time window (blueprint §7.17). Setup
 * and teardown time count when checking for clashes.
 *
 * @property int $id
 * @property int $event_id
 * @property int $space_id
 * @property CarbonInterface $starts_at
 * @property CarbonInterface $ends_at
 * @property int $setup_minutes
 * @property int $teardown_minutes
 * @property BookingStatus $status
 * @property string|null $notes
 */
class SpaceBooking extends Model
{
    use LogsActivity;

    protected $fillable = ['space_id', 'starts_at', 'ends_at', 'setup_minutes', 'teardown_minutes', 'status', 'notes'];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<Space, $this>
     */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /**
     * When the space is actually tied up, including setup and teardown.
     */
    public function blockedFrom(): CarbonInterface
    {
        return $this->starts_at->copy()->subMinutes($this->setup_minutes);
    }

    public function blockedUntil(): CarbonInterface
    {
        return $this->ends_at->copy()->addMinutes($this->teardown_minutes);
    }

    /**
     * Live bookings of a space that overlap [from, until) once their own
     * setup and teardown are counted. Cancelled bookings never clash.
     *
     * @param  Builder<SpaceBooking>  $query
     */
    public function scopeOverlapping(Builder $query, int $spaceId, CarbonInterface $from, CarbonInterface $until): void
    {
        // Narrow in SQL with a generous margin, then refine in PHP so the
        // per-booking setup/teardown minutes work on SQLite and MySQL alike.
        $query->where('space_id', $spaceId)
            ->where('status', '!=', BookingStatus::Cancelled)
            ->where('starts_at', '<', $until->copy()->addDay())
            ->where('ends_at', '>', $from->copy()->subDay());
    }

    public function overlaps(CarbonInterface $from, CarbonInterface $until): bool
    {
        return $this->blockedFrom()->lt($until) && $this->blockedUntil()->gt($from);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('bookings')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'setup_minutes' => 'integer',
            'teardown_minutes' => 'integer',
            'status' => BookingStatus::class,
        ];
    }
}
