<?php

namespace App\Models;

use App\Enums\DisplayLayout;
use App\Events\DisplayUpdated;
use Carbon\CarbonInterface;
use Database\Factories\DisplayFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A screen at the venue (blueprint 07 §1): what it shows is set from the
 * Broadcast console and pushed to it live.
 *
 * @property int $id
 * @property string $name
 * @property string $token
 * @property int|null $event_id
 * @property DisplayLayout $layout
 * @property int|null $unit_id
 * @property int $width
 * @property int $height
 * @property array<string, mixed>|null $options
 * @property int $version
 * @property CarbonInterface|null $last_seen_at
 * @property-read Event|null $event
 * @property-read Unit|null $unit
 */
class Display extends Model
{
    /** @use HasFactory<DisplayFactory> */
    use HasFactory;

    public const DEFAULTS = [
        'night' => false,
        'transparent' => false,
        'rotate_seconds' => 10,
        'rows' => 8,
        'message' => '',
        'show_clock' => true,
    ];

    protected $fillable = ['name', 'event_id', 'layout', 'unit_id', 'width', 'height', 'options'];

    protected $hidden = ['token'];

    protected static function booted(): void
    {
        static::creating(function (Display $display) {
            $display->token ??= self::newToken();
        });

        // Every change bumps the version, which the screen uses to know
        // its settings moved, and is pushed to the screen straight away.
        static::updating(function (Display $display) {
            if ($display->isDirty(['name', 'event_id', 'layout', 'unit_id', 'width', 'height', 'options', 'token'])) {
                $display->version++;
            }
        });

        static::saved(function (Display $display) {
            if ($display->wasChanged('version') || $display->wasChanged('token')) {
                DisplayUpdated::announce($display);
            }
        });
    }

    public static function newToken(): string
    {
        return Str::lower(Str::random(40));
    }

    /**
     * The options with every default filled in.
     *
     * @return array{night: bool, transparent: bool, rotate_seconds: int, rows: int, message: string, show_clock: bool}
     */
    public function settings(): array
    {
        $options = [...self::DEFAULTS, ...(array) $this->options];

        return [
            'night' => (bool) $options['night'],
            'transparent' => (bool) $options['transparent'],
            'rotate_seconds' => (int) $options['rotate_seconds'],
            'rows' => (int) $options['rows'],
            'message' => (string) $options['message'],
            'show_clock' => (bool) $options['show_clock'],
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    protected function casts(): array
    {
        return [
            'layout' => DisplayLayout::class,
            'width' => 'integer',
            'height' => 'integer',
            'options' => 'array',
            'version' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }
}
