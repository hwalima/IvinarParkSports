<?php

namespace App\Http\Controllers\Competition;

use App\Enums\AssignmentRole;
use App\Enums\DisciplineType;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Results\FieldResults;
use App\Results\FieldSettings;
use App\Results\UnitLifecycle;
use App\Results\VerticalOrder;
use App\Services\Officials\Assignments;
use App\Services\Officials\DeviceRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The field judge pad (blueprint 05 §6, 07 §7): pick a flight, record
 * attempts (also offline, through the outbox), then hand the flight to the
 * referee.
 */
class JudgeController extends Controller
{
    public function index(): Response
    {
        $units = Unit::query()
            ->with('round.programmeItem.discipline', 'round.programmeItem.ageGroup', 'round.programmeItem.event', 'round.units')
            ->withCount('startPositions')
            ->whereHas('round.programmeItem.discipline', fn ($query) => $query->whereIn('type', [
                DisciplineType::HorizontalJump, DisciplineType::VerticalJump, DisciplineType::Throw,
            ]))
            ->whereHas('round.programmeItem.event', fn ($query) => $query->whereDate('ends_on', '>=', now()->subDays(7)))
            ->get()
            ->sortBy(fn (Unit $unit) => [
                $unit->round->programmeItem->event->starts_on->toDateString(),
                $unit->scheduled_at?->toDateTimeString() ?? $unit->round->programmeItem->scheduled_at?->toDateTimeString() ?? '9',
                $unit->number,
            ])
            ->values();

        return Inertia::render('judge/Index', [
            'units' => $units->map(function (Unit $unit) {
                $item = $unit->round->programmeItem;

                return [
                    'id' => $unit->id,
                    'label' => $unit->round->type->unitLabel(true, $unit->number),
                    'flights' => $unit->round->units->count(),
                    'title' => $item->title(),
                    'code' => $item->discipline->code,
                    'kind' => FieldSettings::kind($item->discipline->type),
                    'event' => ['id' => $item->event->id, 'name' => $item->event->name],
                    'scheduled_at' => ($unit->scheduled_at ?? $item->scheduled_at)?->format('Y-m-d\TH:i'),
                    'status' => $unit->status->value,
                    'status_label' => $unit->status->label(),
                    'athletes' => (int) $unit->getAttribute('start_positions_count'),
                    'seq' => $unit->seq,
                ];
            }),
        ]);
    }

    public function pad(Request $request, Unit $unit, FieldResults $results): Response
    {
        $this->ensureField($unit);
        $snapshot = $results->snapshot($unit);

        return Inertia::render('judge/Pad', [
            'snapshot' => $snapshot,
            'assignment' => app(Assignments::class)->forPad($unit, AssignmentRole::Recorder, $request->user()),
            'suggested_height' => $snapshot['settings']['kind'] === FieldSettings::VERTICAL
                ? VerticalOrder::suggestNext($snapshot['settings']['heights'], $snapshot['settings']['start_height'], $snapshot['settings']['increment'])
                : null,
            'can' => [
                'confirm' => $request->user()->can('results.confirm-field'),
                'manage' => $request->user()->can('competition.manage'),
            ],
        ]);
    }

    /**
     * The flight's state for a pad that is polling. With ?seq= the answer
     * is short when nothing changed.
     */
    public function snapshot(Request $request, Unit $unit, FieldResults $results): JsonResponse
    {
        $this->ensureField($unit);

        if ($request->filled('seq') && (int) $request->query('seq') === $unit->seq) {
            return response()->json(['changed' => false, 'seq' => $unit->seq]);
        }

        return response()->json(['changed' => true, 'snapshot' => $results->snapshot($unit)]);
    }

    /**
     * The judge hands the flight to the referee: results become PROVISIONAL.
     */
    public function finish(Request $request, Unit $unit, UnitLifecycle $lifecycle): RedirectResponse
    {
        $this->ensureAssigned($request, $unit);
        $this->ensureField($unit);
        $lifecycle->apply($unit, 'finish', $request->user(), device: $request->userAgent());
        $this->toast(__('Flight finished. Results are provisional until the referee confirms them.'));

        return back();
    }

    /**
     * The referee sends a provisional flight back to the judges.
     */
    public function reopen(Request $request, Unit $unit, UnitLifecycle $lifecycle): RedirectResponse
    {
        $this->ensureField($unit);
        $lifecycle->apply($unit, 'reopen', $request->user(), device: $request->userAgent());
        $this->toast(__('Flight reopened for the judges.'));

        return back();
    }

    private function isField(Unit $unit): bool
    {
        $unit->loadMissing('round.programmeItem.discipline');

        return FieldSettings::kind($unit->round->programmeItem->discipline->type) !== null;
    }

    private function ensureField(Unit $unit): void
    {
        abort_unless($this->isField($unit), 404);
    }

    /**
     * Only the assigned recorder hands the flight to the referee (blueprint 04 §2).
     */
    private function ensureAssigned(Request $request, Unit $unit): void
    {
        app(Assignments::class)->ensure($unit, AssignmentRole::Recorder, $request->user(), app(DeviceRegistry::class)->current($request));
    }
}
