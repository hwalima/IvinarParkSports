<?php

namespace App\Services\Officials;

use App\Enums\AssignmentRole;
use App\Models\Device;
use App\Models\EventAssignment;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * One writer per unit and data type (blueprint 04 §2).
 *
 * For a unit and a role, the most specific scope with any assignment wins:
 * the heat or flight itself, then its programme item, then the whole meet.
 * With no assignment at any scope, nothing extra is checked and the role
 * permission alone decides, so a meet without assignments works as before.
 * Otherwise only a writer assignment for this user may write; if it names
 * a device, only from that device; a timekeeper only on their lane (or
 * place) and watch.
 */
final class Assignments
{
    /** @var array<string, Collection<int, EventAssignment>> */
    private array $memo = [];

    /**
     * @return Collection<int, EventAssignment>
     */
    public function scoped(Unit $unit, AssignmentRole $role): Collection
    {
        $key = $unit->id.':'.$role->value;

        return $this->memo[$key] ??= $this->load($unit, $role);
    }

    /**
     * Why this user may not write, or null if they may.
     *
     * @param  bool  $anyDevice  true when no device is known yet (a page load)
     */
    public function check(Unit $unit, AssignmentRole $role, User $user, ?Device $device, ?int $targetNo = null, ?int $watchNo = null, bool $anyDevice = false): ?string
    {
        $assigned = $this->scoped($unit, $role);

        if ($assigned->isEmpty()) {
            return null;
        }

        $mine = $assigned->filter(fn (EventAssignment $a) => $a->user_id === $user->id);
        $what = $this->what($unit);

        if ($mine->isEmpty()) {
            $names = $assigned->where('is_writer', true)->map(fn (EventAssignment $a) => $a->user->name)->unique()->values()->all();

            return $names === []
                ? "Nobody is assigned to write as {$role->label()} for this {$what}. Ask the referee."
                : "{$role->label()} for this {$what}: ".implode(', ', $names).'. Ask the referee to assign you.';
        }

        $writers = $mine->where('is_writer', true);
        if ($writers->isEmpty()) {
            return "You are watching this {$what} only, not writing as {$role->label()}.";
        }

        if (! $anyDevice) {
            $onDevice = $writers->filter(fn (EventAssignment $a) => $a->device_id === null || $a->device_id === $device?->id);
            if ($onDevice->isEmpty()) {
                $names = $writers->map(fn (EventAssignment $a) => $a->device->name ?? 'another device')->unique()->implode(', ');

                return "You write as {$role->label()} from {$names}, not from this device.";
            }
            $writers = $onDevice;
        }

        if ($role === AssignmentRole::Timekeeper && $targetNo !== null) {
            $slot = $writers->first(fn (EventAssignment $a) => ($a->target_no === null || $a->target_no === $targetNo)
                && ($a->watch_no === null || $watchNo === null || $a->watch_no === $watchNo));
            if ($slot === null) {
                $yours = $writers->map(fn (EventAssignment $a) => $a->slot())->filter()->unique()->implode(', ');

                return "You are assigned to {$yours}.";
            }
        }

        return null;
    }

    /**
     * Refuse a write from a page (confirm times, finish a flight, the call
     * room) unless this user is the assigned writer.
     *
     * @throws ValidationException
     */
    public function ensure(Unit $unit, AssignmentRole $role, User $user, ?Device $device): void
    {
        $why = $this->check($unit, $role, $user, $device);
        if ($why !== null) {
            throw ValidationException::withMessages(['status' => $why]);
        }
    }

    /**
     * What a pad shows: may this user write here, and if not why; for a
     * timekeeper, the lane (or place) and watch they hold.
     *
     * @return array{assigned: bool, writer: bool, message: string|null, target_no: int|null, watch_no: int|null, writers: list<string>}
     */
    public function forPad(Unit $unit, AssignmentRole $role, User $user): array
    {
        $assigned = $this->scoped($unit, $role);
        $message = $this->check($unit, $role, $user, null, anyDevice: true);
        $mine = $assigned->first(fn (EventAssignment $a) => $a->user_id === $user->id && $a->is_writer);

        return [
            'assigned' => $assigned->isNotEmpty(),
            'writer' => $message === null,
            'message' => $message,
            'target_no' => $mine?->target_no,
            'watch_no' => $mine?->watch_no,
            'writers' => array_values($assigned->where('is_writer', true)->map(fn (EventAssignment $a) => $a->user->name)->unique()->values()->all()),
        ];
    }

    /**
     * @return Collection<int, EventAssignment>
     */
    private function load(Unit $unit, AssignmentRole $role): Collection
    {
        $unit->loadMissing('round.programmeItem');
        $item = $unit->round->programmeItem;

        $all = EventAssignment::query()
            ->with('user:id,name', 'device:id,name')
            ->where('event_id', $item->event_id)
            ->where('role', $role->value)
            ->where(fn ($query) => $query
                ->where('unit_id', $unit->id)
                ->orWhere(fn ($query) => $query->whereNull('unit_id')->where('programme_item_id', $item->id))
                ->orWhere(fn ($query) => $query->whereNull('unit_id')->whereNull('programme_item_id')))
            ->get();

        $onUnit = $all->where('unit_id', $unit->id);
        if ($onUnit->isNotEmpty()) {
            return $onUnit->values();
        }

        $onItem = $all->whereNull('unit_id')->where('programme_item_id', $item->id);

        return $onItem->isNotEmpty()
            ? $onItem->values()
            : $all->whereNull('unit_id')->whereNull('programme_item_id')->values();
    }

    private function what(Unit $unit): string
    {
        $unit->loadMissing('round.programmeItem.discipline');

        return in_array($unit->round->programmeItem->discipline->type->value, ['track', 'relay'], true) ? 'heat' : 'flight';
    }
}
