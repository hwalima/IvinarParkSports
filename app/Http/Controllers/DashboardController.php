<?php

namespace App\Http\Controllers;

use App\Enums\OrganisationType;
use App\Enums\Permission;
use App\Models\Athlete;
use App\Models\EventDefinition;
use App\Models\Meet;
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

        $nextMeet = Meet::query()
            ->whereDate('ends_on', '>=', now()->toDateString())
            ->orderBy('starts_on')
            ->first();

        return Inertia::render('Dashboard', [
            'stats' => [
                'meets' => $user->can(Permission::MeetsManage->value) ? Meet::query()->count() : null,
                'events' => $user->can(Permission::MeetsManage->value) ? EventDefinition::query()->where('is_active', true)->count() : null,
                'schools' => $user->can(Permission::RegistryManage->value) ? Organisation::query()->where('type', OrganisationType::School)->count() : null,
                'athletes' => $user->can(Permission::RegistryManage->value) ? Athlete::query()->count() : null,
                'users' => $user->can(Permission::UsersManage->value) ? User::query()->count() : null,
            ],
            'nextMeet' => $nextMeet ? [
                'id' => $nextMeet->id,
                'name' => $nextMeet->name,
                'level' => $nextMeet->level->label(),
                'status' => $nextMeet->status->label(),
                'starts_on' => $nextMeet->starts_on->toDateString(),
                'ends_on' => $nextMeet->ends_on->toDateString(),
            ] : null,
        ]);
    }
}
