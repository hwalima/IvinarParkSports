<?php

namespace App\Results;

use App\Enums\EntryStatus;
use App\Enums\UnitStatus;
use App\Models\Attempt;
use App\Models\Performance;
use App\Models\StartPosition;
use App\Models\Unit;
use App\Models\User;
use App\Services\Entries\BibAllocator;
use App\Support\Marks;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records field attempts and builds the state a judge pad or screen needs
 * (blueprint 05 §6, 04 §3–4).
 *
 *  - Every write carries a client uuid, so sending it twice is harmless.
 *  - Changing an attempt must name the version it replaces; if someone else
 *    changed it first the write is a conflict and nothing is lost.
 *  - Writes for one flight are serialised by a row lock, and each bumps the
 *    flight's seq so screens know to refresh.
 */
class FieldResults
{
    /** The device of the change being applied (blueprint 05 §11). */
    private ?int $deviceId = null;

    public const OK = 'ok';

    public const DUPLICATE = 'duplicate';

    public const CONFLICT = 'conflict';

    public const REJECTED = 'rejected';

    public function __construct(private readonly BibAllocator $bibs) {}

    /**
     * The whole state of a flight.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Unit $unit): array
    {
        $unit->loadMissing('round.programmeItem.discipline', 'round.programmeItem.ageGroup', 'round.programmeItem.event', 'round.units');
        $item = $unit->round->programmeItem;
        $settings = FieldSettings::for($unit);
        $bibs = $this->bibs->bibs($item->event);

        /** @var Collection<int, StartPosition> $positions */
        $positions = $unit->startPositions()->with('entry.athlete', 'entry.school')->get();
        $attempts = $unit->currentAttempts()->orderBy('id')->get();

        // Withdrawn athletes and call-room DNS keep their place in the
        // results but are never called up (blueprint 05 §9).
        $dns = $unit->performances()->whereNull('superseded_at')->where('status', Performance::DNS)->pluck('start_position_id')->map(fn ($id) => (int) $id)->all();
        $absent = array_values($positions
            ->filter(fn (StartPosition $position) => $position->entry->status === EntryStatus::Withdrawn || in_array($position->id, $dns, true))
            ->map(fn (StartPosition $position) => $position->id)
            ->all());

