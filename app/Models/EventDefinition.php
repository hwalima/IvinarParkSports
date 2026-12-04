<?php

namespace App\Models;

use App\Enums\EventType;
use App\Enums\VenueAreaType;
use Database\Factories\EventDefinitionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property EventType $type
 * @property VenueAreaType|null $area_type
 * @property bool $wind_required
 * @property int|null $relay_legs
 * @property int $sort
 * @property bool $is_active
 */
class EventDefinition extends Model
{
    /** @use HasFactory<EventDefinitionFactory> */
    use HasFactory;

    protected $fillable = ['code', 'name', 'type', 'area_type', 'wind_required', 'relay_legs', 'sort', 'is_active'];

    protected function casts(): array
    {
        return [
            'type' => EventType::class,
            'area_type' => VenueAreaType::class,
            'wind_required' => 'boolean',
            'relay_legs' => 'integer',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
