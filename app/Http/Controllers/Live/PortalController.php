<?php

namespace App\Http\Controllers\Live;

use App\Enums\EventStatus;
use App\Http\Controllers\Controller;
use App\Live\LiveFeed;
use App\Live\PublicUnit;
use App\Models\Event;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public results portal (blueprint 07 §5): meets, their programme and
 * every heat's start list and results, live. No sign-in.
 */
class PortalController extends Controller
{
    public function index(): Response
    {
        $events = LiveFeed::publicEvents()
            ->with('venue')
            ->withCount('programmeItems')
            ->orderByRaw('case when status = ? then 0 else 1 end', [EventStatus::Live->value])
            ->orderByDesc('starts_on')
            ->limit(30)
            ->get();

        return Inertia::render('live/Index', [
            'events' => $events->map(fn (Event $event) => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
                'status_label' => $event->status->label(),
                'starts_on' => $event->starts_on->toDateString(),
                'ends_on' => $event->ends_on->toDateString(),
                'venue' => $event->venue?->name,
                'items' => $event->programme_items_count,
                'live' => $event->status === EventStatus::Live
                    || ($event->starts_on->lte(today()) && $event->ends_on->gte(today())),
            ])->values(),
            'reverb' => LiveFeed::reverb(),
        ]);
    }

    public function event(Event $event, LiveFeed $feed): Response
    {
        $this->ensurePublic($event);

        return Inertia::render('live/Event', [
            'event' => $this->eventPayload($event, $feed),
            'reverb' => LiveFeed::reverb(),
        ]);
    }

    public function eventData(Event $event, LiveFeed $feed): JsonResponse
    {
        $this->ensurePublic($event);

        $body = request()->query('stamp') === LiveFeed::stamp($event)
            ? ['unchanged' => true]
            : $this->eventPayload($event, $feed);

        return response()->json($body)->header('Cache-Control', 'no-store');
    }

    /**
     * @return array<string, mixed>
     */
    private function eventPayload(Event $event, LiveFeed $feed): array
    {
        return [
            'id' => $event->id,
            'name' => $event->name,
            'status' => $event->status->value,
            'status_label' => $event->status->label(),
            'starts_on' => $event->starts_on->toDateString(),
            'ends_on' => $event->ends_on->toDateString(),
            'stamp' => LiveFeed::stamp($event),
            'programme' => $feed->programme($event),
        ];
    }

    public function unit(Unit $unit, PublicUnit $units): Response
    {
        $this->ensurePublic($this->eventOf($unit));

        return Inertia::render('live/Unit', [
            'unit' => $units->present($unit),
            'reverb' => LiveFeed::reverb(),
        ]);
    }

    public function unitData(Unit $unit, PublicUnit $units): JsonResponse
    {
        $this->ensurePublic($this->eventOf($unit));

        if (request()->filled('seq') && (int) request()->query('seq') === $unit->seq) {
            return response()->json(['unchanged' => true])->header('Cache-Control', 'no-store');
        }

        return response()->json($units->present($unit))->header('Cache-Control', 'no-store');
    }

    private function eventOf(Unit $unit): Event
    {
        return $unit->loadMissing('round.programmeItem.event')->round->programmeItem->event;
    }

    private function ensurePublic(Event $event): void
    {
        abort_if(in_array($event->status, [EventStatus::Draft, EventStatus::Cancelled], true), 404);
    }
}
