<?php

namespace App\Models;

use App\Enums\Gender;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $event_id
 * @property string $code
 * @property Gender $gender
 * @property Carbon $dob_from
 * @property Carbon $dob_to
 * @property int $sort
 */
class AgeGroup extends Model
{
    protected $fillable = ['code', 'gender', 'dob_from', 'dob_to', 'sort'];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function label(): string
    {
        return $this->code.' '.$this->gender->label();
    }

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'dob_from' => 'date',
            'dob_to' => 'date',
            'sort' => 'integer',
        ];
    }
}
