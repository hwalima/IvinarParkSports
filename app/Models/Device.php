<?php

namespace App\Models;

use App\Enums\DeviceType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A phone, tablet or laptop that runs a pad (blueprint 03 Part B, 05 §11).
 * It registers itself under the uuid its pad keeps in local storage. A
 * revoked device's outbox is refused and its session signed out.
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $user_id
 * @property DeviceType|null $type
 * @property string $name
 * @property string|null $user_agent
 * @property string|null $ip
 * @property CarbonInterface|null $last_seen_at
 * @property CarbonInterface|null $revoked_at
 * @property int|null $revoked_by
 * @property string|null $revoked_reason
 * @property CarbonInterface $created_at
 */
class Device extends Model
{
    /** Session key holding the device this browser session registered. */
    public const SESSION = 'arena.device';

    protected $fillable = ['uuid', 'user_id', 'type', 'name', 'user_agent', 'ip', 'last_seen_at'];

    /**
     * The official who used it last.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    /**
     * @return HasMany<EventAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(EventAssignment::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /**
     * How many result rows this device wrote. A device with results is
     * never deleted, only revoked.
     */
    public function resultCount(): int
    {
        $total = 0;
        foreach ([Attempt::class, StartSignal::class, HandTime::class, Performance::class] as $model) {
            $total += $model::query()->where('device_id', $this->id)->count();
        }

        return $total;
    }

    /**
     * "Chrome on Android" from a user agent, for a first name.
     */
    public static function nameFrom(?string $agent): string
    {
        $agent ??= '';
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox') => 'Firefox',
            str_contains($agent, 'Chrome') => 'Chrome',
            str_contains($agent, 'Safari') => 'Safari',
            default => 'Browser',
        };
        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $system !== null ? "{$browser} on {$system}" : $browser;
    }

    protected function casts(): array
    {
        return [
            'type' => DeviceType::class,
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
