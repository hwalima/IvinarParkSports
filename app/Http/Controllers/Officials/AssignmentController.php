<?php

namespace App\Http\Controllers\Officials;

use App\Enums\AssignmentRole;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Event;
use App\Models\EventAssignment;
use App\Models\ProgrammeItem;
use App\Models\Unit;
use App\Models\User;
use App\Results\TrackSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who writes what at a meet (blueprint 04 §2, 03 Part B): the starter of a
 * heat, the timekeeper on lane 3 watch 2, the recorder of a flight. The
 * referee moves a writer to another official or device by editing one.
 */
class AssignmentController extends Controller
{
    public function index(Event $event): Response
    {
        $items = $event->programmeItems()
            ->with('discipline', 'ageGroup', 'rounds.units')
            ->get()
            ->sortBy(fn (ProgrammeItem $item) => sprintf('%s|%05d|%05d', $item->scheduled_at?->format('Y-m-d H:i') ?? '9999', $item->discipline->sort, $item->ageGroup->sort))
            ->values();

        $roles = AssignmentRole::cases();
        $officials = User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email', 'is_active'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'roles' => array_values(array_map(fn (AssignmentRole $role) => $role->value, array_filter($roles, fn (AssignmentRole $role) => $user->can($role->permission()->value)))),
            ])
            ->filter(fn (array $official) => $official['roles'] !== [])
            ->values();

        return Inertia::render('officials/Assignments', [
            'event' => ['id' => $event->id, 'name' => $event->name],
            'roles' => AssignmentRole::details(),
            'items' => $items->map(fn (ProgrammeItem $item) => [
                'id' => $item->id,
                'title' => $item->title(),
                'code' => $item->discipline->code,
                'kind' => TrackSettings::isTrack($item->discipline->type) ? 'track' : 'field',
                'scheduled_at' => $item->scheduled_at?->format('Y-m-d\TH:i'),
                'units' => $item->rounds->sortBy('sort')->flatMap(fn ($round) => $round->units->sortBy('number')->map(fn (Unit $unit) => [
                    'id' => $unit->id,
                    'label' => $round->type->unitLabel(! TrackSettings::isTrack($item->discipline->type), $unit->number),
                    'status_label' => $unit->status->label(),
                ]))->values(),
            ]),
            'officials' => $officials,
            'devices' => Device::query()->whereNull('revoked_at')->orderByDesc('last_seen_at')->get(['id', 'name', 'user_id', 'last_seen_at'])
                ->map(fn (Device $device) => [
                    'id' => $device->id,
                    'name' => $device->name,
                    'user_id' => $device->user_id,
                    'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                ])->values(),
            'assignments' => EventAssignment::query()
                ->with('user:id,name', 'device:id,name,revoked_at')
                ->where('event_id', $event->id)
                ->orderBy('role')
                ->orderBy('target_no')
                ->orderBy('watch_no')
                ->get()
                ->map(fn (EventAssignment $assignment) => [
                    'id' => $assignment->id,
                    'role' => $assignment->role->value,
                    'programme_item_id' => $assignment->programme_item_id,
                    'unit_id' => $assignment->unit_id,
                    'user' => ['id' => $assignment->user->id, 'name' => $assignment->user->name],
                    'device' => $assignment->device ? ['id' => $assignment->device->id, 'name' => $assignment->device->name, 'revoked' => $assignment->device->isRevoked()] : null,
                    'target_no' => $assignment->target_no,
                    'watch_no' => $assignment->watch_no,
                    'is_writer' => $assignment->is_writer,
                ])->values(),
        ]);
    }

    public function store(Request $request, Event $event): RedirectResponse
    {
        $assignment = new EventAssignment(['event_id' => $event->id, 'assigned_by' => $request->user()->id]);
        $this->save($request, $event, $assignment);
        $this->toast(__(':name assigned as :role.', ['name' => $assignment->user->name, 'role' => $assignment->role->label()]));

        return back();
    }

    public function update(Request $request, Event $event, EventAssignment $assignment): RedirectResponse
    {
        abort_unless($assignment->event_id === $event->id, 404);
        $this->save($request, $event, $assignment);
        $this->toast(__('Assignment saved. The pads follow it from their next change.'));

        return back();
    }

    public function destroy(Request $request, Event $event, EventAssignment $assignment): RedirectResponse
    {
        abort_unless($assignment->event_id === $event->id, 404);
        $assignment->loadMissing('user');

        activity('assignments')->performedOn($event)->causedBy($request->user())->event('unassigned')
            ->withProperties(['user' => $assignment->user->name, 'role' => $assignment->role->value, 'unit_id' => $assignment->unit_id, 'programme_item_id' => $assignment->programme_item_id])
            ->log('Official unassigned');
        $assignment->delete();
        $this->toast(__('Assignment removed.'));

        return back();
    }

    private function save(Request $request, Event $event, EventAssignment $assignment): void
    {
        $data = $request->validate([
            'role' => ['required', Rule::enum(AssignmentRole::class)],
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'scope' => ['required', Rule::in(['event', 'item', 'unit'])],
            'programme_item_id' => ['nullable', 'required_if:scope,item', 'required_if:scope,unit', 'integer', Rule::exists('programme_items', 'id')->where('event_id', $event->id)],
            'unit_id' => ['nullable', 'required_if:scope,unit', 'integer'],
            'device_id' => ['nullable', 'integer', Rule::exists('devices', 'id')->whereNull('revoked_at')],
            'target_no' => ['nullable', 'integer', 'min:1', 'max:30'],
            'watch_no' => ['nullable', 'integer', 'min:1', 'max:3'],
            'is_writer' => ['sometimes', 'boolean'],
        ], [
            'programme_item_id.required_if' => __('Pick the programme item.'),
            'unit_id.required_if' => __('Pick the heat or flight.'),
            'device_id.exists' => __('That device is revoked or gone.'),
        ]);

        $role = AssignmentRole::from($data['role']);
        /** @var User $official */
        $official = User::query()->findOrFail($data['user_id']);

        if (! $official->can($role->permission()->value)) {
            throw ValidationException::withMessages(['user_id' => __(':name cannot work as :role: their account lacks that role.', ['name' => $official->name, 'role' => $role->label()])]);
        }

        $itemId = $data['scope'] === 'event' ? null : (int) $data['programme_item_id'];
        $unitId = $data['scope'] === 'unit' ? (int) $data['unit_id'] : null;

        if ($itemId !== null) {
            /** @var ProgrammeItem $item */
            $item = ProgrammeItem::query()->with('discipline')->findOrFail($itemId);
            $kind = TrackSettings::isTrack($item->discipline->type) ? 'track' : 'field';
            if ($role->appliesTo() !== 'any' && $role->appliesTo() !== $kind) {
                throw ValidationException::withMessages(['role' => __(':role works on :kind events only.', ['role' => $role->label(), 'kind' => $role->appliesTo()])]);
            }
            if ($unitId !== null && ! $item->units()->where('units.id', $unitId)->exists()) {
                throw ValidationException::withMessages(['unit_id' => __('That heat or flight is not part of :item.', ['item' => $item->title()])]);
            }
        }

        $isTimekeeper = $role === AssignmentRole::Timekeeper;
        $values = [
            'role' => $role,
            'user_id' => $official->id,
            'programme_item_id' => $itemId,
            'unit_id' => $unitId,
            'device_id' => $data['device_id'] ?? null,
            'target_no' => $isTimekeeper ? ($data['target_no'] ?? null) : null,
            'watch_no' => $isTimekeeper ? ($data['watch_no'] ?? null) : null,
            'is_writer' => (bool) ($data['is_writer'] ?? true),
        ];

        $twin = EventAssignment::query()
            ->where('event_id', $event->id)
            ->where('role', $role->value)
            ->where('user_id', $official->id)
            ->where('programme_item_id', $itemId)
            ->where('unit_id', $unitId)
            ->where('target_no', $values['target_no'])
            ->where('watch_no', $values['watch_no'])
            ->when($assignment->exists, fn ($query) => $query->whereKeyNot($assignment->id))
            ->exists();
        if ($twin) {
            throw ValidationException::withMessages(['user_id' => __(':name already has this assignment.', ['name' => $official->name])]);
        }

        if ($isTimekeeper && $values['is_writer'] && $values['target_no'] !== null && $values['watch_no'] !== null) {
            $taken = EventAssignment::query()
                ->with('user:id,name')
                ->where('event_id', $event->id)
                ->where('role', $role->value)
                ->where('programme_item_id', $itemId)
                ->where('unit_id', $unitId)
                ->where('target_no', $values['target_no'])
                ->where('watch_no', $values['watch_no'])
                ->where('is_writer', true)
                ->when($assignment->exists, fn ($query) => $query->whereKeyNot($assignment->id))
                ->first();
            if ($taken !== null) {
                throw ValidationException::withMessages(['watch_no' => __(':name already holds that watch.', ['name' => $taken->user->name])]);
            }
        }

        $was = $assignment->exists ? $assignment->only(['user_id', 'device_id', 'is_writer', 'target_no', 'watch_no']) : null;
        $assignment->fill($values)->save();
        $assignment->load('user');

        activity('assignments')->performedOn($event)->causedBy($request->user())->event($was === null ? 'assigned' : 'reassigned')
            ->withProperties(array_filter([
                'user' => $official->name,
                'role' => $role->value,
                'programme_item_id' => $itemId,
                'unit_id' => $unitId,
                'device_id' => $values['device_id'],
                'target_no' => $values['target_no'],
                'watch_no' => $values['watch_no'],
                'is_writer' => $values['is_writer'],
                'before' => $was,
            ], fn ($value) => $value !== null))
            ->log($was === null ? 'Official assigned' : 'Assignment changed');
    }
}
