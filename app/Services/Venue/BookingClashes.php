<?php

namespace App\Services\Venue;

use App\Enums\BookingStatus;
use App\Models\SpaceBooking;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Space clash rules (blueprint 09 §1): two confirmed bookings of a space may
 * never overlap; anything involving a hold is only a warning. Setup and
 * teardown time count on both sides.
 */
class BookingClashes
{
    /**
     * Every live booking of the space that overlaps the window.
     *
     * @return Collection<int, SpaceBooking>
     */
    public function find(int $spaceId, CarbonInterface $from, CarbonInterface $until, ?int $ignoreId = null): Collection
    {
        return SpaceBooking::query()
            ->with('event:id,name,kind')
            ->overlapping($spaceId, $from, $until)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (SpaceBooking $booking) => $booking->overlaps($from, $until))
            ->values();
    }

    /**
     * Splits overlaps into those that block saving and those that only warn.
     *
     * @return array{blocking: Collection<int, SpaceBooking>, warnings: Collection<int, SpaceBooking>}
     */
    public function check(int $spaceId, CarbonInterface $from, CarbonInterface $until, BookingStatus $status, ?int $ignoreId = null): array
    {
        $clashes = $status === BookingStatus::Cancelled
            ? collect()
            : $this->find($spaceId, $from, $until, $ignoreId);

        [$blocking, $warnings] = $clashes->partition(
            fn (SpaceBooking $booking) => $status === BookingStatus::Confirmed && $booking->status === BookingStatus::Confirmed,
        );

        return ['blocking' => $blocking->values(), 'warnings' => $warnings->values()];
    }

    public function describe(SpaceBooking $booking): string
    {
        $from = $booking->blockedFrom();
        $until = $booking->blockedUntil();

        return sprintf(
            '%s (%s, %s–%s)',
            $booking->event->name,
            strtolower($booking->status->label()),
            $from->format('D j M H:i'),
            $until->format($from->isSameDay($until) ? 'H:i' : 'D j M H:i'),
        );
    }
}
