<?php

namespace App\Services\Entries;

use App\Models\Entry;
use App\Models\Event;
use App\Models\EventAthlete;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bib numbers for an event (blueprint 05 §3). Everyone entered, including
 * relay squad members, gets one; numbers run school by school, then by
 * surname, so a school's athletes carry neighbouring bibs. Existing bibs are
 * never changed, so printed bibs stay valid.
 */
class BibAllocator
{
    /**
     * Ids of every athlete taking part in the event.
     *
     * @return Collection<int, int>
     */
    public function participantIds(Event $event): Collection
    {
        $entries = Entry::query()->active()
            ->whereHas('programmeItem', fn ($query) => $query->where('event_id', $event->id))
            ->get(['athlete_id', 'members']);

        return $entries->pluck('athlete_id')
            ->concat($entries->pluck('members')->flatten())
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * @return int how many bibs were handed out
     */
    public function allocate(Event $event): int
    {
        return DB::transaction(function () use ($event) {
            $ids = $this->participantIds($event);

            foreach ($ids as $athleteId) {
                $event->eventAthletes()->firstOrCreate(['athlete_id' => $athleteId]);
            }

            $next = max(
                $event->entryRules()['bib_start'],
                (int) $event->eventAthletes()->max('bib') + 1,
            );

            $waiting = EventAthlete::query()
                ->where('event_id', $event->id)
                ->whereNull('bib')
                ->whereIn('athlete_id', $ids)
                ->with('athlete.school')
                ->get()
                ->sortBy(fn (EventAthlete $row) => sprintf(
                    '%s|%s|%s',
                    mb_strtolower($row->athlete->school->name ?? ''),
                    mb_strtolower($row->athlete->last_name),
                    mb_strtolower($row->athlete->first_name),
                ));

            foreach ($waiting as $row) {
                $row->update(['bib' => $next++]);
            }

            return $waiting->count();
        });
    }

    /**
     * athlete_id => bib for the event.
     *
     * @return array<int, int>
     */
    public function bibs(Event $event): array
    {
        return $event->eventAthletes()->whereNotNull('bib')->pluck('bib', 'athlete_id')->map(fn ($bib) => (int) $bib)->all();
    }
}
