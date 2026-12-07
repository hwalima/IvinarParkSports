<?php

namespace App\Http\Controllers\Competition;

use App\Enums\EntryStatus;
use App\Enums\EventStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\Event;
use App\Services\Entries\EntryRules;
use App\Support\ProgrammePresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Meets hub: every athletics meet a Team Manager, Technical Delegate or
 * official can work on, with the way into entries, programme and start lists.
 */
class MeetController extends Controller
{
    public function __invoke(Request $request, EntryRules $rules): Response
    {
        $user = $request->user();
        $scope = $rules->schoolScope($user);

        $events = Event::query()
            ->athletics()
            ->where('status', '!=', EventStatus::Cancelled)
            ->withCount('programmeItems')
            ->orderByDesc('starts_on')
            ->get();

        $entryCounts = Entry::query()
            ->join('programme_items', 'programme_items.id', '=', 'entries.programme_item_id')
            ->whereIn('programme_items.event_id', $events->pluck('id'))
            ->where('entries.status', EntryStatus::Entered)
            ->when($scope !== null, fn ($query) => $query->where('entries.organisation_id', $scope))
            ->selectRaw('programme_items.event_id, count(*) as total')
            ->groupBy('programme_items.event_id')
            ->pluck('total', 'programme_items.event_id');

        $today = now()->startOfDay();

        return Inertia::render('events/Meets', [
            'meets' => $events->map(fn (Event $event) => ProgrammePresenter::event($event) + [
                'items_count' => $event->programme_items_count,
                'entries_count' => (int) ($entryCounts[$event->id] ?? 0),
                'is_past' => $event->ends_on->lt($today),
            ])->values(),
            'scope' => $scope === null ? 'all' : 'school',
            'can' => [
                'programme' => $user->can('events.manage'),
                'startLists' => $user->canAny(['events.manage', 'entries.manage', 'competition.manage']),
                'entries' => $user->canAny(['entries.manage', 'entries.manage-own-school']),
                'officials' => $user->can(Permission::AssignmentsManage->value),
                'accreditation' => $user->can(Permission::AccreditationManage->value),
            ],
        ]);
    }
}
