<?php

namespace App\Http\Controllers\Competition;

use App\Enums\DisciplineType;
use App\Enums\UnitStatus;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\User;
use App\Results\FieldResults;
use App\Results\FieldSettings;
use App\Results\VerticalOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The field judge pad (blueprint §9.1, §13.3): pick a flight, record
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
     * Apply a batch from a pad's outbox. Each change gets its own answer,
     * so one refused change never blocks the rest.
     */
    public function sync(Request $request, FieldResults $results): JsonResponse
    {
        $data = $request->validate([
            'client_id' => ['nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*' => ['array'],
            'items.*.unit' => ['required', 'integer'],
        ]);

        /** @var User $user */
        $user = $request->user();
        // Validated data keeps only keys with rules; each change carries more.
        /** @var list<array<string, mixed>> $items */
        $items = array_values((array) $request->input('items'));
        $units = Unit::query()->whereKey(array_unique(array_map(fn (array $item) => (int) $item['unit'], $items)))->get()->keyBy('id');
        $answers = [];
        $seqs = [];

        foreach ($items as $item) {
            $unit = $units->get((int) $item['unit']);
            if ($unit === null || ! $this->isField($unit)) {
                $answers[] = ['uuid' => $item['uuid'] ?? null, 'status' => FieldResults::REJECTED, 'message' => 'That flight does not exist.'];

                continue;
            }

            $answer = $results->apply($unit, $item, $user, $data['client_id'] ?? null);
            if (isset($answer['seq'])) {
                $seqs[$unit->id] = $answer['seq'];
            }
            $answers[] = $answer;
        }

        return response()->json(['results' => $answers, 'seqs' => (object) $seqs]);
    }

    /**
     * The judge hands the flight to the referee: results become PROVISIONAL.
     */
    public function finish(Request $request, Unit $unit, FieldResults $results): RedirectResponse
    {
        $this->ensureField($unit);

        if ($unit->status !== UnitStatus::InProgress) {
            throw ValidationException::withMessages(['status' => __('Only a flight in progress can be finished.')]);
        }

        $results->transition($unit, UnitStatus::Provisional);
        activity('results')->performedOn($unit)->causedBy($request->user())->event('finished')->log('Finished field flight');
        $this->toast(__('Flight finished. Results are provisional until the referee confirms them.'));

        return back();
    }

    /**
     * The referee sends a provisional flight back to the judges.
     */
    public function reopen(Request $request, Unit $unit, FieldResults $results): RedirectResponse
    {
        $this->ensureField($unit);

        if ($unit->status !== UnitStatus::Provisional) {
            throw ValidationException::withMessages(['status' => __('Only a provisional flight can be reopened.')]);
        }

        $results->transition($unit, UnitStatus::InProgress);
        activity('results')->performedOn($unit)->causedBy($request->user())->event('reopened')->log('Reopened field flight');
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
}
