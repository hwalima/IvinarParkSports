<?php

namespace App\Models;

use App\Enums\OrganisationType;
use Database\Factories\OrganisationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Provinces, districts, clusters and schools (blueprint §8.2).
 *
 * @property int $id
 * @property OrganisationType $type
 * @property string $name
 * @property string|null $short_name
 * @property string|null $code
 * @property int|null $parent_id
 * @property string|null $primary_colour
 * @property string|null $secondary_colour
 * @property string|null $logo_path
 * @property string|null $contact_name
 * @property string|null $contact_phone
 * @property string|null $contact_email
 */
class Organisation extends Model
{
    /** @use HasFactory<OrganisationFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'type', 'name', 'short_name', 'code', 'parent_id', 'primary_colour', 'secondary_colour',
        'contact_name', 'contact_phone', 'contact_email',
    ];

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Organisation, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Athlete, $this>
     */
    public function athletes(): HasMany
    {
        return $this->hasMany(Athlete::class);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('registry')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected function casts(): array
    {
        return ['type' => OrganisationType::class];
    }
}
