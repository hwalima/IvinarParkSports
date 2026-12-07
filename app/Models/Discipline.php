<?php

namespace App\Models;

use App\Enums\DisciplineType;
use App\Enums\SpaceType;
use Database\Factories\DisciplineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An athletics discipline in the catalogue (100m, Triple jump...). A meet's
 * programme offers disciplines per age group (blueprint 05 §1).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property DisciplineType $type
 * @property SpaceType|null $space_type
 * @property bool $wind_required
 * @property int|null $relay_legs
 * @property int $sort
 * @property bool $is_active
 */
class Discipline extends Model
{
    /** @use HasFactory<DisciplineFactory> */
    use HasFactory;

    protected $fillable = ['code', 'name', 'type', 'space_type', 'wind_required', 'relay_legs', 'sort', 'is_active'];

    protected function casts(): array
    {
        return [
            'type' => DisciplineType::class,
            'space_type' => SpaceType::class,
            'wind_required' => 'boolean',
            'relay_legs' => 'integer',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
