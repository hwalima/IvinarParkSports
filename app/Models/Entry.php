<?php

namespace App\Models;

use App\Enums\EntryStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An athlete (or, for relays, a school team) entered in a programme item.
 * The seed mark is kept as typed and as a number for sorting: milliseconds
 * for times, millimetres for distances and heights.
 *
 * @property int $id
 * @property int $programme_item_id
 * @property int|null $athlete_id
 * @property int $organisation_id
 * @property string|null $team_name
 * @property list<int>|null $members
 * @property string|null $seed_mark
 * @property int|null $seed_value
 * @property EntryStatus $status
 * @property bool $is_late
 * @property int|null $created_by
 * @property-read ProgrammeItem $programmeItem
 * @property-read Athlete|null $athlete
 * @property-read Organisation $school
 */
class Entry extends Model
{
    use LogsActivity;

    protected $fillable = [
        'athlete_id', 'organisation_id', 'team_name', 'members', 'seed_mark', 'seed_value',
        'status', 'is_late', 'created_by',
    ];

    /**
     * @return BelongsTo<ProgrammeItem, $this>
     */
    public function programmeItem(): BelongsTo
    {
        return $this->belongsTo(ProgrammeItem::class);
    }

    /**
     * @return BelongsTo<Athlete, $this>
     */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id')->withTrashed();
    }

    /**
     * @return HasMany<StartPosition, $this>
     */
    public function startPositions(): HasMany
    {
        return $this->hasMany(StartPosition::class);
    }

    /**
     * @param  Builder<Entry>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', EntryStatus::Entered);
    }

    public function displayName(): string
    {
        return $this->athlete?->fullName() ?? $this->team_name ?? $this->school->name;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('entries')
            ->logOnly(['programme_item_id', 'athlete_id', 'organisation_id', 'team_name', 'members', 'seed_mark', 'status', 'is_late'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected function casts(): array
    {
        return [
            'members' => 'array',
            'seed_value' => 'integer',
            'status' => EntryStatus::class,
            'is_late' => 'boolean',
        ];
    }
}
