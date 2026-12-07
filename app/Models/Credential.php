<?php

namespace App\Models;

use App\Enums\AccreditationCategory;
use App\Enums\CredentialHolder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An accreditation tag (blueprint 06 §1–2). The QR on it is signed on
 * demand by CredentialSigner; nothing personal goes into the QR.
 *
 * @property int $id
 * @property string $uuid
 * @property int $event_id
 * @property CredentialHolder $holder_type
 * @property int|null $holder_id
 * @property string $name
 * @property string|null $organisation
 * @property string|null $role_title
 * @property AccreditationCategory $category
 * @property list<int> $zones
 * @property CarbonInterface $valid_from
 * @property CarbonInterface $valid_to
 * @property CarbonInterface|null $printed_at
 * @property int $print_count
 * @property CarbonInterface|null $revoked_at
 * @property int|null $revoked_by
 * @property string|null $revoked_reason
 * @property int|null $issued_by
 * @property CarbonInterface $created_at
 */
class Credential extends Model
{
    use LogsActivity;

    protected $fillable = [
        'uuid', 'event_id', 'holder_type', 'holder_id', 'name', 'organisation', 'role_title',
        'category', 'zones', 'valid_from', 'valid_to', 'issued_by',
    ];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * The athlete, when the holder is one (for the photo on the tag).
     *
     * @return BelongsTo<Athlete, $this>
     */
    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'holder_id');
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('accreditation')
            ->logOnly(['name', 'organisation', 'role_title', 'category', 'zones', 'valid_from', 'valid_to', 'revoked_at', 'revoked_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected function casts(): array
    {
        return [
            'holder_type' => CredentialHolder::class,
            'category' => AccreditationCategory::class,
            'zones' => 'array',
            'valid_from' => 'date',
            'valid_to' => 'date',
            'printed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
