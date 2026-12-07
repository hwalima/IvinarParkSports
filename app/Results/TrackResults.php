<?php

namespace App\Results;

use App\Enums\UnitStatus;
use App\Models\HandTime;
use App\Models\Performance;
use App\Models\StartPosition;
use App\Models\StartSignal;
use App\Models\Unit;
use App\Models\User;
use App\Services\Entries\BibAllocator;
use App\Support\Marks;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records a heat: the starter's START and recalls, the timekeepers' watches,
 * athlete codes, wind and the finishing order (blueprint 05 §7, 04 §7).
 * Works like FieldResults: every change has a uuid, corrections name the
 * version they replace, writes for a heat are serialised and bump its seq.
 *
 * Change types (from the outbox):
 *  - start    {at, source}                      starter, needs results.start
 *  - recall   {start}                           starter, needs results.start
 *  - stop     {target, target_no, watch_no, at | time | void, supersedes}
 *  - athlete  {athlete, status, dq_rule, warned, time, supersedes}
 *  - wind     {wind}
 *  - finish   {order: [athlete ids]}            place judges' order
 */
class TrackResults
{
    /** The device of the change being applied (blueprint 05 §11). */
    private ?int $deviceId = null;

    public const OK = FieldResults::OK;

    public const DUPLICATE = FieldResults::DUPLICATE;

    public const CONFLICT = FieldResults::CONFLICT;

    public const REJECTED = FieldResults::REJECTED;

    /** The longest race we time: six hours. */
    private const MAX_MS = 6 * 3600 * 1000;

    public function __construct(private readonly BibAllocator $bibs) {}

    /**
     * The whole state of a heat.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Unit $unit): array
    {
        $unit->loadMissing('round.programmeItem.discipline', 'round.programmeItem.ageGroup', 'round.programmeItem.event', 'round.units');
        $item = $unit->round->programmeItem;
        $settings = TrackSettings::for($unit);
        $bibs = $this->bibs->bibs($item->event);

        /** @var Collection<int, StartPosition> $positions */
        $positions = $unit->startPositions()->with('entry.athlete', 'entry.school')->get();
        $start = $this->activeStart($unit);
        $times = $unit->handTimes()->whereNull('superseded_at')->where('void', false)->orderBy('id')->get();
        $performances = $unit->performances()->whereNull('superseded_at')->get()->keyBy('start_position_id');
        $finish = self::finishOrder($unit);