        return [
            'unit' => [
                'id' => $unit->id,
                'number' => $unit->number,
                'flights' => $unit->round->units->count(),
                'status' => $unit->status->value,
                'status_label' => $unit->status->label(),
                'accepts_results' => $unit->acceptsResults(),
                'seq' => $unit->seq,
                'title' => $item->title(),
                'item_id' => $item->id,
                'event' => ['id' => $item->event->id, 'name' => $item->event->name],
                'scheduled_at' => $unit->scheduled_at?->format('Y-m-d\TH:i'),
            ],
            'settings' => $settings,
            'athletes' => $positions->map(fn (StartPosition $position) => [
                'id' => $position->id,
                'position' => $position->position,
                'bib' => $position->entry->athlete_id ? ($bibs[$position->entry->athlete_id] ?? null) : null,
                'name' => $position->entry->displayName(),
                'school' => $position->entry->school->short_name ?? $position->entry->school->name,
                'withdrawn' => $position->entry->status->value === 'withdrawn',
                'absent' => in_array($position->id, $absent, true),
            ])->values()->all(),
            'attempts' => $attempts->map(fn (Attempt $attempt) => self::present($attempt))->values()->all(),
            'standings' => $this->standings($settings, array_values($positions->map(fn (StartPosition $position) => $position->id)->all()), $attempts, $absent),
        ];
    }

    /**
     * Ranking and order from the current attempts.
     *
     * @param  array<string, mixed>  $settings
     * @param  list<int>  $order
     * @param  Collection<int, Attempt>  $attempts
     * @param  list<int>  $absent  ranked (as DNS) but left out of the competition order
     * @return array<string, mixed>
     */
    public function standings(array $settings, array $order, Collection $attempts, array $absent = []): array
    {
        $attempts = $attempts->reject(fn (Attempt $attempt) => $attempt->result === Attempt::VOID);
        $present = array_values(array_diff($order, $absent));

        if ($settings['kind'] === FieldSettings::VERTICAL) {
            $records = array_fill_keys($order, []);
            foreach ($attempts->sortBy(['height', 'attempt_no']) as $attempt) {
                $records[$attempt->start_position_id][$attempt->height] = ($records[$attempt->start_position_id][$attempt->height] ?? '').$attempt->result;
            }

            return [
                'ranking' => VerticalRanking::rank($settings['heights'], $records, $settings['jump_off']),
                'order' => VerticalOrder::plan($present, $settings['heights'], $records),
            ];
        }

        $series = array_fill_keys($order, []);
        foreach ($attempts as $attempt) {
            $series[$attempt->start_position_id][$attempt->round_no - 1] = $attempt->result === Attempt::MARK
                ? (int) $attempt->mark_numeric
                : $attempt->result;
        }

        foreach ($series as $key => $byRound) {
            $list = [];
            $last = $byRound === [] ? -1 : max(array_keys($byRound));
            for ($i = 0; $i <= $last; $i++) {
                $list[] = $byRound[$i] ?? null;
            }
            $series[$key] = $list;
        }

        $plan = HorizontalOrder::plan($present, $series, $settings['rounds'], $settings['cut'], $settings['finalists']);

        return [
            'ranking' => HorizontalRanking::rank($series),
            'order' => ['current' => $plan['current'], 'next' => $plan['next'], 'final_order' => $plan['rounds'][$settings['cut'] + 1] ?? null],
        ];
    }

    /**
     * Apply one outbox item for this flight.
     *
     * @param  array<string, mixed>  $item
     * @return array{uuid: string|null, status: string, message?: string, current?: array<string, mixed>|null, seq?: int}
     */
    public function apply(Unit $unit, array $item, User $user, ?string $clientId = null, ?int $deviceId = null): array
    {
        $this->deviceId = $deviceId;
        $uuid = is_string($item['uuid'] ?? null) && Str::isUuid($item['uuid']) ? strtolower($item['uuid']) : null;

        if ($uuid === null) {
            return ['uuid' => null, 'status' => self::REJECTED, 'message' => 'Missing or invalid uuid.'];
        }

        return DB::transaction(function () use ($unit, $item, $user, $clientId, $uuid) {
            /** @var Unit $unit */
            $unit = Unit::query()->lockForUpdate()->findOrFail($unit->id);

            if (! $unit->acceptsResults()) {
                return $this->reject($uuid, "This flight is {$unit->status->label()}: results can no longer be changed here.");
            }

            $result = match ($item['type'] ?? null) {
                'attempt' => $this->attempt($unit, $item, $user, $clientId, $uuid),
                'heights' => $this->heights($unit, $item, $uuid),
                default => $this->reject($uuid, 'Unknown change type.'),
            };

            if ($result['status'] === self::OK) {
                $unit->seq++;
                if ($unit->status->allowsRedraw() || in_array($unit->status, [UnitStatus::CallRoomOpen, UnitStatus::CallRoomClosed], true)) {
                    $unit->status = UnitStatus::InProgress;
                    $unit->state_changed_at = now();
                }
                $unit->save();
            }

            return $result + ['seq' => $unit->seq];
        });
    }

    /**
     * Close the flight for the referee (PROVISIONAL) or reopen it.
     */
    public function transition(Unit $unit, UnitStatus $to): Unit
    {
        $unit->status = $to;
        $unit->state_changed_at = now();
        $unit->seq++;
        $unit->save();

        return $unit;
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(Attempt $attempt): array
    {
        return [
            'uuid' => $attempt->uuid,
            'athlete' => $attempt->start_position_id,
            'round' => $attempt->round_no,
            'height' => $attempt->height,
            'attempt_no' => $attempt->attempt_no,
            'result' => $attempt->result,
            'mark_raw' => $attempt->mark_raw,
            'mark' => $attempt->mark_numeric,
            'wind' => $attempt->wind,
            'version' => $attempt->version,
            'entered_at' => $attempt->entered_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{uuid: string, status: string, message?: string, current?: array<string, mixed>|null}
     */
    private function attempt(Unit $unit, array $item, User $user, ?string $clientId, string $uuid): array
    {
        $existing = Attempt::query()->where('uuid', $uuid)->first();
        if ($existing !== null) {
            return $existing->unit_id === $unit->id
                ? ['uuid' => $uuid, 'status' => self::DUPLICATE, 'current' => self::present($existing)]
                : $this->reject($uuid, 'That change belongs to another flight.');
        }

        $settings = FieldSettings::for($unit);
        $vertical = $settings['kind'] === FieldSettings::VERTICAL;
        $athlete = (int) ($item['athlete'] ?? 0);

        if (! $unit->startPositions()->whereKey($athlete)->exists()) {
            return $this->reject($uuid, 'That athlete is not in this flight.');
        }

        $result = (string) ($item['result'] ?? '');
        $allowed = $vertical
            ? [Attempt::CLEAR, Attempt::FOUL, Attempt::PASS, Attempt::RETIRED, Attempt::VOID]
            : [Attempt::MARK, Attempt::FOUL, Attempt::PASS, Attempt::RETIRED, Attempt::VOID];
        if (! in_array($result, $allowed, true)) {
            return $this->reject($uuid, 'That result is not allowed here.');
        }

        if ($vertical) {
            $round = 0;
            $height = (int) ($item['height'] ?? 0);
            $attemptNo = (int) ($item['attempt_no'] ?? 0);
            if (! in_array($height, $settings['heights'], true)) {
                return $this->reject($uuid, 'That bar height is not in this flight.');
            }
            if ($attemptNo < 1 || $attemptNo > 3) {
                return $this->reject($uuid, 'Only three attempts are allowed at a height.');
            }
        } else {
            $round = (int) ($item['round'] ?? 0);
            $height = 0;
            $attemptNo = 1;
            if ($round < 1 || $round > $settings['rounds']) {
                return $this->reject($uuid, "Round {$round} is not part of this flight.");
            }
        }

        $markRaw = null;
        $mark = null;
        if ($result === Attempt::MARK) {
            $markRaw = trim((string) ($item['mark'] ?? ''));
            $mark = Marks::parse($markRaw, 'distance');
            if ($mark === null) {
                return $this->reject($uuid, "“{$markRaw}” is not a distance.");
            }
        }

        $wind = null;
        $windRaw = $item['wind'] ?? null;
        if ($settings['wind'] && $result === Attempt::MARK && $windRaw !== null && $windRaw !== '') {
            if (! preg_match('/^[+-]?\d{1,2}(\.\d)?$/', (string) $windRaw)) {
                return $this->reject($uuid, 'Wind must look like +1.2 or -0.4.');
            }
            $wind = (float) $windRaw;
        }

        $slot = $unit->currentAttempts()
            ->where('start_position_id', $athlete)
            ->where('round_no', $round)
            ->where('height', $height)
            ->where('attempt_no', $attemptNo);
        /** @var Attempt|null $current */
        $current = $slot->first();
        $supersedes = is_string($item['supersedes'] ?? null) ? strtolower($item['supersedes']) : null;

        if ($current !== null) {
            $replacingVoid = $current->result === Attempt::VOID && $supersedes === null;
            if (! $replacingVoid && $supersedes !== $current->uuid) {
                return ['uuid' => $uuid, 'status' => self::CONFLICT, 'message' => 'This attempt was changed on another device.', 'current' => self::present($current)];
            }
        } elseif ($supersedes !== null) {
            return ['uuid' => $uuid, 'status' => self::CONFLICT, 'message' => 'The attempt you corrected has changed since.', 'current' => null];
        }

        if ($result === Attempt::VOID && ($current === null || $current->result === Attempt::VOID)) {
            return $this->reject($uuid, 'There is nothing to remove.');
        }

        if ($vertical) {
            $atHeight = $unit->currentAttempts()
                ->where('start_position_id', $athlete)
                ->where('height', $height)
                ->where('result', '!=', Attempt::VOID)
                ->orderBy('attempt_no')
                ->pluck('result', 'attempt_no');

            // Only the latest attempt at a height can be removed, so the
            // attempts there always run 1, 2, 3 with no gaps.
            if ($result === Attempt::VOID && $atHeight->keys()->max() !== $attemptNo) {
                return $this->reject($uuid, 'Remove the later attempts at this height first.');
            }
        }

        if ($vertical && ($current === null || $current->result === Attempt::VOID) && $result !== Attempt::VOID) {
            if ($atHeight->count() !== $attemptNo - 1) {
                return ['uuid' => $uuid, 'status' => self::CONFLICT, 'message' => 'Another attempt at this height was entered first.', 'current' => null];
            }
            if ($atHeight->contains(fn (string $done) => in_array($done, [Attempt::CLEAR, Attempt::PASS, Attempt::RETIRED], true))) {
                return $this->reject($uuid, 'The athlete has already finished at this height.');
            }
        }

        $current?->forceFill(['superseded_at' => now()])->save();

        $attempt = new Attempt([
            'uuid' => $uuid,
            'start_position_id' => $athlete,
            'round_no' => $round,
            'height' => $height,
            'attempt_no' => $attemptNo,
            'result' => $result,
            'mark_raw' => $markRaw,
            'mark_numeric' => $mark,
            'wind' => $wind,
            'version' => ($current->version ?? 0) + 1,
            'supersedes_id' => $current?->id,
            'entered_by' => $user->id,
            'client_id' => $clientId,
            'device_id' => $this->deviceId,
            'entered_at' => $this->enteredAt($item['entered_at'] ?? null),
        ]);
        $attempt->unit()->associate($unit);
        $attempt->save();

        return ['uuid' => $uuid, 'status' => self::OK, 'current' => self::present($attempt)];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{uuid: string, status: string, message?: string}
     */
    private function heights(Unit $unit, array $item, string $uuid): array
    {
        $settings = FieldSettings::for($unit);
        if ($settings['kind'] !== FieldSettings::VERTICAL) {
            return $this->reject($uuid, 'Only vertical jumps have bar heights.');
        }

        $heights = array_values(array_unique(array_map('intval', (array) ($item['heights'] ?? []))));
        sort($heights);
        if (count($heights) > 60 || array_filter($heights, fn (int $height) => $height < 500 || $height > 7000) !== []) {
            return $this->reject($uuid, 'Bar heights must be between 0.50 m and 7.00 m.');
        }

        $used = $unit->currentAttempts()->where('result', '!=', Attempt::VOID)->distinct()->pluck('height')->map(fn ($height) => (int) $height)->all();
        $missing = array_diff($used, $heights);
        if ($missing !== []) {
            return $this->reject($uuid, 'A height with attempts cannot be removed: '.Marks::format(min($missing), 'height').'.');
        }

        $unit->settings = ['heights' => $heights] + (array) $unit->settings;

        return ['uuid' => $uuid, 'status' => self::OK];
    }

    /**
     * @return array{uuid: string, status: string, message: string}
     */
    private function reject(string $uuid, string $message): array
    {
        return ['uuid' => $uuid, 'status' => self::REJECTED, 'message' => $message];
    }

    private function enteredAt(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            $at = CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }

        // A phone with a wrong clock should not write times far from now.
        return abs($at->diffInHours(now())) > 48 ? null : $at;
    }
}
