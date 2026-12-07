<?php

namespace App\Http\Controllers\Competition;

use App\Enums\UnitStatus;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\User;
use App\Results\FieldResults;
use App\Results\TrackResults;
use App\Results\UnitLifecycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * The referees' results desk (blueprint 05 §5): every heat and flight that has
 * started, what state it is in, and the sign-off, protest and publish
 * actions the signed-in official may take.
 */
class ResultsController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $units = Unit::query()
            ->with('round.programmeItem.discipline', 'round.programmeItem.ageGroup', 'round.programmeItem.event', 'round.units', 'signer')
            ->whereNotIn('status', [UnitStatus::Scheduled, UnitStatus::CallRoomOpen, UnitStatus::CallRoomClosed])
            ->whereHas('round.programmeItem.event', fn ($query) => $query->whereDate('ends_on', '>=', now()->subDays(7)))
            ->orderByDesc('state_changed_at')
            ->get();

        return Inertia::render('results/Index', [
            'units' => $units->map(fn (Unit $unit) => $this->summary($unit, $user))->values(),
        ]);
    }

    public function show(Request $request, Unit $unit, FieldResults $field, TrackResults $track): Response
    {
        /** @var User $user */
        $user = $request->user();
        $unit->load('round.programmeItem.discipline', 'round.programmeItem.ageGroup', 'round.programmeItem.event', 'round.units', 'signer');
        $kind = UnitLifecycle::kind($unit);
        $snapshot = $kind === 'track' ? $track->snapshot($unit) : $field->snapshot($unit);

        $timeline = Activity::query()
            ->with('causer')
            ->where('log_name', 'results')
            ->where('subject_type', $unit->getMorphClass())
            ->where('subject_id', $unit->id)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (Activity $activity) => [
                'id' => $activity->id,
                'label' => $activity->description,
                'action' => $activity->getExtraProperty('action'),
                'to' => $activity->getExtraProperty('to'),
                'note' => $activity->getExtraProperty('note'),
                'by' => $activity->causer instanceof User ? $activity->causer->name : 'ARENA',
                'at' => $activity->created_at?->toIso8601String(),
            ]);

        return Inertia::render('results/Show', [
            'unit' => $this->summary($unit, $user),
            'snapshot' => $snapshot,
            'timeline' => $timeline,
        ]);
    }

    public function transition(Request $request, Unit $unit, UnitLifecycle $lifecycle): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'string', Rule::in(['finish', 'photo', 'reopen', 'sign', 'unsign', 'protest', 'resolve', 'finalise', 'publish'])],
            'note' => [Rule::requiredIf(in_array($request->input('action'), ['protest', 'resolve', 'reopen'], true)), 'nullable', 'string', 'max:500'],
        ], [
            'note.required' => __('Write a short reason. It goes into the results record.'),
        ]);

        // The lifecycle checks the state first, then the official's rights.
        $lifecycle->apply($unit, $data['action'], $request->user(), $data['note'] ?? null, $request->userAgent());
        $this->toast(UnitLifecycle::label($data['action']).'.');

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Unit $unit, User $user): array
    {
        $item = $unit->round->programmeItem;
        $kind = UnitLifecycle::kind($unit);

        return [
            'id' => $unit->id,
            'kind' => $kind,
            'label' => $unit->round->type->unitLabel($kind === 'field', $unit->number),
            'units' => $unit->round->units->count(),
            'title' => $item->title(),
            'code' => $item->discipline->code,
            'item_id' => $item->id,
            'event' => ['id' => $item->event->id, 'name' => $item->event->name],
            'status' => $unit->status->value,
            'status_label' => $unit->status->label(),
            'state_changed_at' => $unit->state_changed_at?->toIso8601String(),
            'signed_by' => $unit->signer?->name,
            'signed_at' => $unit->signed_at?->toIso8601String(),
            'protest_until' => $unit->protest_until?->toIso8601String(),
            'published_at' => $unit->published_at?->toIso8601String(),
            'actions' => UnitLifecycle::available($user, $unit),
        ];
    }
}
