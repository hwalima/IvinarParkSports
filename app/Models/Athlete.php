<?php

namespace App\Models;

use App\Enums\Gender;
use Database\Factories\AthleteFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An athlete keeps one record (and one athlete number) from District to
 * National. The birth certificate / ID number is encrypted at rest.
 *
 * @property int $id
 * @property string $uuid
 * @property string|null $athlete_number
 * @property string $first_name
 * @property string $last_name
 * @property Gender $gender
 * @property Carbon $dob
 * @property int $organisation_id
 * @property string|null $id_number
 * @property string|null $photo_path
 */
class Athlete extends Model
{
    /** @use HasFactory<AthleteFactory> */
    use HasFactory, HasUuids, LogsActivity, SoftDeletes;

    protected $fillable = ['first_name', 'last_name', 'gender', 'dob', 'organisation_id', 'id_number'];

    protected $hidden = ['id_number'];

    protected static function booted(): void
    {
        // Athlete numbers are stable and readable: A + zero-padded id.
        static::created(function (Athlete $athlete): void {
            if ($athlete->athlete_number === null) {
                $athlete->athlete_number = 'A'.str_pad((string) $athlete->id, 5, '0', STR_PAD_LEFT);
                $athlete->saveQuietly();
            }
        });
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    public function fullName(): string
    {
        return $this->first_name.' '.$this->last_name;
    }

    /**
     * Age on 31 December of the given year, the usual school-sport reckoning.
     */
    public function ageAtEndOf(int $year): int
    {
        return (int) $this->dob->diffInYears(Carbon::create($year, 12, 31));
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    /**
     * Same first name, last name, date of birth and school (case-insensitive).
     */
    public static function findDuplicate(string $firstName, string $lastName, string $dob, int $organisationId, ?int $ignoreId = null): ?self
    {
        return self::query()
            ->whereRaw('lower(first_name) = ?', [mb_strtolower(trim($firstName))])
            ->whereRaw('lower(last_name) = ?', [mb_strtolower(trim($lastName))])
            ->whereDate('dob', $dob)
            ->where('organisation_id', $organisationId)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->first();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('registry')
            ->logOnly(['first_name', 'last_name', 'gender', 'dob', 'organisation_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'dob' => 'date',
            'id_number' => 'encrypted',
        ];
    }
}
