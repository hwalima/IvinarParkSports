<?php

namespace App\Http\Controllers\Competition;

use App\Enums\EntryStatus;
use App\Http\Controllers\Controller;
use App\Models\AgeGroup;
use App\Models\Discipline;
use App\Models\Event;
use App\Models\EventSession;
use App\Models\ProgrammeItem;
use App\Models\Space;
use App\Support\ProgrammePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The meet programme: which disciplines run for which age groups, when and
 * where (blueprint 05 §1).
 */
class ProgrammeController extends Controller
{
    public function index(Event $event): Response
    {
        abort_unless($event->kind->isAthletics(), 404);

        $event->load('sessions', 'ageGroups', 'venue');

        $items = $event->programmeItems()
            ->with('discipline', 'ageGroup', 'session', 'space', 'event')
            ->withCount(['entries' => fn ($query) => $query->where('status', EntryStatus::Entered)])
            ->withCount('units')
            ->get()
            ->sortBy(fn (ProgrammeItem $item) => sprintf(
                '%s|%05d|%05d|%s',
                $item->scheduled_at?->format('Y-m-d H:i') ?? '9999',
                $item->discipline->sort,
                $item->ageGroup->sort,
                $item->ageGroup->gender->value,
            ))
            ->values();

        return Inertia::render('events/Programme', [
            'event' => ProgrammePresenter::event($event),
            'items' => $items->map(fn (ProgrammeItem $item) => ProgrammePresenter::item($item)),
            'sessions' => $event->sessions->map(fn (EventSession $session) => [
                'value' => (string) $session->id,
                'label' => $session->name,
                'starts_at' => $session->starts_at->format('Y-m-d\TH:i'),
                'ends_at' => $session->ends_at->format('Y-m-d\TH:i'),
            ]),
            'ageGroups' => $event->ageGroups->map(fn (AgeGroup $group) => ProgrammePresenter::ageGroup($group)),
            'disciplines' => Discipline::query()->where('is_active', true)->orderBy('sort')->get()
                ->map(fn (Discipline $discipline) => [
                    'id' => $discipline->id,
                    'code' => $discipline->code,
                    'name' => $discipline->name,
                    'type' => $discipline->type->value,
                    'type_label' => $discipline->type->label(),
                    'space_type' => $discipline->space_type?->value,
                ]),
            'spaces' => Space::query()->where('venue_id', $event->venue_id)->where('is_active', true)
                ->orderBy('sort')->get()
                ->map(fn (Space $space) => [
                    'value' => (string) $space->id,
                    'label' => $space->name,
                    'type' => $space->type->value,
                ]),
        ]);
    }

    /**
     * Add every chosen discipline for every chosen age group in one go.
     * Combinations already in the programme are skipped.
     */
    public function bulk(Request $request, Event $event): RedirectResponse
    {
        abort_unless($event->kind->isAthletics(), 404);

        $data = $request->validate([
            'discipline_ids' => ['required', 'array', 'min:1'],
            'discipline_ids.*' => ['integer', 'distinct', Rule::exists('disciplines', 'id')->where('is_active', true)],
            'age_group_ids' => ['required', 'array', 'min:1'],
            'age_group_ids.*' => ['integer', 'distinct', Rule::exists('age_groups', 'id')->where('event_id', $event->id)],
            'event_session_id' => ['nullable', 'integer', Rule::exists('event_sessions', 'id')->where('event_id', $event->id)],
        ], [
            'discipline_ids.required' => __('Pick at least one discipline.'),
            'age_group_ids.required' => __('Pick at least one age group.'),
        ]);

        $spaces = Space::query()->where('venue_id', $event->venue_id)->where('is_active', true)
            ->orderBy('sort')->get()->groupBy(fn (Space $space) => $space->type->value);
        $disciplines = Discipline::query()->findMany($data['discipline_ids'])->keyBy('id');
        $created = 0;

        foreach ($data['discipline_ids'] as $disciplineId) {
            $discipline = $disciplines[(int) $disciplineId];

            foreach ($data['age_group_ids'] as $ageGroupId) {
                $item = $event->programmeItems()->firstOrCreate(
                    ['discipline_id' => $discipline->id, 'age_group_id' => (int) $ageGroupId],
                    [
                        'event_session_id' => $data['event_session_id'] ?? null,
                        'space_id' => $discipline->space_type ? $spaces->get($discipline->space_type->value)?->first()?->id : null,
                    ],
                );

                $created += $item->wasRecentlyCreated ? 1 : 0;
            }
        }

        $total = count($data['discipline_ids']) * count($data['age_group_ids']);

        $this->toast($created === $total
            ? trans_choice('{1} Added 1 item to the programme.|[2,*] Added :count items to the programme.', $created)
            : __('Added :created items. :skipped were already in the programme.', ['created' => $created, 'skipped' => $total - $created]),
            $created === 0 ? 'info' : 'success');

        return back();
    }

    public function update(Request $request, Event $event, ProgrammeItem $programmeItem): RedirectResponse
    {
        [$first, $last] = $event->window();

        $data = $request->validate([
            'event_session_id' => ['nullable', 'integer', Rule::exists('event_sessions', 'id')->where('event_id', $event->id)],
            'space_id' => ['nullable', 'integer', Rule::exists('spaces', 'id')->where('venue_id', $event->venue_id)],
            'scheduled_at' => ['nullable', 'date', 'after_or_equal:'.$first->format('Y-m-d H:i'), 'before_or_equal:'.$last->format('Y-m-d H:i:s')],
            'entry_limit_per_school' => ['nullable', 'integer', 'min:1', 'max:20'],
        ], [
            'scheduled_at.after_or_equal' => __('Pick a time on one of the meet days.'),
            'scheduled_at.before_or_equal' => __('Pick a time on one of the meet days.'),
        ]);

        if (! empty($data['scheduled_at']) && ! empty($data['event_session_id'])) {
            $session = EventSession::query()->findOrFail($request->integer('event_session_id'));
            $at = Carbon::parse($data['scheduled_at']);

            if ($at->lt($session->starts_at) || $at->gt($session->ends_at)) {
                throw ValidationException::withMessages([
                    'scheduled_at' => __('That time is outside :session (:from–:until).', [
                        'session' => $session->name,
                        'from' => $session->starts_at->format('H:i'),
                        'until' => $session->ends_at->format('H:i'),
                    ]),
                ]);
            }
        }

        $programmeItem->update($data);

        $this->toast(__(':item saved.', ['item' => $programmeItem->title()]));

        return back();
    }

    public function destroy(Event $event, ProgrammeItem $programmeItem): RedirectResponse
    {
        if ($programmeItem->hasStarted()) {
            throw ValidationException::withMessages(['item' => __('This item has started, so it cannot be removed.')]);
        }

        $title = $programmeItem->title();
        $programmeItem->delete();

        $this->toast(__(':item removed from the programme.', ['item' => $title]));

        return back();
    }
}
