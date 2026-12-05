<?php

namespace App\Http\Controllers\Events;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Space;
use App\Models\SpaceBooking;
use App\Services\Venue\BookingClashes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The spaces an event uses and when (blueprint §7.17).
 */
class SpaceBookingController extends Controller
{
    public function __construct(private readonly BookingClashes $clashes) {}

    public function store(Request $request, Event $event): RedirectResponse
    {
        $data = $this->validated($request, $event);
        $warnings = $this->guardClashes($data);

        $event->bookings()->create($data);

        $this->toastResult(__('Space booked.'), $warnings);

        return back();
    }

    /**
     * Book several spaces for the same window in one go, e.g. every athletics
     * area for the whole meet. Spaces that would clash are skipped.
     */
    public function bulk(Request $request, Event $event): RedirectResponse
    {
        $base = $this->validated($request, $event, bulk: true);
        $booked = [];
        $skipped = [];

        foreach ($base['space_ids'] as $spaceId) {
            $data = ['space_id' => (int) $spaceId] + collect($base)->except('space_ids')->all();

            try {
                $this->guardClashes($data);
            } catch (ValidationException) {
                $skipped[] = Space::query()->whereKey($spaceId)->value('name');

                continue;
            }

            $event->bookings()->create($data);
            $booked[] = $spaceId;
        }

        if ($skipped !== []) {
            $this->toast(__('Booked :count spaces. Skipped because of confirmed clashes: :names.', [
                'count' => count($booked),
                'names' => implode(', ', $skipped),
            ]), 'warning');
        } else {
            $this->toast(trans_choice('{1} Booked 1 space.|[2,*] Booked :count spaces.', count($booked), ['count' => count($booked)]));
        }

        return back();
    }

    public function update(Request $request, Event $event, SpaceBooking $booking): RedirectResponse
    {
        $data = $this->validated($request, $event);
        $warnings = $this->guardClashes($data, $booking->id);

        $booking->update($data);

        $this->toastResult(__('Booking saved.'), $warnings);

        return back();
    }

    public function destroy(Event $event, SpaceBooking $booking): RedirectResponse
    {
        $booking->delete();

        $this->toast(__('Booking removed.'));

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Event $event, bool $bulk = false): array
    {
        [$first, $last] = $event->window();

        $space = Rule::exists('spaces', 'id')
            ->where('venue_id', $event->venue_id)
            ->where('is_active', true)
            ->where('is_bookable', true);

        $data = $request->validate([
            ...($bulk
                ? ['space_ids' => ['required', 'array', 'min:1'], 'space_ids.*' => ['integer', 'distinct', $space]]
                : ['space_id' => ['required', 'integer', $space]]),
            'starts_at' => ['required', 'date', 'after_or_equal:'.$first->format('Y-m-d H:i'), 'before_or_equal:'.$last->format('Y-m-d H:i')],
            'ends_at' => ['required', 'date', 'after:starts_at', 'before_or_equal:'.$last->format('Y-m-d H:i:s')],
            'setup_minutes' => ['nullable', 'integer', 'min:0', 'max:2880'],
            'teardown_minutes' => ['nullable', 'integer', 'min:0', 'max:2880'],
            'status' => ['required', Rule::enum(BookingStatus::class)],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'space_id.exists' => __('Choose a bookable space at this venue.'),
            'space_ids.*.exists' => __('Choose bookable spaces at this venue.'),
            'starts_at.after_or_equal' => __('The booking must be on one of the event days. Use setup time for the day before.'),
            'starts_at.before_or_equal' => __('The booking must be on one of the event days.'),
            'ends_at.before_or_equal' => __('The booking must end on one of the event days. Use teardown time for after.'),
        ]);

        $data['setup_minutes'] = (int) ($data['setup_minutes'] ?? 0);
        $data['teardown_minutes'] = (int) ($data['teardown_minutes'] ?? 0);

        return $data;
    }

    /**
     * Throws if a confirmed booking would overlap another confirmed one;
     * otherwise returns the softer clashes to warn about.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function guardClashes(array $data, ?int $ignoreId = null): array
    {
        $from = Carbon::parse($data['starts_at'])->subMinutes($data['setup_minutes']);
        $until = Carbon::parse($data['ends_at'])->addMinutes($data['teardown_minutes']);

        ['blocking' => $blocking, 'warnings' => $warnings] = $this->clashes->check(
            (int) $data['space_id'], $from, $until, BookingStatus::from($data['status']), $ignoreId,
        );

        if ($blocking->isNotEmpty()) {
            throw ValidationException::withMessages([
                'space_id' => __('Already booked: :clash. Change the time, or save this one as a hold.', [
                    'clash' => $this->clashes->describe($blocking->first()),
                ]),
            ]);
        }

        return array_values($warnings->map(fn (SpaceBooking $booking) => $this->clashes->describe($booking))->all());
    }

    /**
     * @param  list<string>  $warnings
     */
    private function toastResult(string $message, array $warnings): void
    {
        if ($warnings === []) {
            $this->toast($message);

            return;
        }

        $this->toast($message.' '.__('Heads up, it overlaps :clashes.', ['clashes' => implode('; ', $warnings)]), 'warning');
    }
}
