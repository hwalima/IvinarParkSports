<?php

namespace App\Http\Controllers\Setup;

use App\Enums\BookingStatus;
use App\Enums\SpaceType;
use App\Http\Controllers\Controller;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Models\Venue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The venue itself and its bookable spaces: track, field areas, pitch, hall, gates (blueprint 09 §1).
 */
class VenueController extends Controller
{
    public function show(): Response
    {
        $venue = Venue::query()->with(['spaces' => fn ($query) => $query->withCount(['bookings' => fn ($query) => $query->where('ends_at', '>=', now())])])->withCount('events')->firstOrFail();

        return Inertia::render('setup/Venue', [
            'venue' => [
                'id' => $venue->id,
                'name' => $venue->name,
                'short_name' => $venue->short_name,
                'lane_count' => $venue->lane_count,
                'timezone' => $venue->timezone,
                'address' => $venue->address,
                'notes' => $venue->notes,
                'events_count' => $venue->events_count,
            ],
            'spaces' => $venue->spaces->map(fn (Space $space) => [
                'id' => $space->id,
                'type' => $space->type->value,
                'type_label' => $space->type->label(),
                'name' => $space->name,
                'capacity' => $space->capacity,
                'is_bookable' => $space->is_bookable,
                'bookings_count' => $space->bookings_count,
                'sort' => $space->sort,
                'is_active' => $space->is_active,
            ]),
            'spaceTypes' => SpaceType::options(),
            'upcoming' => SpaceBooking::query()
                ->with(['event:id,name,kind', 'space:id,name'])
                ->whereHas('space', fn ($query) => $query->where('venue_id', $venue->id))
                ->where('status', '!=', BookingStatus::Cancelled)
                ->where('ends_at', '>=', now())
                ->orderBy('starts_at')
                ->limit(40)
                ->get()
                ->map(fn (SpaceBooking $booking) => [
                    'id' => $booking->id,
                    'event_id' => $booking->event_id,
                    'event_name' => $booking->event->name,
                    'event_kind' => $booking->event->kind->value,
                    'space_id' => $booking->space_id,
                    'space_name' => $booking->space->name,
                    'starts_at' => $booking->starts_at->format('Y-m-d\TH:i'),
                    'ends_at' => $booking->ends_at->format('Y-m-d\TH:i'),
                    'status' => $booking->status->value,
                ]),
        ]);
    }

    public function update(Request $request, Venue $venue): RedirectResponse
    {
        $venue->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:32'],
            'lane_count' => ['required', 'integer', 'between:4,10'],
            'timezone' => ['required', 'timezone:all'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]));

        $this->toast(__('Venue saved.'));

        return back();
    }

    public function storeSpace(Request $request, Venue $venue): RedirectResponse
    {
        $venue->spaces()->create($this->validatedSpace($request, $venue));

        $this->toast(__('Space added.'));

        return back();
    }

    public function updateSpace(Request $request, Venue $venue, Space $space): RedirectResponse
    {
        $space->update($this->validatedSpace($request, $venue, $space));

        $this->toast(__('Space saved.'));

        return back();
    }

    public function destroySpace(Venue $venue, Space $space): RedirectResponse
    {
        $upcoming = $space->bookings()
            ->where('status', '!=', BookingStatus::Cancelled)
            ->where('ends_at', '>=', now())
            ->count();

        if ($upcoming > 0) {
            throw ValidationException::withMessages([
                'space' => trans_choice(
                    ':name has :count upcoming booking. Move or cancel it first, or switch the space off instead.|:name has :count upcoming bookings. Move or cancel them first, or switch the space off instead.',
                    $upcoming,
                    ['name' => $space->name, 'count' => $upcoming],
                ),
            ]);
        }

        $space->delete();

        $this->toast(__('Space removed.'));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedSpace(Request $request, Venue $venue, ?Space $ignore = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('spaces')->where('venue_id', $venue->id)->ignore($ignore?->id)],
            'type' => ['required', Rule::enum(SpaceType::class)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'is_bookable' => ['required', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['sort'] ??= 0;

        return $data;
    }
}
