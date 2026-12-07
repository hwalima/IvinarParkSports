<?php

namespace App\Http\Controllers\Competition;

use App\Enums\AssignmentRole;
use App\Enums\DisciplineType;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Results\TrackResults;
use App\Results\TrackSettings;
use App\Results\UnitLifecycle;
use App\Services\Officials\Assignments;
use App\Services\Officials\DeviceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Track pads (blueprint 05 §7, 07 §7): the starter, the timekeepers and the
 * Chief Timekeeper's desk. Changes arrive through the outbox at
 * results/sync; this controller serves the pages and snapshots.
 */
class TrackController extends Controller
{
    public const ROLES = ['starter', 'timekeeper', 'desk'];

    public function index(Request $request): Response
    {
        $units = Unit::query()
            ->with('round.programmeItem.discipline', 'round.programmeItem.ageGroup', 'round.programmeItem.event', 'round.units')
            ->withCount('startPositions')
            ->whereHas('round.programmeItem.discipline', fn ($query) => $query->whereIn('type', [DisciplineType::Track, DisciplineType::Relay]))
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

        return Inertia::render('track/Index', [
            'units' => $units->map(function (Unit $unit) {
                $item = $unit->round->programmeItem;

                return [
                    'id' => $unit->id,
                    'label' => $unit->round->type->unitLabel(false, $unit->number),
                    'heats' => $unit->round->units->count(),
                    'title' => $item->title(),
                    'code' => $item->discipline->code,
                    'event' => ['id' => $item->event->id, 'name' => $item->event->name],
                    'scheduled_at' => ($unit->scheduled_at ?? $item->scheduled_at)?->format('Y-m-d\TH:i'),
                    'status' => $unit->status->value,
                    'status_label' => $unit->status->label(),
                    'athletes' => (int) $unit->getAttribute('start_positions_count'),
                ];
            }),
            'can' => $this->can($request),
        ]);
    }

    public function pad(Request $request, Unit $unit, string $role, TrackResults $results): Response
    {
        $this->ensureTrack($unit);
        abort_unless(in_array($role, self::ROLES, true), 404);
        abort_unless($this->can($request)[$role], 403);

        return Inertia::render('track/Pad', [
            'role' => $role,
            'snapshot' => $results->snapshot($unit),
            'assignment' => app(Assignments::class)->forPad($unit, match ($role) {
                'starter' => AssignmentRole::Starter,
                'timekeeper' => AssignmentRole::Timekeeper,
                default => AssignmentRole::ChiefTimekeeper,
            }, $request->user()),
            'can' => $this->can($request) + [
                'finish' => UnitLifecycle::allows($request->user(), $unit, 'finish'),
                'reopen' => UnitLifecycle::allows($request->user(), $unit, 'reopen'),
            ],
        ]);
    }

    public function snapshot(Request $request, Unit $unit, TrackResults $results): JsonResponse
    {
        $this->ensureTrack($unit);

        if ($request->filled('seq') && (int) $request->query('seq') === $unit->seq) {
            return response()->json(['changed' => false, 'seq' => $unit->seq]);
        }

        return response()->json(['changed' => true, 'snapshot' => $results->snapshot($unit)]);
    }

    /**
     * The Chief Timekeeper confirms the times: results go to the Track
     * Referee as PROVISIONAL.
     */
    public function finish(Request $request, Unit $unit, UnitLifecycle $lifecycle): RedirectResponse
    {
        $this->ensureAssigned($request, $unit);
        $this->ensureTrack($unit);
        $lifecycle->apply($unit, 'finish', $request->user(), device: $request->userAgent());
        $this->toast(__('Times confirmed. The heat is with the Track Referee.'));

        return back();
    }

    public function reopen(Request $request, Unit $unit, UnitLifecycle $lifecycle): RedirectResponse
    {
        $this->ensureTrack($unit);
        $lifecycle->apply($unit, 'reopen', $request->user(), device: $request->userAgent());
        $this->toast(__('Heat reopened for the timekeepers.'));

        return back();
    }

    /**
     * @return array{starter: bool, timekeeper: bool, desk: bool}
     */
    private function can(Request $request): array
    {
        $user = $request->user();

        return [
            'starter' => $user->can('results.start'),
            'timekeeper' => $user->can('results.enter-track'),
            'desk' => $user->can('results.enter-track'),
        ];
    }

    private function ensureTrack(Unit $unit): void
    {
        $unit->loadMissing('round.programmeItem.discipline');
        abort_unless(TrackSettings::isTrack($unit->round->programmeItem->discipline->type), 404);
    }

    /**
     * Only the assigned Chief Timekeeper confirms the times (blueprint 04 §2).
     */
    private function ensureAssigned(Request $request, Unit $unit): void
    {
        app(Assignments::class)->ensure($unit, AssignmentRole::ChiefTimekeeper, $request->user(), app(DeviceRegistry::class)->current($request));
    }
}
