<?php

namespace App\Models;

use App\Enums\DisciplineType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One line of a meet programme: a discipline for one age group, e.g.
 * "Girls U17 100m", placed in a session and a space (blueprint 05 §1).
 *
 * @property int $id
 * @property int $event_id
 * @property int $discipline_id
 * @property int $age_group_id
 * @property int|null $event_session_id
 * @property int|null $space_id
 * @property CarbonInterface|null $scheduled_at
 * @property int|null $entry_limit_per_school
 * @property-read Event $event
 * @property-read Discipline $discipline
 * @property-read AgeGroup $ageGroup
 * @property-read EventSession|null $session
 * @property-read Space|null $space
 */
class ProgrammeItem extends Model
{
    use LogsActivity;

    protected $fillable = ['discipline_id', 'age_group_id', 'event_session_id', 'space_id', 'scheduled_at', 'entry_limit_per_school'];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<Discipline, $this>
     */
    public function discipline(): BelongsTo
    {
        return $this->belongsTo(Discipline::class);
    }

    /**
     * @return BelongsTo<AgeGroup, $this>
     */
    public function ageGroup(): BelongsTo
    {
        return $this->belongsTo(AgeGroup::class);
    }

    /**
     * @return BelongsTo<EventSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(EventSession::class, 'event_session_id');
    }

    /**
     * @return BelongsTo<Space, $this>
     */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /**
     * @return HasMany<Entry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    /**
     * @return HasMany<Round, $this>
     */
    public function rounds(): HasMany
    {
        return $this->hasMany(Round::class)->orderBy('sort');
    }

    /**
     * @return HasManyThrough<Unit, Round, $this>
     */
    public function units(): HasManyThrough
    {
        return $this->hasManyThrough(Unit::class, Round::class);
    }

    /**
     * "Girls U17 100m".
     */
    public function title(): string
    {
        return $this->ageGroup->label().' '.$this->discipline->name;
    }

    public function isRelay(): bool
    {
        return $this->discipline->type === DisciplineType::Relay;
    }

    public function entryLimit(): int
    {
        return $this->entry_limit_per_school ?? $this->event->entryRules()['per_school_per_item'];
    }

    /**
     * True once any heat or flight has moved past "scheduled".
     */
    public function hasStarted(): bool
    {
        return $this->units()->where('units.status', '!=', 'scheduled')->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('programme')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'entry_limit_per_school' => 'integer',
        ];
    }
}
