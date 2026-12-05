<?php

namespace App\Models;

use App\Enums\RoundType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Heats, semi-finals, final or a field qualification round.
 *
 * @property int $id
 * @property int $programme_item_id
 * @property RoundType $type
 * @property int $sort
 * @property int|null $qualify_by_place
 * @property int|null $qualify_by_time
 * @property array<string, mixed>|null $settings
 * @property-read ProgrammeItem $programmeItem
 */
class Round extends Model
{
    protected $fillable = ['type', 'sort', 'qualify_by_place', 'qualify_by_time', 'settings'];

    /**
     * @return BelongsTo<ProgrammeItem, $this>
     */
    public function programmeItem(): BelongsTo
    {
        return $this->belongsTo(ProgrammeItem::class);
    }

    /**
     * @return HasMany<Unit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class)->orderBy('number');
    }

    protected function casts(): array
    {
        return [
            'type' => RoundType::class,
            'sort' => 'integer',
            'qualify_by_place' => 'integer',
            'qualify_by_time' => 'integer',
            'settings' => 'array',
        ];
    }
}
