<?php

namespace App\Models;

use App\Enums\MeetLevel;
use App\Enums\MeetStatus;
use Database\Factories\MeetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property int $venue_id
 * @property string $name
 * @property MeetLevel $level
 * @property MeetStatus $status
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property Carbon|null $entry_deadline
 * @property string|null $notes
 */
class Meet extends Model
{
    /** @use HasFactory<MeetFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = ['venue_id', 'name', 'level', 'status', 'starts_on', 'ends_on', 'entry_deadline', 'notes'];

    /**
     * @return BelongsTo<Venue, $this>
     */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    /**
     * @return HasMany<MeetSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(MeetSession::class)->orderBy('starts_at');
    }

    /**
     * @return HasMany<AgeGroup, $this>
     */
    public function ageGroups(): HasMany
    {
        return $this->hasMany(AgeGroup::class)->orderBy('sort')->orderBy('code')->orderBy('gender');
    }

    /**
     * The calendar year the meet's age rules are reckoned against.
     */
    public function competitionYear(): int
    {
        return (int) $this->starts_on->format('Y');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('meets')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected function casts(): array
    {
        return [
            'level' => MeetLevel::class,
            'status' => MeetStatus::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'entry_deadline' => 'datetime',
        ];
    }
}
