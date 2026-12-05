<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An athlete taking part in an event, with their bib number for it.
 *
 * @property int $id
 * @property int $event_id
 * @property int $athlete_id
 * @property int|null $bib
 * @property-read Athlete $athlete
 */
class EventAthlete extends Model
{
    protected $fillable = ['athlete_id', 'bib'];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<Athlete, $this>
     */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class)->withTrashed();
    }

    protected function casts(): array
    {
        return ['bib' => 'integer'];
    }
}
