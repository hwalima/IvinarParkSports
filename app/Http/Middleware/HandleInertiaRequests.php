<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'venue' => [
                'name' => config('arena.venue.name'),
                'shortName' => config('arena.venue.short_name'),
                'host' => config('arena.venue.host'),
            ],
            'auth' => [
                'user' => $user,
                'roles' => $user?->getRoleNames() ?? [],
                // Permission => bool, used to show or hide menu items. The
                // server still enforces every permission on every request.
                'can' => $user === null ? (object) [] : collect(Permission::cases())
                    ->mapWithKeys(fn (Permission $p) => [$p->value => $user->can($p->value)])
                    ->all(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