        return [
            'unit' => [
                'id' => $unit->id,
                'number' => $unit->number,
                'label' => $unit->round->type->unitLabel(false, $unit->number),
                'heats' => $unit->round->units->count(),
                'status' => $unit->status->value,
                'status_label' => $unit->status->label(),
                'accepts_results' => $unit->acceptsResults(),
                'seq' => $unit->seq,
                'title' => $item->title(),
                'item_id' => $item->id,
                'event' => ['id' => $item->event->id, 'name' => $item->event->name],
                'scheduled_at' => ($unit->scheduled_at ?? $item->scheduled_at)?->format('Y-m-d\TH:i'),
            ],
            'settings' => $settings,
            'athletes' => $positions->map(fn (StartPosition $position) => [
                'id' => $position->id,
                'lane' => $position->lane,
                'position' => $position->position,
                'bib' => $position->entry->athlete_id ? ($bibs[$position->entry->athlete_id] ?? null) : null,
                'name' => $position->entry->displayName(),
                'school' => $position->entry->school->short_name ?? $position->entry->school->name,
                'withdrawn' => $position->entry->status->value === 'withdrawn',
            ])->values()->all(),
            'start' => $start ? self::presentStart($start) : null,
            'recalls' => $unit->startSignals()->whereNotNull('recalled_at')->count(),
            'hand_times' => $times->map(fn (HandTime $time) => self::presentTime($time))->values()->all(),
            'performances' => $performances->map(fn (Performance $performance) => self::presentPerformance($performance))->values()->all(),
            'wind' => $unit->settings['wind'] ?? null,
            'finish' => $finish,
            'results' => $this->results($settings, $positions, $start, $times, $performances, $finish),
        ];
    }

    /**
     * Official time and place for every athlete.
     *
     * @param  array{mode: string, watches: int}  $settings
     * @param  Collection<int, StartPosition>  $positions
     * @param  Collection<int, HandTime>  $times
     * @param  Collection<int, Performance>  $performances  keyed by start position
     * @param  list<int>  $finish
     * @return list<array{athlete: int, lane: int|null, target: int|null, watches: list<int|null>, hand: int|null, rule: string, manual: bool, time: int|null, status: string, place: int|null, warned: bool, dq_rule: string|null}>
     */
    public function results(array $settings, Collection $positions, ?StartSignal $start, Collection $times, Collection $performances, array $finish): array
    {
        $byTarget = [];
        foreach ($times as $time) {
            if ($time->target !== $settings['mode'] || $time->watch_no > $settings['watches']) {
                continue;
            }
            $byTarget[$time->target_no][$time->watch_no] = self::elapsed($time, $start);
        }

        $placeOf = array_flip($finish);
        $rows = [];
        $details = [];

        foreach ($positions as $position) {
            $target = $settings['mode'] === TrackSettings::LANE
                ? $position->lane
                : (isset($placeOf[$position->id]) ? $placeOf[$position->id] + 1 : null);

            $watches = [];
            for ($watch = 1; $watch <= $settings['watches']; $watch++) {
                $watches[] = $target === null ? null : ($byTarget[$target][$watch] ?? null);
            }

            $hand = HandTiming::official($watches);
            $performance = $performances->get($position->id);
            // A time typed by hand is read up to the tenth, like a watch.
            $time = $performance?->time_ms !== null ? HandTiming::roundUp($performance->time_ms) : $hand['time'];
            $status = $performance->status ?? Performance::OK;

            $rows[$position->id] = ['status' => $status, 'time' => $time];
            $details[$position->id] = [
                'athlete' => $position->id,
                'lane' => $position->lane,
                'target' => $target,
                'watches' => $watches,
                'hand' => $hand['time'],
                'rule' => $hand['rule'],
                'manual' => $performance?->time_ms !== null,
                'time' => $status === Performance::OK ? $time : null,
                'status' => $status,
                'place' => null,
                'warned' => (bool) $performance?->warned,
                'dq_rule' => $performance?->dq_rule,
            ];
        }

        $out = [];
        foreach (TrackRanking::rank($rows, $finish) as $row) {
            $out[] = ['place' => $row['place']] + $details[(int) $row['key']];
        }

        return $out;
    }

    /**
     * How long a watch ran: the typed reading, or its stop minus the START.
     */
    public static function elapsed(HandTime $time, ?StartSignal $start): ?int
    {
        if ($time->elapsed_ms !== null) {
            return $time->elapsed_ms;
        }

        if ($time->stop_at_ms === null || $start === null) {
            return null;
        }

        $ms = $time->stop_at_ms - $start->server_time_ms;

        return $ms > 0 && $ms < self::MAX_MS ? $ms : null;
    }

    public function activeStart(Unit $unit): ?StartSignal
    {
        return $unit->startSignals()->whereNull('recalled_at')->latest('id')->first();
    }

    /**
     * @return list<int>
     */
    public static function finishOrder(Unit $unit): array
    {
        return array_values(array_map('intval', (array) ($unit->settings['finish'] ?? [])));
    }

    /**
     * Apply one outbox item for this heat.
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

        $type = $item['type'] ?? null;
        $allowed = match ($type) {
            'start', 'recall' => $user->can('results.start'),
            'athlete' => $user->can('results.start') || $user->can('results.enter-track'),
            default => $user->can('results.enter-track'),
        };
        if (! $allowed) {
            return $this->reject($uuid, 'Your role cannot make this change.');
        }

        return DB::transaction(function () use ($unit, $item, $user, $clientId, $uuid, $type) {
            /** @var Unit $unit */
            $unit = Unit::query()->lockForUpdate()->findOrFail($unit->id);

            if (! $unit->acceptsResults()) {
                return $this->reject($uuid, "This heat is {$unit->status->label()}: results can no longer be changed here.");
            }

            $result = match ($type) {
                'start' => $this->start($unit, $item, $user, $clientId, $uuid),
                'recall' => $this->recall($unit, $item, $uuid),
                'stop' => $this->stop($unit, $item, $user, $clientId, $uuid),
                'athlete' => $this->athlete($unit, $item, $user, $clientId, $uuid),
                'wind' => $this->wind($unit, $item, $uuid),
                'finish' => $this->finish($unit, $item, $uuid),
                default => $this->reject($uuid, 'Unknown change type.'),
            };

            if ($result['status'] === self::OK) {
                $unit->seq++;
                if (in_array($unit->status, [UnitStatus::Scheduled, UnitStatus::CallRoomOpen, UnitStatus::CallRoomClosed], true)) {
                    $unit->status = UnitStatus::InProgress;
                    $unit->state_changed_at = now();
                }
                $unit->save();
            }

            return $result + ['seq' => $unit->seq];
        });
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{uuid: string, status: string, message?: string, current?: array<string, mixed>|null}
     */
    private function start(Unit $unit, array $item, User $user, ?string $clientId, string $uuid): array
    {
        $existing = StartSignal::query()->where('uuid', $uuid)->first();
        if ($existing !== null) {
            return $existing->unit_id === $unit->id
                ? ['uuid' => $uuid, 'status' => self::DUPLICATE, 'current' => self::presentStart($existing)]
                : $this->reject($uuid, 'That change belongs to another heat.');
        }

        $at = filter_var($item['at'] ?? null, FILTER_VALIDATE_INT);
        $now = (int) floor(microtime(true) * 1000);
        if ($at === false || abs($at - $now) > 48 * 3600 * 1000) {
            return $this->reject($uuid, 'The start time is missing or far from now. Check the clock on this phone.');
        }

        $active = $this->activeStart($unit);
        if ($active !== null) {
            return ['uuid' => $uuid, 'status' => self::CONFLICT, 'message' => 'The race had already started. Recall it before starting again.', 'current' => self::presentStart($active)];
        }

        $signal = new StartSignal([
            'uuid' => $uuid,
            'server_time_ms' => $at,
            'source' => in_array($item['source'] ?? null, ['button', 'audio'], true) ? $item['source'] : 'button',
            'entered_by' => $user->id,
            'client_id' => $clientId,
            'device_id' => $this->deviceId,
        ]);
        $signal->unit()->associate($unit);
        $signal->save();

        return ['uuid' => $uuid, 'status' => self::OK, 'current' => self::presentStart($signal)];
    }

    /**
     * A false start or another recall: the START no longer counts.
     *
     * @param  array<string, mixed>  $item
     * @return array{uuid: string, status: string, message?: string, current?: array<string, mixed>|null}
     */
    private function recall(Unit $unit, array $item, string $uuid): array
    {
        $startUuid = is_string($item['start'] ?? null) ? strtolower($item['start']) : '';
        $signal = $unit->startSignals()->where('uuid', $startUuid)->first();

        if ($signal === null) {
            return $this->reject($uuid, 'There is no start to recall.');
        }

        if ($signal->recalled_at !== null) {
            return ['uuid' => $uuid, 'status' => self::DUPLICATE, 'current' => null];
        }

        $signal->forceFill(['recalled_at' => now()])->save();

        return ['uuid' => $uuid, 'status' => self::OK, 'current' => null];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{uuid: string, status: string, message?: string, current?: array<string, mixed>|null}
     */
    private function stop(Unit $unit, array $item, User $user, ?string $clientId, string $uuid): array
    {
        $existing = HandTime::query()->where('uuid', $uuid)->first();
        if ($existing !== null) {
            return $existing->unit_id === $unit->id
                ? ['uuid' => $uuid, 'status' => self::DUPLICATE, 'current' => self::presentTime($existing)]
                : $this->reject($uuid, 'That change belongs to another heat.');
        }

        $settings = TrackSettings::for($unit);
        $target = $item['target'] ?? null;
        $targetNo = (int) ($item['target_no'] ?? 0);
        $watch = (int) ($item['watch_no'] ?? 0);

        if ($target !== $settings['mode']) {
            return $this->reject($uuid, $settings['mode'] === TrackSettings::LANE ? 'This heat is timed by lane.' : 'This heat is timed by finishing place.');
        }

        $valid = $target === TrackSettings::LANE
            ? in_array($targetNo, $settings['lanes'], true)
            : $targetNo >= 1 && $targetNo <= $unit->startPositions()->count();
        if (! $valid) {
            return $this->reject($uuid, $target === TrackSettings::LANE ? "Nobody runs in lane {$targetNo}." : "There is no place {$targetNo} in this heat.");
        }

        if ($watch < 1 || $watch > $settings['watches']) {
            return $this->reject($uuid, "This heat uses {$settings['watches']} ".($settings['watches'] === 1 ? 'watch' : 'watches').' per '.$target.'.');
        }

        $void = (bool) ($item['void'] ?? false);
        $stopAt = null;
        $elapsed = null;
        if (! $void) {
            if (isset($item['time']) && $item['time'] !== '') {
                $elapsed = Marks::parse((string) $item['time'], 'time');
                if ($elapsed === null || $elapsed >= self::MAX_MS) {
                    return $this->reject($uuid, "“{$item['time']}” is not a time.");
                }
            } else {
                $stopAt = filter_var($item['at'] ?? null, FILTER_VALIDATE_INT);
                if ($stopAt === false || $stopAt <= 0) {
                    return $this->reject($uuid, 'The stop time is missing.');
                }
            }
        }

        /** @var HandTime|null $current */
        $current = $unit->handTimes()
            ->whereNull('superseded_at')
            ->where('target', $target)
            ->where('target_no', $targetNo)
            ->where('watch_no', $watch)
            ->first();

        $conflict = $this->supersedes($current, $item, fn (HandTime $time) => $time->void);
        if ($conflict !== null) {
            return ['uuid' => $uuid, 'status' => self::CONFLICT, 'message' => $conflict, 'current' => $current ? self::presentTime($current) : null];
        }

        if ($void && ($current === null || $current->void)) {
            return $this->reject($uuid, 'There is no time to clear.');
        }

        $current?->forceFill(['superseded_at' => now()])->save();

        $time = new HandTime([
            'uuid' => $uuid,
            'target' => $target,
            'target_no' => $targetNo,
            'watch_no' => $watch,
            'stop_at_ms' => $stopAt,
            'elapsed_ms' => $elapsed,
            'void' => $void,
            'version' => ($current->version ?? 0) + 1,
            'supersedes_id' => $current?->id,
            'entered_by' => $user->id,
            'client_id' => $clientId,
            'device_id' => $this->deviceId,
        ]);
        $time->unit()->associate($unit);
        $time->save();

        return ['uuid' => $uuid, 'status' => self::OK, 'current' => self::presentTime($time)];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{uuid: string, status: string, message?: string, current?: array<string, mixed>|null}
     */
    private function athlete(Unit $unit, array $item, User $user, ?string $clientId, string $uuid): array
    {
        $existing = Performance::query()->where('uuid', $uuid)->first();
        if ($existing !== null) {
            return $existing->unit_id === $unit->id
                ? ['uuid' => $uuid, 'status' => self::DUPLICATE, 'current' => self::presentPerformance($existing)]
                : $this->reject($uuid, 'That change belongs to another heat.');
        }

        $athlete = (int) ($item['athlete'] ?? 0);
        if (! $unit->startPositions()->whereKey($athlete)->exists()) {
            return $this->reject($uuid, 'That athlete is not in this heat.');
        }

        $status = (string) ($item['status'] ?? Performance::OK);
        if (! in_array($status, Performance::STATUSES, true)) {
            return $this->reject($uuid, 'That status is not allowed.');
        }

        $rule = $status === Performance::DQ ? Str::limit(trim((string) ($item['dq_rule'] ?? '')), 32, '') : '';

        $time = null;
        if (isset($item['time']) && $item['time'] !== '') {
            if (! $user->can('results.enter-track')) {
                return $this->reject($uuid, 'Only a timekeeper can set a time.');
            }
            $time = Marks::parse((string) $item['time'], 'time');
            if ($time === null || $time >= self::MAX_MS) {
                return $this->reject($uuid, "“{$item['time']}” is not a time.");
            }
        }

        /** @var Performance|null $current */
        $current = $unit->performances()->whereNull('superseded_at')->where('start_position_id', $athlete)->first();

        $conflict = $this->supersedes($current, $item, fn () => false);
        if ($conflict !== null) {
            return ['uuid' => $uuid, 'status' => self::CONFLICT, 'message' => $conflict, 'current' => $current ? self::presentPerformance($current) : null];
        }

        $current?->forceFill(['superseded_at' => now()])->save();

        $performance = new Performance([
            'uuid' => $uuid,
            'start_position_id' => $athlete,
            'status' => $status,
            'dq_rule' => $rule !== '' ? $rule : null,
            'warned' => (bool) ($item['warned'] ?? false),
            'time_ms' => $time,
            'version' => ($current->version ?? 0) + 1,
            'supersedes_id' => $current?->id,
            'entered_by' => $user->id,
            'client_id' => $clientId,
            'device_id' => $this->deviceId,
        ]);
        $performance->unit()->associate($unit);
        $performance->save();

        return ['uuid' => $uuid, 'status' => self::OK, 'current' => self::presentPerformance($performance)];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{uuid: string, status: string, message?: string}
     */
    private function wind(Unit $unit, array $item, string $uuid): array
    {
        if (! TrackSettings::for($unit)['wind']) {
            return $this->reject($uuid, 'This race has no wind reading.');
        }

        $raw = trim((string) ($item['wind'] ?? ''));
        if ($raw !== '' && ! preg_match('/^[+-]?\d{1,2}(\.\d)?$/', $raw)) {
            return $this->reject($uuid, 'Wind must look like +1.2 or -0.4.');
        }

        // Wind is always written with its sign: +1.8, -0.4, +0.0.
        $value = $raw === '' ? null : sprintf('%+.1f', (float) $raw);
        $unit->settings = ['wind' => $value === '-0.0' ? '+0.0' : $value] + (array) $unit->settings;

        return ['uuid' => $uuid, 'status' => self::OK];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{uuid: string, status: string, message?: string}
     */
    private function finish(Unit $unit, array $item, string $uuid): array
    {
        $order = array_map('intval', array_values((array) ($item['order'] ?? [])));
        $ids = $unit->startPositions()->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (count($order) !== count(array_unique($order)) || array_diff($order, $ids) !== []) {
            return $this->reject($uuid, 'The finishing order names someone twice or someone not in this heat.');
        }

        $unit->settings = ['finish' => $order] + (array) $unit->settings;

        return ['uuid' => $uuid, 'status' => self::OK];
    }

    /**
     * A change must name the version it replaces. Null when it may go ahead,
     * otherwise why not.
     *
     * @template T of HandTime|Performance
     *
     * @param  T|null  $current
     * @param  array<string, mixed>  $item
     * @param  callable(T): bool  $isEmpty
     */
    private function supersedes(HandTime|Performance|null $current, array $item, callable $isEmpty): ?string
    {
        $supersedes = is_string($item['supersedes'] ?? null) ? strtolower($item['supersedes']) : null;

        if ($current !== null) {
            $replacingEmpty = $isEmpty($current) && $supersedes === null;

            return $replacingEmpty || $supersedes === $current->uuid ? null : 'This was changed on another device.';
        }

        return $supersedes !== null ? 'What you corrected has changed since.' : null;
    }

    /**
     * @return array{uuid: string, status: string, message: string}
     */
    private function reject(string $uuid, string $message): array
    {
        return ['uuid' => $uuid, 'status' => self::REJECTED, 'message' => $message];
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentStart(StartSignal $signal): array
    {
        return ['uuid' => $signal->uuid, 'at' => $signal->server_time_ms, 'source' => $signal->source];
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentTime(HandTime $time): array
    {
        return [
            'uuid' => $time->uuid,
            'target' => $time->target,
            'target_no' => $time->target_no,
            'watch_no' => $time->watch_no,
            'at' => $time->stop_at_ms,
            'elapsed' => $time->elapsed_ms,
            'void' => $time->void,
            'version' => $time->version,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentPerformance(Performance $performance): array
    {
        return [
            'uuid' => $performance->uuid,
            'athlete' => $performance->start_position_id,
            'status' => $performance->status,
            'dq_rule' => $performance->dq_rule,
            'warned' => $performance->warned,
            'time' => $performance->time_ms,
            'version' => $performance->version,
        ];
    }
}
