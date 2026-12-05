<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\OrganisationType;
use App\Enums\Permission;
use App\Models\Athlete;
use App\Models\Discipline;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $nextEvent = Event::query()
            ->whereDate('ends_on', '>=', now()->toDateString())
            ->where('status', '!=', EventStatus::Cancelled)
            ->orderBy('starts_on')
            ->first();

        return Inertia::render('Dashboard', [
            'stats' => [
                'events' => $user->can(Permission::EventsManage->value) ? Event::query()->count() : null,
                'disciplines' => $user->can(Permission::EventsManage->value) ? Discipline::query()->where('is_active', true)->count() : null,
                'schools' => $user->can(Permission::RegistryManage->value) ? Organisation::query()->where('type', OrganisationType::School)->count() : null,
                'athletes' => $user->can(Permission::RegistryManage->value) ? Athlete::query()->count() : null,
                'users' => $user->can(Permission::UsersManage->value) ? User::query()->count() : null,
            ],
            'nextEvent' => $nextEvent ? [
                'id' => $nextEvent->id,
                'name' => $nextEvent->name,
                'kind' => $nextEvent->kind->value,
                'kind_label' => $nextEvent->kind->label(),
                'level' => $nextEvent->level?->label(),
                'status' => $nextEvent->status->label(),
                'starts_on' => $nextEvent->starts_on->toDateString(),
                'ends_on' => $nextEvent->ends_on->toDateString(),
            ] : null,
        ]);
    }
}
