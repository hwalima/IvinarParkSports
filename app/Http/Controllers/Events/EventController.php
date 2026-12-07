<?php

namespace App\Http\Controllers\Events;

use App\Enums\BookingStatus;
use App\Enums\EventKind;
use App\Enums\EventStatus;
use App\Enums\Gender;
use App\Enums\MeetLevel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Events\EventRequest;
use App\Models\AgeGroup;
use App\Models\Event;
use App\Models\EventSession;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\Venue;
use App\Services\Venue\BookingClashes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every event at the venue, whatever its kind (blueprint 01 §2, 05 §1).
 */
class EventController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $kind = EventKind::tryFrom($request->string('kind')->toString());
        $when = $request->string('when')->toString() === 'past' ? 'past' : 'upcoming';
        $today = now()->toDateString();

        $events = Event::query()
            ->with('venue:id,name')
            ->withCount(['sessions', 'ageGroups', 'bookings'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")->orWhere('organiser', 'like', "%{$search}%");
            }))
            ->when($kind, fn ($query) => $query->where('kind', $kind))
            ->when(
                $when === 'past',
                fn ($query) => $query->whereDate('ends_on', '<', $today)->orderByDesc('starts_on'),
                fn ($query) => $query->whereDate('ends_on', '>=', $today)->orderBy('starts_on'),
            )
            ->get()
            ->map(fn (Event $event) => $this->present($event) + [
                'sessions_count' => $event->sessions_count,
                'age_groups_count' => $event->age_groups_count,
                'bookings_count' => $event->bookings_count,
            ]);

        $counts = Event::query()
            ->whereDate('ends_on', $when === 'past' ? '<' : '>=', $today)
            ->selectRaw('kind, count(*) as total')
            ->groupBy('kind')
            ->pluck('total', 'kind');

        return Inertia::render('events/Index', [
            'events' => $events,
            'counts' => $counts,
            'filters' => ['search' => $search, 'kind' => $kind->value ?? '', 'when' => $when],
            'options' => $this->options(),
        ]);
    }

    public function store(EventRequest $request): RedirectResponse
    {
        $event = Event::query()->create($request->eventData());

        $this->toast($event->kind->usesAgeGroups()
            ? __('Event created. Add its sessions, spaces and age groups next.')
            : __('Event created. Book its spaces next.'));

        return to_route('events.show', $event);
    }

    public function show(Event $event, BookingClashes $clashes): Response
    {
        $event->load(['venue:id,name,lane_count', 'sessions', 'ageGroups', 'bookings.space']);

        return Inertia::render('events/Show', [
            'event' => $this->present($event),
            'sessions' => $event->sessions->map(fn (EventSession $session) => [
                'id' => $session->id,
                'name' => $session->name,
                'starts_at' => $session->starts_at->format('Y-m-d\TH:i'),
                'ends_at' => $session->ends_at->format('Y-m-d\TH:i'),
            ]),
            'ageGroups' => $event->ageGroups->map(fn (AgeGroup $group) => [
                'id' => $group->id,
                'code' => $group->code,
                'gender' => $group->gender->value,
                'label' => $group->label(),
                'dob_from' => $group->dob_from->toDateString(),
                'dob_to' => $group->dob_to->toDateString(),
                'sort' => $group->sort,
            ]),
            'bookings' => $event->bookings->map(function (SpaceBooking $booking) use ($clashes) {
                $others = $booking->status === BookingStatus::Cancelled
                    ? collect()
                    : $clashes->find($booking->space_id, $booking->blockedFrom(), $booking->blockedUntil(), $booking->id);

                return [
                    'id' => $booking->id,
                    'space_id' => $booking->space_id,
                    'space_name' => $booking->space->name,
                    'space_type' => $booking->space->type->value,
                    'space_type_label' => $booking->space->type->label(),
                    'starts_at' => $booking->starts_at->format('Y-m-d\TH:i'),
                    'ends_at' => $booking->ends_at->format('Y-m-d\TH:i'),
                    'setup_minutes' => $booking->setup_minutes,
                    'teardown_minutes' => $booking->teardown_minutes,
                    'status' => $booking->status->value,
                    'status_label' => $booking->status->label(),
                    'notes' => $booking->notes,
                    'clashes' => $others->map(fn (SpaceBooking $other) => $clashes->describe($other))->all(),
                ];
            }),
            'options' => $this->options() + [
                'spaces' => Space::query()
                    ->where('venue_id', $event->venue_id)
                    ->where('is_active', true)
                    ->where('is_bookable', true)
                    ->orderBy('sort')->orderBy('name')
                    ->get()
                    ->map(fn (Space $space) => [
                        'value' => (string) $space->id,
                        'label' => $space->name,
                        'type' => $space->type->value,
                        'type_label' => $space->type->label(),
                        'capacity' => $space->capacity,
                    ])
                    ->all(),
            ],
        ]);
    }

    public function update(EventRequest $request, Event $event): RedirectResponse
    {
        $event->update($request->eventData());

        $this->toast(__('Event details saved.'));

        return back();
    }

    public function destroy(Event $event): RedirectResponse
    {
        $event->delete();

        $this->toast(__(':name was deleted.', ['name' => $event->name]));

        return to_route('events.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Event $event): array
    {
        return [
            'id' => $event->id,
            'kind' => $event->kind->value,
            'kind_label' => $event->kind->label(),
            'uses_age_groups' => $event->kind->usesAgeGroups(),
            'uses_entries' => $event->kind->usesEntries(),
            'name' => $event->name,
            'organiser' => $event->organiser,
            'expected_attendance' => $event->expected_attendance,
            'level' => $event->level?->value,
            'level_label' => $event->level?->label(),
            'status' => $event->status->value,
            'status_label' => $event->status->label(),
            'starts_on' => $event->starts_on->toDateString(),
            'ends_on' => $event->ends_on->toDateString(),
            'entry_deadline' => $event->entry_deadline?->format('Y-m-d\TH:i'),
            'notes' => $event->notes,
            'venue_id' => $event->venue_id,
            'venue_name' => $event->venue->name,
            'competition_year' => $event->competitionYear(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'kinds' => EventKind::details(),
            'levels' => MeetLevel::options(),
            'statuses' => EventStatus::options(),
            'genders' => Gender::options(),
            'bookingStatuses' => BookingStatus::options(),
            'venues' => Venue::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Venue $venue) => ['value' => (string) $venue->id, 'label' => $venue->name])
                ->all(),
        ];
    }
}
