<?php

namespace App\Results;

use App\Enums\EntryStatus;
use App\Enums\UnitStatus;
use App\Models\CallRoomCheck;
use App\Models\Performance;
use App\Models\StartPosition;
use App\Models\Unit;
use App\Models\User;
use App\Services\Entries\BibAllocator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The call room (blueprint 05 §9). Before a heat or flight the steward
 * opens it, checks each athlete in (bib, spikes) and closes it:
 *
 *   SCHEDULED ─open→ CALL_ROOM_OPEN ─close→ CALL_ROOM_CLOSED ─(START or first attempt)→ IN_PROGRESS
 *                         ↑                       │
 *                         └──────── reopen ───────┘
 *
 * Closing marks everyone not checked in as DNS, as a new performance
 * version (append-only, like the timing desk's). Reopening the call room
 * takes back only the DNS it wrote itself; the steward can then check a
 * latecomer in and close again. Every write takes the unit lock and moves
 * seq once, like any other unit write.
 */
final class CallRoom
{
    /** client_id on the performances the call room writes. */
    public const CLIENT = 'call-room';

    public function __construct(private readonly BibAllocator $bibs) {}

    /**
     * Everything the call room page shows for one unit.
     *
     * @return array{unit: array<string, mixed>, athletes: list<array<string, mixed>>}
     */
    public function snapshot(Unit $unit): array
    {
        $unit->loadMissing('round.programmeItem.discipline', 'round.programmeItem.ageGroup', 'round.programmeItem.event', 'round.units');
        $item = $unit->round->programmeItem;
        $bibs = $this->bibs->bibs($item->event);

        /** @var Collection<int, StartPosition> $positions */
        $positions = $unit->startPositions()->with('entry.athlete', 'entry.school')->get();
        $checks = $unit->callRoomChecks()->with('checker:id,name')->get()->keyBy('start_position_id');
        $performances = $this->currentPerformances($unit);

        return [
            'unit' => [
                'id' => $unit->id,
                'label' => $unit->round->type->unitLabel(false, $unit->number),
                'units' => $unit->round->units->count(),
                'title' => $item->title(),
                'code' => $item->discipline->code,
                'track' => UnitLifecycle::kind($unit) === 'track',
                'event' => ['id' => $item->event->id, 'name' => $item->event->name],
                'scheduled_at' => ($unit->scheduled_at ?? $item->scheduled_at)?->format('Y-m-d\TH:i'),
                'status' => $unit->status->value,
                'status_label' => $unit->status->label(),
                'seq' => $unit->seq,
            ],
            'athletes' => array_values($positions->map(function (StartPosition $position) use ($bibs, $checks, $performances) {
                /** @var CallRoomCheck|null $check */
                $check = $checks->get($position->id);
                $performance = $performances->get($position->id);

                return [
                    'id' => $position->id,
                    'lane' => $position->lane,
                    'position' => $position->position,
                    'bib' => $position->entry->athlete_id ? ($bibs[$position->entry->athlete_id] ?? null) : null,
                    'name' => $position->entry->displayName(),
                    'school' => $position->entry->school->short_name ?? $position->entry->school->name,
                    'withdrawn' => $position->entry->status === EntryStatus::Withdrawn,
                    'checked_in' => $check !== null,
                    'checked_at' => $check?->checked_in_at->toIso8601String(),
                    'checked_by' => $check?->checker?->name,
                    'bib_ok' => $check->bib_ok ?? true,
                    'notes' => $check?->notes,
                    'dns' => $performance?->status === Performance::DNS,
                ];
            })->all()),
        ];
    }

    public function open(Unit $unit, User $user): Unit
    {
        return $this->move($unit, $user, UnitStatus::Scheduled, UnitStatus::CallRoomOpen, 'Call room opened');
    }

    /**
     * Close the call room. Returns the unit and the names marked DNS.
     *
     * @return array{0: Unit, 1: list<string>}
     */
    public function close(Unit $unit, User $user): array
    {
        $marked = [];

        $unit = $this->move($unit, $user, UnitStatus::CallRoomOpen, UnitStatus::CallRoomClosed, 'Call room closed', function (Unit $unit) use ($user, &$marked) {
            $checked = $unit->callRoomChecks()->pluck('start_position_id')->map(fn ($id) => (int) $id)->all();
            $performances = $this->currentPerformances($unit);

            $absent = $unit->startPositions()->with('entry.athlete', 'entry.school')->get()
                ->reject(fn (StartPosition $position) => in_array($position->id, $checked, true)
                    || $position->entry->status === EntryStatus::Withdrawn
                    || $performances->get($position->id)?->status === Performance::DNS);

            foreach ($absent as $position) {
                $this->writeStatus($unit, $position->id, Performance::DNS, $performances->get($position->id), $user);
                $marked[] = $position->entry->displayName();
            }

            return ['dns' => $marked];
        });

        return [$unit, $marked];
    }

    /**
     * Open the call room again, taking back the DNS that closing it wrote.
     */
    public function reopen(Unit $unit, User $user): Unit
    {
        return $this->move($unit, $user, UnitStatus::CallRoomClosed, UnitStatus::CallRoomOpen, 'Call room reopened', function (Unit $unit) use ($user) {
            $undone = 0;
            foreach ($this->currentPerformances($unit) as $performance) {
                if ($performance->status === Performance::DNS && $performance->client_id === self::CLIENT) {
                    $this->writeStatus($unit, $performance->start_position_id, Performance::OK, $performance, $user);
                    $undone++;
                }
            }

            return ['dns_undone' => $undone];
        });
    }

    /**
     * Check an athlete in or out. Safe to send twice: the result is the
     * same state, and an unchanged state writes nothing.
     */
    public function check(Unit $unit, int $positionId, User $user, bool $in, bool $bibOk = true, ?string $notes = null): Unit
    {
        $notes = $notes !== null && trim($notes) !== '' ? Str::limit(trim($notes), 160, '') : null;

        return DB::transaction(function () use ($unit, $positionId, $user, $in, $bibOk, $notes) {
            /** @var Unit $unit */
            $unit = Unit::query()->lockForUpdate()->findOrFail($unit->id);

            if ($unit->status !== UnitStatus::CallRoomOpen) {
                throw ValidationException::withMessages(['status' => __('The call room is not open for this :what.', ['what' => UnitLifecycle::kind($unit) === 'track' ? 'heat' : 'flight'])]);
            }

            /** @var StartPosition|null $position */
            $position = $unit->startPositions()->with('entry.athlete', 'entry.school')->whereKey($positionId)->first();
            if ($position === null) {
                throw ValidationException::withMessages(['athlete' => __('That athlete is not in this :what.', ['what' => UnitLifecycle::kind($unit) === 'track' ? 'heat' : 'flight'])]);
            }

            /** @var CallRoomCheck|null $check */
            $check = $unit->callRoomChecks()->where('start_position_id', $positionId)->first();

            if ($in) {
                $check ??= new CallRoomCheck(['start_position_id' => $positionId, 'checked_in_at' => now(), 'checked_by' => $user->id]);
                $check->fill(['bib_ok' => $bibOk, 'notes' => $notes]);
                if ($check->exists && ! $check->isDirty()) {
                    return $unit;
                }
                $check->unit()->associate($unit);
                $check->save();
            } else {
                if ($check === null) {
                    return $unit;
                }
                $check->delete();
            }

            $unit->seq++;
            $unit->save();

            activity('results')->performedOn($unit)->causedBy($user)->event('call-room')->withProperties(array_filter([
                'athlete' => $position->entry->displayName(),
                'start_position_id' => $positionId,
                'checked_in' => $in,
                'bib_ok' => $in ? $bibOk : null,
                'notes' => $in ? $notes : null,
            ], fn ($value) => $value !== null))->log($in ? 'Checked in' : 'Check-in undone');

            return $unit;
        });
    }

    /**
     * @param  (callable(Unit): array<string, mixed>)|null  $then  extra writes under the same lock; returns details for the log
     */
    private function move(Unit $unit, User $user, UnitStatus $from, UnitStatus $to, string $label, ?callable $then = null): Unit
    {
        return DB::transaction(function () use ($unit, $user, $from, $to, $label, $then) {
            /** @var Unit $unit */
            $unit = Unit::query()->lockForUpdate()->findOrFail($unit->id);
            $was = $unit->status;

            if ($was !== $from) {
                throw ValidationException::withMessages(['status' => __('This is :status, so it cannot be :action.', [
                    'status' => strtolower($was->label()),
                    'action' => strtolower($label),
                ])]);
            }

            $details = $then !== null ? $then($unit) : [];

            $unit->status = $to;
            $unit->state_changed_at = now();
            $unit->seq++;
            $unit->save();

            activity('results')->performedOn($unit)->causedBy($user)->event('transition')
                ->withProperties(['action' => Str::slug($label, '_'), 'from' => $was->value, 'to' => $to->value] + $details)
                ->log($label);

            return $unit;
        });
    }

    /**
     * @return Collection<int, Performance> keyed by start position
     */
    private function currentPerformances(Unit $unit): Collection
    {
        return $unit->performances()->whereNull('superseded_at')->get()->keyBy('start_position_id');
    }

    /**
     * A new performance version with this status; the athlete's time and
     * warning carry over. Append-only: the old version is only marked
     * superseded.
     */
    private function writeStatus(Unit $unit, int $positionId, string $status, ?Performance $current, User $user): void
    {
        $current?->forceFill(['superseded_at' => now()])->save();

        $performance = new Performance([
            'uuid' => (string) Str::uuid(),
            'start_position_id' => $positionId,
            'status' => $status,
            'dq_rule' => null,
            'warned' => $current->warned ?? false,
            'time_ms' => $status === Performance::DNS ? null : $current?->time_ms,
            'version' => ($current->version ?? 0) + 1,
            'supersedes_id' => $current?->id,
            'entered_by' => $user->id,
            'client_id' => self::CLIENT,
        ]);
        $performance->unit()->associate($unit);
        $performance->save();
    }
}
