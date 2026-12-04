<?php

namespace App\Models;

use App\Enums\EventKind;
use App\Enums\EventStatus;
use App\Enums\MeetLevel;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\CarbonInterface;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Anything that happens at the venue (blueprint §1.3). A "meet" is an event
 * of kind athletics_meet; football, hire, shows and general events share the
 * same dates, sessions, space bookings and audit trail.
 *
 * @property int $id
 * @property int $venue_id
 * @property EventKind $kind
 * @property string $name
 * @property string|null $organiser
 * @property int|null $expected_attendance
 * @property MeetLevel|null $level
 * @property EventStatus $status
 * @property CarbonInterface $starts_on
 * @property CarbonInterface $ends_on
 * @property CarbonInterface|null $entry_deadline
 * @property string|null $notes
 * @property array<string, mixed>|null $settings
 */
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'venue_id', 'kind', 'name', 'organiser', 'expected_attendance', 'level', 'status',
        'starts_on', 'ends_on', 'entry_deadline', 'notes', 'settings',
    ];

    /**
     * A deleted event (even soft-deleted) must not keep holding spaces.
     */
    protected static function booted(): void
    {
        static::deleting(function (Event $event) {
            $event->bookings()->delete();
        });
    }

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    /**
     * @return HasMany<EventSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(EventSession::class)->orderBy('starts_at');
    }

    /**
     * @return HasMany<AgeGroup, $this>
     */
    public function ageGroups(): HasMany
    {
        return $this->hasMany(AgeGroup::class)->orderBy('sort')->orderBy('code')->orderBy('gender');
    }

    /**
     * @return HasMany<SpaceBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(SpaceBooking::class)->orderBy('starts_at');
    }

    /**
     * @param  Builder<Event>  $query
     */
    public function scopeOfKind(Builder $query, EventKind $kind): void
    {
        $query->where('kind', $kind);
    }

    /**
     * @param  Builder<Event>  $query
     */
    public function scopeAthletics(Builder $query): void
    {
        $query->where('kind', EventKind::AthleticsMeet);
    }

    /**
     * The calendar year age rules are reckoned against.
     */
    public function competitionYear(): int
    {
        return (int) $this->starts_on->format('Y');
    }

    /**
     * When the event's days begin and end, as datetimes.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    public function window(): array
    {
        return [$this->starts_on->copy()->startOfDay(), $this->ends_on->copy()->endOfDay()];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('events')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected function casts(): array
    {
        return [
            'kind' => EventKind::class,
            'level' => MeetLevel::class,
            'status' => EventStatus::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'entry_deadline' => 'datetime',
            'expected_attendance' => 'integer',
            'settings' => 'array',
        ];
    }
}
