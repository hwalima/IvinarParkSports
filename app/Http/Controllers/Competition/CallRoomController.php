<?php

namespace App\Http\Controllers\Competition;

use App\Enums\AssignmentRole;
use App\Enums\UnitStatus;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Results\CallRoom;
use App\Results\UnitLifecycle;
use App\Services\Officials\Assignments;
use App\Services\Officials\DeviceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The call room steward's pages (blueprint 05 §9): a list of the heats and
 * flights still to go, and one dark pad per unit to check athletes in.
 */
class CallRoomController extends Controller
{
    /** Units the call room still has work on. */
    private const OPEN_STATES = [UnitStatus::Scheduled, UnitStatus::CallRoomOpen, UnitStatus::CallRoomClosed];

    public function index(): Response
    {
        $units = Unit::query()
            ->with('round.programmeItem.discipline', 'round.programmeItem.ageGroup', 'round.programmeItem.event', 'round.units')
            ->withCount(['startPositions', 'callRoomChecks'])
            ->whereHas('round.programmeItem.event', fn ($query) => $query->whereDate('ends_on', '>=', now()->subDays(7)))
            ->get()
            ->sortBy(fn (Unit $unit) => [
                $unit->round->programmeItem->event->starts_on->toDateString(),
                $unit->scheduled_at?->toDateTimeString() ?? $unit->round->programmeItem->scheduled_at?->toDateTimeString() ?? '9',
                $unit->round->programmeItem->id,
                $unit->round->sort,
                $unit->number,
            ])
            ->values();

        return Inertia::render('callroom/Index', [
            'units' => $units->map(function (Unit $unit) {
                $item = $unit->round->programmeItem;

                return [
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
                    'pending' => in_array($unit->status, self::OPEN_STATES, true),
                    'athletes' => (int) $unit->getAttribute('start_positions_count'),
                    'checked_in' => (int) $unit->getAttribute('call_room_checks_count'),
                ];
            }),
        ]);
    }

    public function show(Request $request, Unit $unit, CallRoom $callRoom): Response
    {
        return Inertia::render('callroom/Unit', [
            'snapshot' => $callRoom->snapshot($unit),
            'assignment' => app(Assignments::class)->forPad($unit, AssignmentRole::CallRoomSteward, $request->user()),
        ]);
    }

    public function snapshot(Request $request, Unit $unit, CallRoom $callRoom): JsonResponse
    {
        if ($request->filled('seq') && (int) $request->query('seq') === $unit->seq) {
            return response()->json(['changed' => false, 'seq' => $unit->seq])->header('Cache-Control', 'no-store');
        }

        return response()->json(['changed' => true, 'snapshot' => $callRoom->snapshot($unit)])->header('Cache-Control', 'no-store');
    }

    public function open(Request $request, Unit $unit, CallRoom $callRoom): RedirectResponse
    {
        $this->ensureAssigned($request, $unit);
        $callRoom->open($unit, $request->user());
        $this->toast(__('Call room open. Check the athletes in.'));

        return back();
    }

    public function close(Request $request, Unit $unit, CallRoom $callRoom): RedirectResponse
    {
        $this->ensureAssigned($request, $unit);
        [, $marked] = $callRoom->close($unit, $request->user());
        $this->toast($marked === []
            ? __('Call room closed. Everyone is here.')
            : trans_choice('Call room closed. :count athlete marked DNS.|Call room closed. :count athletes marked DNS.', count($marked)));

        return back();
    }

    public function reopen(Request $request, Unit $unit, CallRoom $callRoom): RedirectResponse
    {
        $this->ensureAssigned($request, $unit);
        $callRoom->reopen($unit, $request->user());
        $this->toast(__('Call room reopened. Its DNS marks are taken back.'));

        return back();
    }

    /**
     * Check one athlete in or out. Sending the same state twice changes
     * nothing (blueprint 04 §3).
     */
    public function check(Request $request, Unit $unit, int $position, CallRoom $callRoom): RedirectResponse
    {
        $this->ensureAssigned($request, $unit);
        $data = $request->validate([
            'checked_in' => ['required', 'boolean'],
            'bib_ok' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:160'],
        ]);

        $callRoom->check($unit, $position, $request->user(), (bool) $data['checked_in'], (bool) ($data['bib_ok'] ?? true), $data['notes'] ?? null);

        return back();
    }

    /**
     * Only the assigned call room steward opens, closes or checks in (blueprint 04 §2).
     */
    private function ensureAssigned(Request $request, Unit $unit): void
    {
        app(Assignments::class)->ensure($unit, AssignmentRole::CallRoomSteward, $request->user(), app(DeviceRegistry::class)->current($request));
    }
}
